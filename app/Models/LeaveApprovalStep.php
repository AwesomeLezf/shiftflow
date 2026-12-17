<?php

namespace App\Models;

use App\Enums\LeaveRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property LeaveRequestStatus $status */
#[Fillable(['approver_profile_id', 'status', 'decided_by_user_id', 'comment', 'decided_at'])]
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

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }

    protected function casts(): array
    {
        return ['status' => LeaveRequestStatus::class, 'decided_at' => 'datetime'];
    }
}
