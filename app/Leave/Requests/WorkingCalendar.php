<?php

namespace App\Leave\Requests;

use App\Models\EmployeeProfile;
use Carbon\CarbonImmutable;

class WorkingCalendar
{
    /**
     * @param  list<int>  $weekdays
     * @param  list<string>  $holidays
     */
    private function __construct(private array $weekdays, private array $holidays) {}

    public static function forEmployee(EmployeeProfile $employee, CarbonImmutable $start, CarbonImmutable $end): self
    {
        $organization = $employee->organization;
        $calendarId = $employee->holidayCalendarId();
        $calendar = $calendarId === null ? null : $organization->holidayCalendars()->whereKey($calendarId)->first();
        $holidays = $calendar?->holidays()->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->pluck('date')->filter(fn (string $date) => in_array(CarbonImmutable::parse($date, 'UTC')->dayOfWeekIso, $organization->working_days, true));

        return new self($organization->working_days, array_values($holidays?->all() ?? []));
    }

    /** @return array<int, int> */
    public function byYear(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $years = [];
        for ($cursor = $start; $cursor <= $end; $cursor = $lastDay->addDay()) {
            $lastDay = $cursor->endOfYear()->startOfDay()->min($end);
            $count = $this->count($cursor, $lastDay);
            if ($count > 0) {
                $years[$cursor->year] = $count;
            }
        }

        return $years;
    }

    public function count(CarbonImmutable $start, CarbonImmutable $end): int
    {
        if ($end < $start) {
            return 0;
        }

        $days = (int) $start->diffInDays($end) + 1;
        $working = intdiv($days, 7) * count($this->weekdays);
        for ($offset = 0; $offset < $days % 7; $offset++) {
            $weekday = ($start->dayOfWeekIso - 1 + $offset) % 7 + 1;
            $working += (int) in_array($weekday, $this->weekdays, true);
        }
        $from = $start->toDateString();
        $through = $end->toDateString();
        foreach ($this->holidays as $holiday) {
            $working -= (int) ($holiday >= $from && $holiday <= $through);
        }

        return $working;
    }

    /** @return list<string> */
    public function holidays(): array
    {
        return $this->holidays;
    }
}
