<?php

namespace App\Http\Controllers;

use App\Enums\LeaveRequestStatus;
use App\Leave\Approval\ApprovalRouting;
use App\Leave\LeaveNotifications;
use App\Models\LeaveRequest;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LeaveApprovalController extends Controller
{
    public function index(Request $request): Response
    {
        $profile = $request->user()->employeeProfile;

        return Inertia::render('leave/Approvals', [
            'requests' => LeaveRequest::query()->assignedTo($profile)->awaitingDecision()
                ->where('employee_profile_id', '!=', $profile->id)
                ->with(['employee:id,user_id', 'employee.user:id,name', 'leaveType:id,name', 'approvalStep:id,leave_request_id,position'])
                ->withCount('approvalSteps')
                ->oldest('id')->paginate(20),
        ]);
    }

    public function decide(Request $request, int $leaveRequest, LeaveNotifications $notifications, ApprovalRouting $routing): RedirectResponse
    {
        $user = $request->user();
        $profile = $user->employeeProfile;
        abort_unless($profile?->is_active === true, 403);

        DB::transaction(function () use ($profile, $user, $request, $leaveRequest, $notifications, $routing): void {
            $organization = Organization::query()->lockForUpdate()->findOrFail($profile->organization_id);
            $approver = $organization->employeeProfiles()->find($profile->id);
            abort_unless($approver?->is_active === true, 403);

            $leave = LeaveRequest::query()->assignedTo($approver)
                ->with(['approvalStep', 'reservations'])->findOrFail($leaveRequest);
            abort_if($leave->employee_profile_id === $approver->id, 403);

            $step = $leave->approvalStep;
            if ($leave->status !== LeaveRequestStatus::Pending || $step?->status !== LeaveRequestStatus::Pending) {
                throw ValidationException::withMessages([
                    'decision' => __('This request has already been decided.'),
                ]);
            }

            $data = $request->validate([
                'decision' => ['required', Rule::in([LeaveRequestStatus::Approved->value, LeaveRequestStatus::Rejected->value])],
                'comment' => ['nullable', 'string', 'max:1000'],
                'step_id' => [$leave->leave_approval_workflow_version_id === null ? 'nullable' : 'required', 'integer'],
                'return_to_queue' => ['sometimes', 'boolean'],
            ]);

            if (isset($data['step_id']) && (int) $data['step_id'] !== $step->id) {
                throw ValidationException::withMessages(['decision' => __('The approval step has changed. Reload the request.')]);
            }

            $status = LeaveRequestStatus::from($data['decision']);
            $next = $status === LeaveRequestStatus::Approved
                ? $leave->approvalSteps()->where('position', '>', $step->position)->first()
                : null;
            $assignees = $next?->routing === null ? null : $routing->assignees($leave->employee, $next->routing);
            if ($next !== null && ($assignees === null || $assignees->isEmpty())) {
                throw ValidationException::withMessages([
                    'decision' => __('Approval step :step has no available approver. Contact your administrator.', ['step' => $next->position]),
                ]);
            }

            $step->update([
                'status' => $status,
                'decided_by_user_id' => $user->id,
                'comment' => $data['comment'] ?? null,
                'decided_at' => Date::now(),
            ]);

            if ($next !== null) {
                $step->update(['is_current' => false]);
                $next->update([
                    'is_current' => true,
                    'activated_at' => Date::now(),
                    'approver_profile_id' => $assignees->first()?->id,
                ]);
                if ($assignees->count() > 1) {
                    $next->assignees()->attach($assignees->modelKeys());
                }
                $leave->unsetRelation('approvalStep');
                $notifications->approvalRequested($leave);

                return;
            }

            $routing->finalize($leave, $status);
            $notifications->decided($leave);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Approval decision saved.')]);

        return $request->boolean('return_to_queue')
            ? to_route('approvals.index')
            : to_route('leave-requests.show', $leaveRequest);
    }
}
