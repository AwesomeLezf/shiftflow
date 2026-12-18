<?php

namespace App\Enums;

enum LeaveNotificationKind: string
{
    case Submitted = 'submitted';
    case ApprovalRequested = 'approval_requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
    case ApprovalReminder = 'approval_reminder';

    public function title(): string
    {
        return __('leave_notifications.'.$this->value.'.title');
    }

    public function message(): string
    {
        return __('leave_notifications.'.$this->value.'.message');
    }
}
