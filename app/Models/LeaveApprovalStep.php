<?php

namespace App\Models;

use App\Enums\LeaveRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property LeaveRequestStatus $status */
#[Fillable(['approver_profile_id', 'status'])]
class LeaveApprovalStep extends Model
{
    /** @return BelongsTo<LeaveRequest, $this> */
    public function leaveRequest(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class);
    }

    /** @return BelongsTo<EmployeeProfile, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'approver_profile_id');
    }

    protected function casts(): array
    {
        return ['status' => LeaveRequestStatus::class];
    }
}
