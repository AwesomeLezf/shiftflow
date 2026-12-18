<?php

namespace App\Models;

use App\Enums\LeaveRequestStatus;
use App\Enums\LeaveUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Date;

/**
 * @property LeaveUnit $unit
 * @property LeaveRequestStatus $status
 */
#[Fillable([
    'leave_type_id', 'starts_on', 'ends_on', 'timezone', 'unit', 'working_days',
    'minutes_per_day', 'amount_hundredths', 'status', 'substitute_profile_id', 'leave_approval_workflow_version_id', 'reason', 'share_reason', 'withdrawn_at', 'withdrawn_by_user_id',
])]
class LeaveRequest extends Model
{
    protected $hidden = ['reason', 'share_reason'];

    /** @return BelongsTo<EmployeeProfile, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'employee_profile_id');
    }

    /** @return BelongsTo<LeaveType, $this> */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    /** @return BelongsTo<EmployeeProfile, $this> */
    public function substitute(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'substitute_profile_id');
    }

    /** @return HasMany<LeaveRequestAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(LeaveRequestAttachment::class);
    }

    /** @return HasMany<LeaveReservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(LeaveReservation::class);
    }

    /** @return HasOne<LeaveApprovalStep, $this> */
    public function approvalStep(): HasOne
    {
        return $this->hasOne(LeaveApprovalStep::class)->where('is_current', true);
    }

    /** @return HasMany<LeaveApprovalStep, $this> */
    public function approvalSteps(): HasMany
    {
        return $this->hasMany(LeaveApprovalStep::class)->orderBy('position');
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function inOrganization(Builder $query, int $organizationId): void
    {
        $query->whereHas('employee', fn (Builder $employee) => $employee->where('organization_id', $organizationId));
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function assignedTo(Builder $query, EmployeeProfile $approver): void
    {
        $query->inOrganization($approver->organization_id)
            ->whereHas('approvalStep', fn (Builder $step) => $step->assignedTo($approver->id));
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function visibleTo(Builder $query, EmployeeProfile $profile): void
    {
        $query->inOrganization($profile->organization_id)
            ->where(fn (Builder $leave) => $leave
                ->where('employee_profile_id', $profile->id)
                ->orWhereHas('approvalSteps', fn (Builder $step) => $step->assignedTo($profile->id)
                    ->where(fn (Builder $active) => $active->where('is_current', true)->orWhereNotNull('activated_at'))));
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function awaitingDecision(Builder $query): void
    {
        $query->where('status', LeaveRequestStatus::Pending)
            ->whereHas('approvalStep', fn (Builder $step) => $step->where('status', LeaveRequestStatus::Pending));
    }

    public function canWithdraw(): bool
    {
        return $this->status === LeaveRequestStatus::Pending
            || ($this->status === LeaveRequestStatus::Approved && $this->starts_on > Date::now($this->timezone)->toDateString());
    }

    protected function casts(): array
    {
        return [
            'unit' => LeaveUnit::class,
            'status' => LeaveRequestStatus::class,
            'working_days' => 'integer',
            'share_reason' => 'boolean',
            'withdrawn_at' => 'datetime',
            'minutes_per_day' => 'integer',
            'amount_hundredths' => 'integer',
        ];
    }
}
