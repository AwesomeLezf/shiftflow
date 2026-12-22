<?php

namespace App\Models;

use App\Leave\Holidays\PolishPublicHolidays;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name'])]
class HolidayCalendar extends Model
{
    protected function casts(): array
    {
        return [
            'polish_holidays_imported' => 'boolean',
            'polish_holidays_stored_through' => 'integer',
        ];
    }

    /** @return HasMany<Holiday, $this> */
    public function holidays(): HasMany
    {
        return $this->hasMany(Holiday::class);
    }

    /** @return HasMany<RecurringHoliday, $this> */
    public function recurringHolidays(): HasMany
    {
        return $this->hasMany(RecurringHoliday::class);
    }

    /** @return array<string, string> */
    public function holidaysBetween(CarbonImmutable $start, CarbonImmutable $end): array
    {
        if ($end < $start) {
            return [];
        }

        $from = $start->toDateString();
        $through = $end->toDateString();
        $holidays = [];
        if ($this->polish_holidays_imported) {
            $source = new PolishPublicHolidays;
            $firstYear = max($start->year, PolishPublicHolidays::FIRST_YEAR, ($this->polish_holidays_stored_through ?? 0) + 1);
            for ($year = $firstYear; $year <= $end->year; $year++) {
                foreach ($source->forYear($year) as $date => $name) {
                    if ($date >= $from && $date <= $through) {
                        $holidays[$date] = __($name);
                    }
                }
            }
        }

        foreach ($this->recurringHolidays as $holiday) {
            for ($year = $start->year; $year <= $end->year; $year++) {
                $date = "$year-{$holiday->month_day}";
                if ($date >= $from && $date <= $through && ($holiday->month_day !== '02-29' || checkdate(2, 29, $year))) {
                    $holidays[$date] = $holiday->name;
                }
            }
        }

        foreach ($this->holidays()->whereBetween('date', [$from, $through])->get() as $holiday) {
            if ($holiday->source === 'poland') {
                $holidays[$holiday->date] ??= __($holiday->name);
            } else {
                $holidays[$holiday->date] = $holiday->name;
            }
        }
        ksort($holidays);

        return $holidays;
    }
}
