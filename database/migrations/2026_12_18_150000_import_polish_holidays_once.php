<?php

use App\Leave\Holidays\PolishPublicHolidays;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('holiday_calendars', function (Blueprint $table): void {
            $table->boolean('polish_holidays_imported')->default(false);
        });

        $source = new PolishPublicHolidays;
        $companyCalendars = DB::table('holiday_calendars')
            ->selectRaw('min(id) as id')->groupBy('organization_id');

        foreach (DB::table('holiday_calendars')->whereIn('id', $companyCalendars)->lazyById() as $calendar) {
            $importedYears = DB::table('holidays')
                ->where('holiday_calendar_id', $calendar->id)
                ->where('source', 'poland')
                ->pluck('date')
                ->map(fn (string $date): int => (int) substr($date, 0, 4))
                ->unique();

            if ($importedYears->isEmpty()) {
                continue;
            }

            $years = array_values(array_filter(range(2025, 2035), fn (int $year): bool => $year > $importedYears->min()
                && ! $importedYears->containsStrict($year)));
            $source->import($calendar->id, $years);
            DB::table('holiday_calendars')->where('id', $calendar->id)->update(['polish_holidays_imported' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('holiday_calendars', function (Blueprint $table): void {
            $table->dropColumn('polish_holidays_imported');
        });
    }
};
