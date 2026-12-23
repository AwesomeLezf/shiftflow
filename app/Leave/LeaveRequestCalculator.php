<?php

namespace App\Leave;

use App\Enums\LeaveBalanceMode;
use App\Enums\LeaveRequestStatus;
use App\Enums\LeaveUnit;
use App\Leave\Approval\ApprovalRouting;
use App\Leave\Requests\PositionCoverage;
use App\Leave\Requests\RequestRuleEvaluator;
use App\Leave\Requests\WorkingCalendar;
use App\Models\EmployeeProfile;
use App\Models\LeaveType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-import-type Plan from ApprovalRouting
 *
 * @phpstan-type BalancePeriod array{year: int, amount_hundredths: int, available_hundredths: int|null, remaining_hundredths: int|null}
 * @phpstan-type RequestSummary array{unit: string, working_days: int, minutes_per_day: int|null, amount_hundredths: int, pool_name: string|null, approver_name: string, approval_steps: int, warnings: list<string>, periods: list<BalancePeriod>}
 */
class LeaveRequestCalculator
{
    public function __construct(
        private ApprovalRouting $routing,
        private RequestRuleEvaluator $rules,
        private PositionCoverage $coverage,
    ) {}

    /** @return array{summary: RequestSummary, type: LeaveType, approval: Plan, reservations: list<array{leave_balance_id: int, amount_hundredths: int}>} */
    public function calculate(
        EmployeeProfile $employee,
        int $typeId,
        string $startsOn,
        string $endsOn,
        ?int $minutesPerDay,
        ?EmployeeProfile $substitute = null,
    ): array {
        $organization = $employee->organization;
        $type = $organization->leaveTypes()->availableForContract($employee->contract_type_id)
            ->with(['balanceSource', 'approver.user'])->find($typeId);

        if ($type === null) {
            throw ValidationException::withMessages(['leave_type_id' => __('Choose a leave type available to you.')]);
        }

        $approval = $this->routing->plan($employee, $type);

        if ($employee->leaveRequests()->whereIn('status', [LeaveRequestStatus::Pending, LeaveRequestStatus::Approved])
            ->where('starts_on', '<=', $endsOn)->where('ends_on', '>=', $startsOn)->exists()) {
            throw ValidationException::withMessages(['starts_on' => __('These dates overlap with a pending or approved request.')]);
        }

        if ($minutesPerDay !== null && ($type->unit !== LeaveUnit::Hours || $minutesPerDay > $organization->minutes_per_workday)) {
            throw ValidationException::withMessages([
                'minutes_per_day' => __('Enter minutes for an hourly leave type within the configured workday.'),
            ]);
        }

        $minutes = $type->unit === LeaveUnit::Hours ? ($minutesPerDay ?? $organization->minutes_per_workday) : null;
        $start = CarbonImmutable::parse($startsOn, 'UTC');
        $end = CarbonImmutable::parse($endsOn, 'UTC');
        $calendar = WorkingCalendar::forEmployee(
            $employee,
            $start->startOfWeek(CarbonInterface::MONDAY),
            $end->startOfWeek(CarbonInterface::MONDAY)->addDays(6),
        );
        $workingDaysByYear = $calendar->byYear($start, $end);

        if ($workingDaysByYear === []) {
            throw ValidationException::withMessages(['ends_on' => __('Choose dates that include at least one working day.')]);
        }

        $workingDays = array_sum($workingDaysByYear);
        $warnings = $this->rules->warnings($employee, $type, $calendar, $start, $end, $workingDays, $substitute);
        $this->coverage->ensureAvailable($employee, $calendar, $start, $end);

        $pool = $type->balancePool();
        if ($type->balance_mode !== LeaveBalanceMode::Unlimited
            && ($pool === null || $pool->organization_id !== $organization->id
                || $pool->balance_mode !== LeaveBalanceMode::Own || $pool->unit !== $type->unit)) {
            throw ValidationException::withMessages(['leave_type_id' => __('The balance pool for this leave type is unavailable.')]);
        }

        $balances = $pool?->balances()->where('employee_profile_id', $employee->id)
            ->whereBetween('year', [$start->year, $end->year])
            ->withAvailability()->get()->keyBy('year');

        $periods = [];
        $reservations = [];
        foreach ($workingDaysByYear as $year => $days) {
            $amount = $minutes === null ? $days * 100 : intdiv($days * $minutes * 100 + 30, 60);
            $available = null;
            if ($pool !== null) {
                $balance = $balances?->get($year);
                $available = $balance?->availableHundredths() ?? 0;

                if ($balance === null || $available < $amount) {
                    throw ValidationException::withMessages([
                        'leave_type_id' => __('There is not enough available balance for :year.', ['year' => $year]),
                    ]);
                }

                $reservations[] = ['leave_balance_id' => $balance->id, 'amount_hundredths' => $amount];
            }

            $periods[] = [
                'year' => $year,
                'amount_hundredths' => $amount,
                'available_hundredths' => $available,
                'remaining_hundredths' => $available === null ? null : $available - $amount,
            ];
        }

        return [
            'summary' => [
                'unit' => $type->unit->value,
                'working_days' => $workingDays,
                'warnings' => $warnings,
                'minutes_per_day' => $minutes,
                'amount_hundredths' => array_sum(array_column($periods, 'amount_hundredths')),
                'pool_name' => $pool?->name,
                'approver_name' => $approval['first']->isEmpty()
                    ? __('Automatic approval')
                    : $approval['first']->map(fn (EmployeeProfile $profile) => $profile->user->name)->implode(', '),
                'approval_steps' => count($approval['steps']),
                'periods' => $periods,
            ],
            'type' => $type,
            'approval' => $approval,
            'reservations' => $reservations,
        ];
    }
}
