<?php

namespace App\Console\Commands;

use App\Enums\LeaveRequestStatus;
use App\Leave\LeaveNotifications;
use App\Models\LeaveApprovalStep;
use App\Models\LeaveRequest;
use App\Models\Organization;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

class RemindLeaveApprovers extends Command
{
    protected $signature = 'leave:remind-approvers';

    protected $description = 'Remind approvers about current steps pending for at least 24 hours';

    public function handle(LeaveNotifications $notifications): int
    {
        $cutoff = Date::now()->subDay();
        $sent = 0;
        LeaveApprovalStep::query()->where('is_current', true)->where('status', LeaveRequestStatus::Pending)
            ->whereNull('reminded_at')->whereRaw('COALESCE(activated_at, created_at) <= ?', [$cutoff])
            ->whereHas('leaveRequest', fn (Builder $query) => $query->where('status', LeaveRequestStatus::Pending))
            ->with('leaveRequest.employee')->eachById(function (LeaveApprovalStep $candidate) use ($notifications, $cutoff, &$sent): void {
                $sent += DB::transaction(function () use ($candidate, $notifications, $cutoff): int {
                    Organization::query()->lockForUpdate()->findOrFail($candidate->leaveRequest->employee->organization_id);
                    $leave = LeaveRequest::query()->awaitingDecision()->find($candidate->leave_request_id);
                    $step = $leave?->approvalStep;
                    if ($leave === null || $step?->id !== $candidate->id || $step->reminded_at !== null
                        || ($step->activated_at ?? $step->created_at) > $cutoff) {
                        return 0;
                    }

                    if (! $notifications->remind($leave, $step)) {
                        return 0;
                    }

                    $step->update(['reminded_at' => Date::now()]);

                    return 1;
                });
            });

        $this->info("Reminded approvers for $sent steps.");

        return self::SUCCESS;
    }
}
