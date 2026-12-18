<?php

namespace App\Leave;

use App\Enums\LeaveNotificationKind;
use App\Enums\LeaveRequestStatus;
use App\Models\EmployeeProfile;
use App\Models\LeaveApprovalStep;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Notifications\LeaveRequestNotification;
use Illuminate\Database\Eloquent\Collection;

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

        foreach ($this->recipients($step) as $person) {
            $this->deliver($person->user, $leave, LeaveNotificationKind::ApprovalRequested, $step->id);
        }
    }

    public function remind(LeaveRequest $leave, LeaveApprovalStep $step): bool
    {
        $people = $this->recipients($step);
        foreach ($people as $person) {
            $this->deliver($person->user, $leave, LeaveNotificationKind::ApprovalReminder, $step->id);
        }

        return $people->isNotEmpty();
    }

    public function withdrawn(LeaveRequest $leave): void
    {
        $this->deliver($leave->employee->user, $leave, LeaveNotificationKind::Withdrawn);
        if ($leave->approvalStep !== null) {
            foreach ($this->recipients($leave->approvalStep) as $person) {
                $this->deliver($person->user, $leave, LeaveNotificationKind::Withdrawn);
            }
        }
    }

    /** @return Collection<int, EmployeeProfile> */
    private function recipients(LeaveApprovalStep $step): Collection
    {
        $people = $step->assignees()->with('user')->where('is_active', true)->get();
        $approver = $step->approver;
        if ($approver?->is_active === true && ! $people->contains($approver)) {
            $people->push($approver);
        }

        return $people;
    }

    public function decided(LeaveRequest $leave): void
    {
        $kind = match ($leave->status) {
            LeaveRequestStatus::Approved => LeaveNotificationKind::Approved,
            LeaveRequestStatus::Rejected => LeaveNotificationKind::Rejected,
            LeaveRequestStatus::Pending, LeaveRequestStatus::Withdrawn, LeaveRequestStatus::Cancelled => null,
        };

        if ($kind !== null && $leave->employee->is_active) {
            $this->deliver($leave->employee->user, $leave, $kind);
        }
    }

    private function deliver(User $recipient, LeaveRequest $leave, LeaveNotificationKind $kind, ?int $stepId = null): void
    {
        $notification = new LeaveRequestNotification($leave->id, $kind, $stepId);
        // Keep the inbox entry in the same transaction. The mail channel is queued after commit.
        $recipient->notifyNow($notification, ['database']);
        $recipient->notify($notification);
    }
}
