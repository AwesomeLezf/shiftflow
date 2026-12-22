<?php

namespace App\Leave\Holidays;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

class PolishPublicHolidays
{
    // Article 1, consolidated text (Journal of Laws 2025, item 296).
    public const SOURCE_URL = 'https://eli.gov.pl/eli/DU/2025/296/ogl/pol';

    public const FIRST_YEAR = 2025;

    private const FIXED = [
        '01-01' => "New Year's Day",
        '01-06' => 'Epiphany',
        '05-01' => 'Labour Day',
        '05-03' => 'Constitution Day',
        '08-15' => 'Assumption Day',
        '11-01' => "All Saints' Day",
        '11-11' => 'Independence Day',
        '12-24' => 'Christmas Eve',
        '12-25' => 'Christmas Day',
        '12-26' => 'Second Day of Christmas',
    ];

    private const EASTER_OFFSETS = [
        0 => 'Easter Sunday',
        1 => 'Easter Monday',
        49 => 'Pentecost',
        60 => 'Corpus Christi',
    ];

    /** @return list<array{name: string, monthDay: string|null}> */
    public function rules(): array
    {
        $rules = [];
        foreach (self::FIXED as $date => $name) {
            $rules[] = ['name' => __($name), 'monthDay' => $date];
        }
        foreach (self::EASTER_OFFSETS as $name) {
            $rules[] = ['name' => __($name), 'monthDay' => null];
        }

        return $rules;
    }

    /** @param  list<int>  $years */
    public function import(int $calendar, array $years): int
    {
        $now = Date::now();
        $added = 0;
        foreach ($years as $year) {
            $rows = [];
            foreach ($this->forYear($year) as $date => $name) {
                $rows[] = [
                    'holiday_calendar_id' => $calendar,
                    'date' => $date,
                    'name' => $name,
                    'source' => 'poland',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            $added += DB::table('holidays')->insertOrIgnore($rows);
        }

        return $added;
    }

    /** @return array<string, string> */
    public function forYear(int $year): array
    {
        $holidays = [];
        foreach (self::FIXED as $date => $name) {
            $holidays["$year-$date"] = $name;
        }

        $easter = $this->easterSunday($year);
        foreach (self::EASTER_OFFSETS as $offset => $name) {
            $holidays[$easter->addDays($offset)->toDateString()] = $name;
        }
        ksort($holidays);

        return $holidays;
    }

    private function easterSunday(int $year): CarbonImmutable
    {
        // Gregorian computus (Meeus/Jones/Butcher algorithm).
        $goldenNumber = $year % 19;
        $century = intdiv($year, 100);
        $yearOfCentury = $year % 100;
        $moon = (19 * $goldenNumber + $century - intdiv($century, 4)
            - intdiv($century - intdiv($century + 8, 25) + 1, 3) + 15) % 30;
        $weekday = (32 + 2 * ($century % 4) + 2 * intdiv($yearOfCentury, 4) - $moon - $yearOfCentury % 4) % 7;
        $correction = intdiv($goldenNumber + 11 * $moon + 22 * $weekday, 451);
        $date = $moon + $weekday - 7 * $correction + 114;

        return CarbonImmutable::createMidnightDate($year, intdiv($date, 31), $date % 31 + 1, 'UTC');
    }
}
