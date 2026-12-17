<?php

namespace App\Leave\Holidays;

use Carbon\CarbonImmutable;

class PolishPublicHolidays
{
    // Article 1, consolidated text (Journal of Laws 2025, item 296).
    public const SOURCE_URL = 'https://eli.gov.pl/eli/DU/2025/296/ogl/pol';

    private const EASTER_SUNDAYS = [
        2025 => '04-20',
        2026 => '04-05',
        2027 => '03-28',
        2028 => '04-16',
        2029 => '04-01',
        2030 => '04-21',
        2031 => '04-13',
        2032 => '03-28',
        2033 => '04-17',
        2034 => '04-09',
        2035 => '03-25',
    ];

    /** @return list<int> */
    public function years(): array
    {
        return array_keys(self::EASTER_SUNDAYS);
    }

    /** @return array<string, string> */
    public function forYear(int $year): array
    {
        $easter = CarbonImmutable::parse($year.'-'.self::EASTER_SUNDAYS[$year], 'UTC');
        $holidays = [
            "$year-01-01" => "New Year's Day",
            "$year-01-06" => 'Epiphany',
            "$year-05-01" => 'Labour Day',
            "$year-05-03" => 'Constitution Day',
            "$year-08-15" => 'Assumption Day',
            "$year-11-01" => "All Saints' Day",
            "$year-11-11" => 'Independence Day',
            "$year-12-24" => 'Christmas Eve',
            "$year-12-25" => 'Christmas Day',
            "$year-12-26" => 'Second Day of Christmas',
            $easter->toDateString() => 'Easter Sunday',
            $easter->addDay()->toDateString() => 'Easter Monday',
            $easter->addDays(49)->toDateString() => 'Pentecost',
            $easter->addDays(60)->toDateString() => 'Corpus Christi',
        ];
        ksort($holidays);

        return $holidays;
    }
}
