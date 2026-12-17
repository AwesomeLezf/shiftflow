<?php

namespace App\Leave\Policies;

use App\Enums\LeaveAccrualFrequency;
use App\Models\EmployeeProfile;
use App\Models\LeavePolicyVersion;
use App\Models\LeaveType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type PolicyInputs array{employee_id: int, pool_id: int, as_of: string, hired_on: string|null, work_percentage: int, contract_type_id: int|null, location_id: int|null, team_ids: list<int>, tenure_months: int|null, previous_available_hundredths: int}
 * @phpstan-type PolicyResult array{policy_id: int, policy_name: string, version_id: int, effective_from: string, pool_name: string, unit: string, frequency: string, annual_allowance_hundredths: int, entitlement_hundredths: int, accrued_hundredths: int, carryover_hundredths: int, carryover_limit_hundredths: int, total_hundredths: int, grants: list<array{date: string, amount_hundredths: int, due: bool}>}
 */
class LeavePolicyCalculator
{
    /** @return array{inputs: PolicyInputs, result: PolicyResult, fingerprint: string} */
    public function preview(EmployeeProfile $employee, LeaveType $pool, string $asOf): array
    {
        $date = CarbonImmutable::parse($asOf, 'UTC');
        $hired = $employee->hired_on === null ? null : CarbonImmutable::parse($employee->hired_on, 'UTC');
        if ($hired !== null && $hired > $date) {
            throw ValidationException::withMessages([
                'as_of' => __('The preview date must be on or after the hire date.'),
            ]);
        }

        $tenure = $hired === null ? null : $this->completedMonths($hired, $date);
        $teamIds = array_values($employee->teams()->where('teams.organization_id', $employee->organization_id)
            ->orderBy('teams.id')->pluck('teams.id')->all());

        $version = $this->applicableVersion($employee, $pool, $asOf, $teamIds, $tenure ?? 0);
        if ($version->prorate_first_year && $hired === null) {
            throw ValidationException::withMessages([
                'employee_profile_id' => __('Set the employee hire date before previewing first-year proration.'),
            ]);
        }

        $previousBalance = $pool->balances()->where('employee_profile_id', $employee->id)
            ->where('year', $date->year - 1)->withAvailability()->first();
        $previousAvailable = max(0, $previousBalance?->availableHundredths() ?? 0);
        $carryover = min($previousAvailable, $version->carryover_limit_hundredths);

        $yearStart = $date->startOfYear();
        $eligibleFrom = $hired === null ? $yearStart : $yearStart->max($hired);
        $employmentPercentage = $version->prorate_work_percentage ? $employee->work_percentage : 100;
        $grants = $this->grants($version, $eligibleFrom, $date, $employmentPercentage);
        $accrued = array_sum(array_column(array_filter($grants, fn (array $grant) => $grant['due']), 'amount_hundredths'));

        $inputs = [
            'employee_id' => $employee->id,
            'pool_id' => $pool->id,
            'as_of' => $asOf,
            'hired_on' => $employee->hired_on,
            'work_percentage' => $employee->work_percentage,
            'contract_type_id' => $employee->contract_type_id,
            'location_id' => $employee->location_id,
            'team_ids' => $teamIds,
            'tenure_months' => $tenure,
            'previous_available_hundredths' => $previousAvailable,
        ];
        $result = [
            'policy_id' => $version->policy->id,
            'policy_name' => $version->policy->name,
            'version_id' => $version->id,
            'effective_from' => $version->effective_from,
            'pool_name' => $pool->name,
            'unit' => $pool->unit->value,
            'frequency' => $version->frequency->value,
            'annual_allowance_hundredths' => $version->annual_hundredths,
            'entitlement_hundredths' => array_sum(array_column($grants, 'amount_hundredths')),
            'accrued_hundredths' => $accrued,
            'carryover_hundredths' => $carryover,
            'carryover_limit_hundredths' => $version->carryover_limit_hundredths,
            'total_hundredths' => $accrued + $carryover,
            'grants' => $grants,
        ];

        return [
            'inputs' => $inputs,
            'result' => $result,
            'fingerprint' => hash('sha256', json_encode([$inputs, $result], JSON_THROW_ON_ERROR)),
        ];
    }

