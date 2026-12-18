<?php

namespace App\Models;

use App\Enums\LeaveRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @phpstan-import-type Routing from LeaveApprovalWorkflowVersion
 *
 * @property LeaveRequestStatus $status
 * @property Routing|null $routing
 */
#[Fillable(['approver_profile_id', 'status', 'decided_by_user_id', 'comment', 'decided_at', 'position', 'is_current', 'activated_at', 'routing', 'reminded_at'])]
class LeaveApprovalStep extends Model
{
    protected $hidden = ['routing'];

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

    /** @return BelongsToMany<EmployeeProfile, $this> */
    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(EmployeeProfile::class, 'leave_approval_step_assignees');
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function assignedTo(Builder $query, int $profileId): void
    {
        $query->where(fn (Builder $step) => $step->where('approver_profile_id', $profileId)
            ->orWhereHas('assignees', fn (Builder $assignee) => $assignee->whereKey($profileId)));
    }

    protected function casts(): array
    {
        return ['status' => LeaveRequestStatus::class, 'decided_at' => 'datetime', 'activated_at' => 'datetime', 'is_current' => 'boolean', 'routing' => 'array'];
    }
}
