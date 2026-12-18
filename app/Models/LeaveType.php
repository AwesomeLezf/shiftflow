<?php

namespace App\Models;

use App\Enums\LeaveBalanceMode;
use App\Enums\LeaveUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property LeaveUnit $unit
 * @property LeaveBalanceMode $balance_mode
 */
#[Fillable(['name', 'description', 'unit', 'balance_mode', 'balance_source_id', 'approver_profile_id', 'show_name_in_team_calendar'])]
class LeaveType extends Model
{
    /** @return BelongsTo<LeaveType, $this> */
    public function balanceSource(): BelongsTo
    {
        return $this->belongsTo(self::class, 'balance_source_id');
    }

    /** @return BelongsTo<EmployeeProfile, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'approver_profile_id');
    }

    /** @return HasMany<LeaveBalance, $this> */
    public function balances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    /** @return HasMany<LeavePolicy, $this> */
    public function policies(): HasMany
    {
        return $this->hasMany(LeavePolicy::class);
    }

    /** @return HasMany<LeaveApprovalWorkflow, $this> */
    public function approvalWorkflows(): HasMany
    {
        return $this->hasMany(LeaveApprovalWorkflow::class);
    }

    public function balancePool(): ?self
    {
        return match ($this->balance_mode) {
            LeaveBalanceMode::Own => $this,
            LeaveBalanceMode::Shared => $this->balanceSource,
            LeaveBalanceMode::Unlimited => null,
        };
    }

    protected function casts(): array
    {
        return [
            'unit' => LeaveUnit::class,
            'balance_mode' => LeaveBalanceMode::class,
            'show_name_in_team_calendar' => 'boolean',
        ];
    }
}
