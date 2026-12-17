<?php

namespace App\Models;

use App\Enums\LeaveRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['employee_profile_id', 'year', 'amount_hundredths'])]
class LeaveBalance extends Model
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

    /** @return HasMany<OpeningBalanceChange, $this> */
    public function openingChanges(): HasMany
    {
        return $this->hasMany(OpeningBalanceChange::class);
    }

    /** @return HasMany<LeaveReservation, $this> */
    public function pendingReservations(): HasMany
    {
        return $this->hasMany(LeaveReservation::class)
            ->whereHas('leaveRequest', fn (Builder $query) => $query->where('status', LeaveRequestStatus::Pending));
    }

    protected function casts(): array
    {
        return ['year' => 'integer', 'amount_hundredths' => 'integer'];
    }
}
