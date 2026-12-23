<?php

namespace App\Models;

use App\Enums\LeaveBalanceMode;
use App\Enums\LeaveUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property array<string, array{mode: string, value?: int}>|null $request_rules
 * @property LeaveUnit $unit
 * @property LeaveBalanceMode $balance_mode
 */
#[Fillable(['name', 'description', 'unit', 'balance_mode', 'balance_source_id', 'approver_profile_id', 'show_name_in_team_calendar', 'request_rules', 'request_reason_mode', 'share_request_reason', 'allow_request_attachments', 'availability'])]
class LeaveType extends Model
{
    /** @return BelongsTo<LeaveType, $this> */
    public function balanceSource(): BelongsTo
    {
        return $this->belongsTo(self::class, 'balance_source_id');
    }

    /** @return HasMany<LeaveType, $this> */
    public function sharedTypes(): HasMany
    {
        return $this->hasMany(self::class, 'balance_source_id')->where('balance_mode', LeaveBalanceMode::Shared);
    }

    /** @return BelongsToMany<ContractType, $this> */
    public function eligibleContractTypes(): BelongsToMany
    {
        return $this->belongsToMany(ContractType::class);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function availableForContract(Builder $query, ?int $contractTypeId): void
    {
        $query->where(fn (Builder $availability) => $availability->where('availability', 'everyone')
            ->when($contractTypeId !== null, fn (Builder $query) => $query
                ->orWhereHas('eligibleContractTypes', fn (Builder $contracts) => $contracts->whereKey($contractTypeId))));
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

    /** @return HasOne<LeavePolicy, $this> */
    public function defaultPolicy(): HasOne
    {
        return $this->hasOne(LeavePolicy::class)->where('is_default', true);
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
            'request_rules' => 'array',
            'share_request_reason' => 'boolean',
            'allow_request_attachments' => 'boolean',
        ];
    }
}
