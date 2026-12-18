<?php

namespace App\Leave;

use App\Enums\LeaveNotificationKind;
use App\Enums\LeaveRequestStatus;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Notifications\LeaveRequestNotification;

class LeaveNotifications
{
    public function submitted(LeaveRequest $leave): void
    {
        $this->deliver($leave->employee->user, $leave, LeaveNotificationKind::Submitted);
        $this->approvalRequested($leave);
    }

    public function approvalRequested(LeaveRequest $leave): void
    {
        $step = $leave->approvalStep;
        if ($step === null) {
            return;
        }

        $people = $step->assignees()->with('user')->where('is_active', true)->get();
        $approver = $step->approver;
        if ($approver?->is_active === true && ! $people->contains($approver)) {
            $people->push($approver);
        }

        foreach ($people as $person) {
            $this->deliver($person->user, $leave, LeaveNotificationKind::ApprovalRequested);
        }
    }

    public function decided(LeaveRequest $leave): void
    {
        $kind = match ($leave->status) {
            LeaveRequestStatus::Approved => LeaveNotificationKind::Approved,
            LeaveRequestStatus::Rejected => LeaveNotificationKind::Rejected,
            LeaveRequestStatus::Pending => null,
        };

        if ($kind !== null && $leave->employee->is_active) {
            $this->deliver($leave->employee->user, $leave, $kind);
        }
    }

    private function deliver(User $recipient, LeaveRequest $leave, LeaveNotificationKind $kind): void
    {
        $notification = new LeaveRequestNotification($leave->id, $kind);
        // Keep the inbox entry in the same transaction. The mail channel is queued after commit.
        $recipient->notifyNow($notification, ['database']);
        $recipient->notify($notification);
    }
}
