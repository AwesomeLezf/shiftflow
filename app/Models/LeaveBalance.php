<?php

namespace App\Models;

use App\Enums\LeaveRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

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

    /** @return HasManyThrough<LeaveUsage, LeaveReservation, $this> */
    public function usages(): HasManyThrough
    {
        return $this->hasManyThrough(LeaveUsage::class, LeaveReservation::class)->whereDoesntHave('refund');
    }

    /** @return HasMany<LeaveBalanceEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(LeaveBalanceEntry::class);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function withAvailability(Builder $query): void
    {
        $query->withSum('pendingReservations as reserved_hundredths', 'amount_hundredths')
            ->withSum('usages as used_hundredths', 'amount_hundredths')
            ->withSum('entries as movements_hundredths', 'amount_hundredths');
    }

    public function reservedHundredths(): int
    {
        return (int) $this->getAttribute('reserved_hundredths');
    }

    public function usedHundredths(): int
    {
        return (int) $this->getAttribute('used_hundredths');
    }

    public function movementsHundredths(): int
    {
        return (int) $this->getAttribute('movements_hundredths');
    }

    public function totalHundredths(): int
    {
        return $this->amount_hundredths + $this->movementsHundredths();
    }

    public function availableHundredths(): int
    {
        return $this->totalHundredths() - $this->reservedHundredths() - $this->usedHundredths();
    }

    protected function casts(): array
    {
        return ['year' => 'integer', 'amount_hundredths' => 'integer'];
    }
}
