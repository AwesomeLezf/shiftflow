<?php

namespace App\Leave;

use App\Enums\LeaveBalanceMode;
use App\Enums\LeaveRequestStatus;
use App\Enums\LeaveUnit;
use App\Models\EmployeeProfile;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type BalancePeriod array{year: int, amount_hundredths: int, available_hundredths: int|null, remaining_hundredths: int|null}
 * @phpstan-type RequestSummary array{unit: string, working_days: int, minutes_per_day: int|null, amount_hundredths: int, pool_name: string|null, approver_name: string, periods: list<BalancePeriod>}
 */
class LeaveRequestCalculator
{
    /** @return array{summary: RequestSummary, approver_profile_id: int, reservations: list<array{leave_balance_id: int, amount_hundredths: int}>} */
    public function calculate(
        EmployeeProfile $employee,
        int $typeId,
        string $startsOn,
        string $endsOn,
        ?int $minutesPerDay,
    ): array {
        $organization = $employee->organization;
        $type = $organization->leaveTypes()->with(['balanceSource', 'approver.user'])->find($typeId);

        if ($type === null) {
            throw ValidationException::withMessages(['leave_type_id' => __('Choose a leave type from your organization.')]);
        }

        $approver = $type->approver;
        if ($approver?->is_active !== true || $approver->organization_id !== $organization->id) {
            throw ValidationException::withMessages(['leave_type_id' => __('This leave type needs an active approver. Contact your administrator.')]);
        }
        if ($approver->is($employee)) {
            throw ValidationException::withMessages(['leave_type_id' => __('This leave type assigns you as your own approver. Contact your administrator.')]);
        }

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
        $workingDaysByYear = $this->workingDaysByYear($start, $end, $organization->working_days);
        $calendarId = $employee->holiday_calendar_id ?? $employee->location->holiday_calendar_id ?? null;
        $calendar = $calendarId === null ? null : $organization->holidayCalendars()->whereKey($calendarId)->first();
        if ($calendar !== null) {
            $holidays = $calendar->holidays()->whereBetween('date', [$startsOn, $endsOn])->pluck('date');
            foreach ($holidays as $date) {
                $holiday = CarbonImmutable::parse($date, 'UTC');
                if (in_array($holiday->dayOfWeekIso, $organization->working_days, true)) {
                    $workingDaysByYear[$holiday->year]--;
                    if ($workingDaysByYear[$holiday->year] === 0) {
                        unset($workingDaysByYear[$holiday->year]);
                    }
                }
            }
        }

        if ($workingDaysByYear === []) {
            throw ValidationException::withMessages(['ends_on' => __('Choose dates that include at least one working day.')]);
        }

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
                'working_days' => array_sum($workingDaysByYear),
                'minutes_per_day' => $minutes,
                'amount_hundredths' => array_sum(array_column($periods, 'amount_hundredths')),
                'pool_name' => $pool?->name,
                'approver_name' => $approver->user->name,
                'periods' => $periods,
            ],
            'approver_profile_id' => $approver->id,
            'reservations' => $reservations,
        ];
    }

    /**
     * @param  list<int>  $workingDays
     * @return array<int, int>
     */
    private function workingDaysByYear(CarbonImmutable $start, CarbonImmutable $end, array $workingDays): array
    {
        $countByYear = [];
        for ($cursor = $start; $cursor <= $end; $cursor = $lastDay->addDay()) {
            $lastDay = $cursor->endOfYear()->startOfDay()->min($end);
            $days = (int) $cursor->diffInDays($lastDay) + 1;
            $workingCount = intdiv($days, 7) * count($workingDays);

            for ($offset = 0; $offset < $days % 7; $offset++) {
                $weekday = ($cursor->dayOfWeekIso - 1 + $offset) % 7 + 1;
                $workingCount += (int) in_array($weekday, $workingDays, true);
            }

            if ($workingCount > 0) {
                $countByYear[$cursor->year] = $workingCount;
            }
        }

        return $countByYear;
    }
}
