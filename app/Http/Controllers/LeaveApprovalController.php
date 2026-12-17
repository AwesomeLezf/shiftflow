<?php

namespace App\Http\Controllers;

use App\Enums\LeaveRequestStatus;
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
                ->with(['employee:id,user_id', 'employee.user:id,name', 'leaveType:id,name'])
                ->oldest('id')->paginate(20),
        ]);
    }

    public function decide(Request $request, int $leaveRequest, LeaveNotifications $notifications): RedirectResponse
    {
        $user = $request->user();
        $profile = $user->employeeProfile;
        abort_unless($profile?->is_active === true, 403);

        DB::transaction(function () use ($profile, $user, $request, $leaveRequest, $notifications): void {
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
            ]);

            $status = LeaveRequestStatus::from($data['decision']);
            if ($status === LeaveRequestStatus::Approved) {
                foreach ($leave->reservations as $reservation) {
                    $reservation->usage()->create(['amount_hundredths' => $reservation->amount_hundredths]);
                }
            }

            $step->update([
                'status' => $status,
                'decided_by_user_id' => $user->id,
                'comment' => $data['comment'] ?? null,
                'decided_at' => Date::now(),
            ]);
            $leave->update(['status' => $status]);
            $notifications->decided($leave);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Approval decision saved.')]);

        return to_route('leave-requests.show', $leaveRequest);
    }
}
