<?php

namespace App\Leave\Balances;

use App\Enums\LeaveAccrualFrequency;
use App\Enums\LeaveBalanceEntryKind;
use App\Enums\LeaveBalanceMode;
use App\Leave\Policies\LeavePolicyCalculator;
use App\Models\EmployeeProfile;
use App\Models\LeaveBalance;
use App\Models\LeavePolicyVersion;
use App\Models\LeaveType;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PostLeaveAccruals
{
    public function __construct(private LeavePolicyCalculator $calculator) {}

    public function run(Organization $organization, CarbonImmutable $through, ?int $poolId = null): int
    {
        $pools = $organization->leaveTypes()->where('balance_mode', LeaveBalanceMode::Own)->whereHas('policies')
            ->when($poolId !== null, fn ($query) => $query->whereKey($poolId))->pluck('id');

        return $this->post($organization, $through, $pools);
    }

    public function postDefaultsForEmployee(Organization $organization, EmployeeProfile $employee, CarbonImmutable $through): void
    {
        $pools = $organization->leaveTypes()->where('balance_mode', LeaveBalanceMode::Own)->whereHas('defaultPolicy')->pluck('id');
        $this->post($organization, $through, $pools, $employee->id);
    }

    /** @param Collection<int, int> $pools */
    private function post(Organization $organization, CarbonImmutable $through, Collection $pools, ?int $employeeId = null): int
    {
        if ($pools->isEmpty()) {
            return 0;
        }

        $posted = 0;
        $organization->employeeProfiles()->where('is_active', true)
            ->when($employeeId !== null, fn ($query) => $query->whereKey($employeeId))
            ->eachById(function (EmployeeProfile $employee) use ($organization, $pools, $through, &$posted): void {
                foreach ($pools as $poolId) {
                    $posted += DB::transaction(function () use ($organization, $employee, $poolId, $through): int {
                        $locked = Organization::query()->lockForUpdate()->findOrFail($organization->id);
                        $profile = $locked->employeeProfiles()->with('teams')->find($employee->id);
                        if ($profile?->is_active !== true) {
                            return 0;
                        }

                        $pool = $locked->leaveTypes()->where('balance_mode', LeaveBalanceMode::Own)->whereKey($poolId)
                            ->where(fn (Builder $query) => $query->availableForContract($profile->contract_type_id)
                                ->orWhereHas('sharedTypes', fn (Builder $shared) => $shared
                                    ->where('organization_id', $locked->id)->availableForContract($profile->contract_type_id)))
                            ->first();
                        if ($pool === null) {
                            return 0;
                        }

                        $count = $through->year > 1900
                            ? $this->postYear($profile, $pool, $through->startOfYear()->subDay(), false)
                            : 0;

                        return $count + $this->postYear($profile, $pool, $through, true);
                    });
                }
            });

        return $posted;
    }

    private function postYear(EmployeeProfile $employee, LeaveType $pool, CarbonImmutable $through, bool $rollOver): int
    {
        $hired = $employee->hired_on === null ? null : CarbonImmutable::parse($employee->hired_on, 'UTC');
        if ($hired !== null && $hired > $through) {
            return 0;
        }

        $checkpoints = $this->checkpoints($pool, $through, $hired);
        $balance = $pool->balances()->firstOrNew(['employee_profile_id' => $employee->id, 'year' => $through->year]);
        $accruals = $balance->exists ? $balance->entries()->where('kind', LeaveBalanceEntryKind::Accrual)->get() : collect();
        $annualKey = 'annual:'.$through->year;
        $accrued = (int) $accruals->sum('amount_hundredths');
        $latestAccrual = $accruals->max('effective_on');
        $annualPosted = $accruals->contains('event_key', $annualKey);
        $hasOpeningBalance = $balance->exists && ($balance->amount_hundredths > 0 || $balance->openingChanges()->exists());
        $posted = 0;

        foreach ($checkpoints as $date) {
            try {
                $plan = $this->calculator->plan($employee, $pool, $date->toDateString());
            } catch (ValidationException) {
                // A policy may not apply yet, or a required hire date may be missing.
                continue;
            }

            $version = $plan['version'];
            if ($version->policy->is_default && $hasOpeningBalance) {
                continue;
            }
            if ($rollOver) {
                $posted += $this->transfer($employee, $pool, $balance, $version, $date);
                $rollOver = false;
            }

            if ($annualPosted || ($latestAccrual !== null && $date->toDateString() <= $latestAccrual)) {
                continue;
            }

            $annual = $version->frequency === LeaveAccrualFrequency::Annual;
            $amount = $annual ? max(0, $plan['grants'][0]['amount_hundredths'] - $accrued) : 0;
            if (! $annual && $date->day === $date->daysInMonth) {
                foreach ($plan['grants'] as $grant) {
                    if ($grant['date'] === $date->toDateString()) {
                        $amount = $grant['amount_hundredths'];
                        break;
                    }
                }
            }

            if ($amount === 0) {
                if ($version->policy->is_default) {
                    $this->ensureBalance($balance);
                }

                continue;
            }

            $this->ensureBalance($balance);
            $balance->entries()->create([
                'kind' => LeaveBalanceEntryKind::Accrual,
                'event_key' => $annual ? $annualKey : 'monthly:'.$date->format('Y-m'),
                'effective_on' => $date->toDateString(),
                'amount_hundredths' => $amount,
                'leave_policy_version_id' => $version->id,
            ]);
            $accrued += $amount;
            $annualPosted = $annual;
            $latestAccrual = $date->toDateString();
            $posted++;
        }

        return $posted;
    }

    private function transfer(
        EmployeeProfile $employee,
        LeaveType $pool,
        LeaveBalance $target,
        LeavePolicyVersion $version,
        CarbonImmutable $date,
    ): int {
        if ($version->carryover_limit_hundredths === 0
            || ($target->exists && $target->entries()->where('event_key', 'carryover-in')->exists())) {
            return 0;
        }

        $source = $pool->balances()->where('employee_profile_id', $employee->id)
            ->where('year', $target->year - 1)->withAvailability()->first();
        $amount = min($version->carryover_limit_hundredths, max(0, $source?->availableHundredths() ?? 0));

        if ($source === null || $amount === 0) {
            return 0;
        }

        $this->ensureBalance($target);
        $shared = ['effective_on' => $date->toDateString(), 'leave_policy_version_id' => $version->id];
        $source->entries()->create([
            ...$shared,
            'kind' => LeaveBalanceEntryKind::CarryoverOut,
            'event_key' => 'carryover-out',
            'related_balance_id' => $target->id,
            'amount_hundredths' => -$amount,
        ]);
        $target->entries()->create([
            ...$shared,
            'kind' => LeaveBalanceEntryKind::CarryoverIn,
            'event_key' => 'carryover-in',
            'related_balance_id' => $source->id,
            'amount_hundredths' => $amount,
        ]);

        return 2;
    }

    private function ensureBalance(LeaveBalance $balance): void
    {
        if (! $balance->exists) {
            $balance->fill(['amount_hundredths' => 0])->save();
        }
    }

    /** @return list<CarbonImmutable> */
    private function checkpoints(LeaveType $pool, CarbonImmutable $through, ?CarbonImmutable $hired): array
    {
        $start = $through->startOfYear();
        $dates = [$start, $through, $hired ?? $start];
        for ($month = $start; $month <= $through; $month = $month->addMonth()) {
            $dates[] = $month->endOfMonth()->startOfDay();
        }

        $versions = LeavePolicyVersion::query()->whereHas('policy', fn ($query) => $query->where('leave_type_id', $pool->id))
            ->where('effective_from', '<=', $through->toDateString())->get(['effective_from', 'minimum_tenure_months']);
        foreach ($versions as $version) {
            $dates[] = CarbonImmutable::parse($version->effective_from, 'UTC');
            if ($hired !== null) {
                $dates[] = $hired->addMonthsNoOverflow($version->minimum_tenure_months);
            }
        }

        return array_values(collect($dates)->filter(fn (CarbonImmutable $date) => $date >= $start && $date <= $through)
            ->unique(fn (CarbonImmutable $date) => $date->toDateString())->sort()->all());
    }
}
