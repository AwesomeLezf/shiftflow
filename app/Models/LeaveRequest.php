<?php

namespace App\Models;

use App\Enums\LeaveRequestStatus;
use App\Enums\LeaveUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property LeaveUnit $unit
 * @property LeaveRequestStatus $status
 */
#[Fillable([
    'leave_type_id', 'starts_on', 'ends_on', 'timezone', 'unit', 'working_days',
    'minutes_per_day', 'amount_hundredths', 'status',
])]
class LeaveRequest extends Model
{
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

    /** @return HasMany<LeaveReservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(LeaveReservation::class);
    }

    /** @return HasOne<LeaveApprovalStep, $this> */
    public function approvalStep(): HasOne
    {
        return $this->hasOne(LeaveApprovalStep::class);
    }

    protected function casts(): array
    {
        return [
            'unit' => LeaveUnit::class,
            'status' => LeaveRequestStatus::class,
            'working_days' => 'integer',
            'minutes_per_day' => 'integer',
            'amount_hundredths' => 'integer',
        ];
    }
}
