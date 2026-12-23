<?php

namespace App\Http\Controllers;

use App\Enums\LeaveRequestStatus;
use App\Http\Requests\LeaveRequestInput;
use App\Leave\Approval\ApprovalRouting;
use App\Leave\LeaveNotifications;
use App\Leave\LeaveRequestCalculator;
use App\Leave\Requests\RequestAttachments;
use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class LeaveRequestController extends Controller
{
    public function index(Request $request): Response
    {
        $profile = $request->user()->employeeProfile;
        abort_unless($profile?->is_active === true, 403);

        return Inertia::render('leave/MyRequests', [
            'requests' => $profile->leaveRequests()->with('leaveType:id,name')
                ->latest('id')->paginate(20),
        ]);
    }

    public function show(Request $request, int $leaveRequest): Response
    {
        $profile = $request->user()->employeeProfile;
        abort_unless($profile?->is_active === true, 403);

        $leave = LeaveRequest::query()->visibleTo($profile)
            ->with(['employee:id,user_id', 'employee.user:id,name', 'leaveType:id,name', 'approvalStep'])
            ->findOrFail($leaveRequest);

        $isOwner = $leave->employee_profile_id === $profile->id;
        $step = $leave->approvalStep;
        $isApprover = $step !== null && $leave->approvalStep()->assignedTo($profile->id)->exists();
        $canDecide = ! $isOwner && $isApprover
            && $leave->status === LeaveRequestStatus::Pending && $step->status === LeaveRequestStatus::Pending;

        $leave->loadMissing([
            'substitute' => fn ($query) => $query->where('organization_id', $profile->organization_id)
                ->select('id', 'user_id'),
            'substitute.user:id,name',
            'approvalSteps.decidedBy:id,name',
            'approvalStep.assignees:id,user_id',
            'approvalStep.assignees.user:id,name',
            'approvalStep.approver:id,user_id',
            'approvalStep.approver.user:id,name',
            'approvalStep.decidedBy:id,name',
            'reservations.balance:id,year,leave_type_id',
            'reservations.balance.leaveType:id,name',
            'reservations.usage:id,leave_reservation_id,amount_hundredths',
            'reservations.usage.refund:id,leave_usage_id',
        ]);

        return Inertia::render('leave/RequestDetails', [
            'leaveRequest' => $leave,
            'reason' => $isOwner || $leave->share_reason ? $leave->reason : null,
            'attachments' => $leave->attachments()->get(['id', 'name']),
            'canDecide' => $canDecide,
            'canWithdraw' => $isOwner && $leave->canWithdraw(),
        ]);
    }

    public function attachment(Request $request, int $leaveRequest, int $attachment): StreamedResponse
    {
        $profile = $request->user()->employeeProfile;
        abort_unless($profile?->is_active === true, 403);
        $leave = LeaveRequest::query()->visibleTo($profile)->findOrFail($leaveRequest);
        $file = $leave->attachments()->findOrFail($attachment);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($file->path), 404);

        return $disk->download($file->path, $file->name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function create(Request $request): Response
    {
        $profile = $request->user()->employeeProfile;
        abort_unless($profile?->is_active === true, 403);

        return Inertia::render('leave/NewRequest', [
            'leaveTypes' => $profile->organization->leaveTypes()->availableForContract($profile->contract_type_id)
                ->orderBy('name')->get(['id', 'name', 'description', 'unit', 'request_reason_mode', 'allow_request_attachments']),
            'minutesPerWorkday' => $profile->organization->minutes_per_workday,
            'substitutes' => $profile->substituteCandidates()->with('user:id,name')->get(['id', 'user_id'])
                ->sortBy('user.name')->values()->map(fn (EmployeeProfile $candidate) => [
                    'id' => $candidate->id, 'name' => $candidate->user->name,
                ]),
        ]);
    }

    public function preview(LeaveRequestInput $request, LeaveRequestCalculator $calculator): JsonResponse
    {
        $profile = $request->user()->employeeProfile;
        $substitute = $request->substitute($profile);
        $result = $calculator->calculate($profile, ...[...$request->calculationInputs(), $substitute]);
        $request->detailsFor($result['type']);

        return response()->json($result['summary']);
    }

    public function store(LeaveRequestInput $request, LeaveRequestCalculator $calculator, LeaveNotifications $notifications, ApprovalRouting $routing, RequestAttachments $attachments): RedirectResponse
    {
        $profile = $request->user()->employeeProfile;

        $written = [];
        try {
            $leave = DB::transaction(function () use ($profile, $request, $calculator, $notifications, $routing, $attachments, &$written): LeaveRequest {
                Organization::query()->lockForUpdate()->findOrFail($profile->organization_id);
                $employee = EmployeeProfile::query()->find($profile->id);
                abort_unless($employee?->is_active === true, 403);

                $inputs = $request->calculationInputs();
                [$typeId, $startsOn, $endsOn] = $inputs;
                $substitute = $request->substitute($employee);
                $result = $calculator->calculate($employee, ...[...$inputs, $substitute]);
                $details = $request->detailsFor($result['type']);
                $summary = $result['summary'];

                $leave = $employee->leaveRequests()->create([
                    'leave_type_id' => $typeId,
                    'starts_on' => $startsOn,
                    'ends_on' => $endsOn,
                    'timezone' => $employee->leaveTimezone(),
                    'unit' => $summary['unit'],
                    'working_days' => $summary['working_days'],
                    'minutes_per_day' => $summary['minutes_per_day'],
                    'amount_hundredths' => $summary['amount_hundredths'],
                    'substitute_profile_id' => $substitute?->id,
                    'reason' => $details['reason'],
                    'share_reason' => $result['type']->share_request_reason,
                    'leave_approval_workflow_version_id' => $result['approval']['version']?->id,
                    'status' => LeaveRequestStatus::Pending,
                ]);
                $attachments->store($leave, $details['files'], $written);
                $leave->reservations()->createMany($result['reservations']);
                $plan = $result['approval'];
                foreach ($plan['steps'] as $index => $stepRouting) {
                    $step = $leave->approvalSteps()->create([
                        'position' => $index + 1,
                        'is_current' => $index === 0,
                        'activated_at' => $index === 0 ? now() : null,
                        'approver_profile_id' => $index === 0 ? $plan['first']->first()?->id : null,
                        'routing' => $stepRouting,
                        'status' => LeaveRequestStatus::Pending,
                    ]);
                    if ($index === 0 && $plan['first']->count() > 1) {
                        $step->assignees()->attach($plan['first']->modelKeys());
                    }
                }

                if ($plan['steps'] === []) {
                    $routing->finalize($leave, LeaveRequestStatus::Approved);
                }

                $notifications->submitted($leave);
                if ($leave->status === LeaveRequestStatus::Approved) {
                    $notifications->decided($leave);
                }

                return $leave;
            });
        } catch (Throwable $failure) {
            $attachments->discardUnrecorded($written);

            throw $failure;
        }

        if ($leave->status === LeaveRequestStatus::Approved) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Leave request approved automatically.')]);
        } else {
            Inertia::flash('submittedLeaveRequest', ['id' => $leave->id]);
        }

        return to_route('dashboard');
    }
}