    /** @param list<int> $teamIds */
    private function applicableVersion(EmployeeProfile $employee, LeaveType $pool, string $asOf, array $teamIds, int $tenure): LeavePolicyVersion
    {
        $version = LeavePolicyVersion::query()->with('policy')
            ->whereHas('policy', fn (Builder $query) => $query
                ->where('organization_id', $employee->organization_id)->where('leave_type_id', $pool->id))
            ->where('effective_from', '<=', $asOf)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('leave_policy_versions as newer')
                ->whereColumn('newer.leave_policy_id', 'leave_policy_versions.leave_policy_id')
                ->whereColumn('newer.effective_from', '>', 'leave_policy_versions.effective_from')
                ->where('newer.effective_from', '<=', $asOf))
            ->where(fn (Builder $query) => $query->whereNull('contract_type_id')->orWhere('contract_type_id', $employee->contract_type_id))
            ->where(fn (Builder $query) => $query->whereNull('location_id')->orWhere('location_id', $employee->location_id))
            ->where(fn (Builder $query) => $query->whereNull('work_percentage')->orWhere('work_percentage', $employee->work_percentage))
            ->where(fn (Builder $query) => $query->whereNull('team_id')->orWhereIn('team_id', $teamIds))
            ->where('minimum_tenure_months', '<=', $tenure)
            ->orderByDesc('priority')->orderBy('leave_policy_id')->first();

        if ($version === null) {
            throw ValidationException::withMessages([
                'leave_type_id' => __('No effective leave policy matches this employee and date.'),
            ]);
        }

        return $version;
    }

    private function completedMonths(CarbonImmutable $hired, CarbonImmutable $date): int
    {
        $months = ($date->year - $hired->year) * 12 + $date->month - $hired->month;

        return $months - (int) ($hired->addMonthsNoOverflow($months) > $date);
    }

    /** @return list<array{date: string, amount_hundredths: int, due: bool}> */
    private function grants(
        LeavePolicyVersion $version,
        CarbonImmutable $eligibleFrom,
        CarbonImmutable $asOf,
        int $employmentPercentage,
    ): array {
        $monthDays = $eligibleFrom->daysInMonth;
        $eligibleMonths = 13 - $eligibleFrom->month;
        $firstMonthWeight = $version->prorate_first_year ? $monthDays - $eligibleFrom->day + 1 : $monthDays;
        $weightPerYear = ($version->prorate_first_year ? 12 : $eligibleMonths) * $monthDays;
        $yearAllowance = $version->annual_hundredths * $employmentPercentage;
        $denominator = $weightPerYear * 100;

        if ($version->frequency === LeaveAccrualFrequency::Annual) {
            $weight = $firstMonthWeight + ($eligibleMonths - 1) * $monthDays;

            return [[
                'date' => $eligibleFrom->toDateString(),
                'amount_hundredths' => $this->roundAmount($yearAllowance * $weight, $denominator),
                'due' => true,
            ]];
        }

        $grants = [];
        $previous = 0;
        for ($offset = 0; $offset < $eligibleMonths; $offset++) {
            $weight = $firstMonthWeight + $offset * $monthDays;
            $cumulative = $this->roundAmount($yearAllowance * $weight, $denominator);
            $day = $eligibleFrom->startOfMonth()->addMonths($offset)->endOfMonth()->startOfDay();
            $grants[] = [
                'date' => $day->toDateString(),
                'amount_hundredths' => $cumulative - $previous,
                'due' => $day <= $asOf,
            ];
            $previous = $cumulative;
        }

        return $grants;
    }

    private function roundAmount(int $numerator, int $denominator): int
    {
        return intdiv($numerator + intdiv($denominator, 2), $denominator);
    }
}
