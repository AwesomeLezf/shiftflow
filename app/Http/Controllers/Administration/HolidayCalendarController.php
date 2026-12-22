<?php

namespace App\Http\Controllers\Administration;

use App\Leave\Holidays\HolidayXml;
use App\Leave\Holidays\PolishPublicHolidays;
use App\Models\Holiday;
use App\Models\HolidayCalendar;
use App\Models\Organization;
use App\Models\RecurringHoliday;
use App\Support\OrganizationAdminWrite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class HolidayCalendarController
{
    public function index(Request $request, PolishPublicHolidays $source): Response
    {
        $organization = $request->user()->employeeProfile->organization;
        $data = $request->validate(['calendar' => ['nullable', 'integer']]);
        $calendar = $organization->holidayCalendar;
        abort_if(isset($data['calendar']) && (int) $data['calendar'] !== $calendar?->id, 404);

        $holidays = $calendar?->holidays()->where('source', '!=', 'poland')
            ->orderBy('date')->get(['id', 'date', 'name', 'source']);

        return Inertia::render('administration/HolidayCalendars', [
            'calendarName' => $calendar?->name,
            'calendarId' => $calendar?->id,
            'hasLegacyCalendars' => $calendar !== null && $organization->holidayCalendars()->whereKeyNot($calendar->id)->exists(),
            'holidays' => $holidays?->map(fn (Holiday $holiday) => [
                'id' => $holiday->id,
                'date' => $holiday->date,
                'name' => $holiday->name,
                'source' => $holiday->source,
            ]) ?? [],
            'recurringHolidays' => $calendar?->recurringHolidays()->orderBy('month_day')->get()
                ->map(fn (RecurringHoliday $holiday) => [
                    'id' => $holiday->id,
                    'name' => $holiday->name,
                    'monthDay' => $holiday->month_day,
                ]) ?? [],
            'polishHolidaysImported' => $calendar->polish_holidays_imported ?? false,
            'polishHolidayRules' => $source->rules(),
            'sourceUrl' => $source::SOURCE_URL,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $calendar = OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($request): HolidayCalendar {
            if ($organization->holidayCalendars()->exists()) {
                throw ValidationException::withMessages([
                    'name' => __('This organization already has a holiday calendar.'),
                ]);
            }

            return $organization->holidayCalendars()->create($request->validate([
                'name' => ['required', 'string', 'max:255'],
            ]));
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Holiday calendar created.')]);

        return to_route('administration.holiday-calendars.index', ['calendar' => $calendar->id]);
    }

    public function import(Request $request, int $calendar): RedirectResponse
    {
        OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($calendar): void {
            $target = $organization->holidayCalendar()->whereKey($calendar)->firstOrFail();
            $target->forceFill(['polish_holidays_imported' => true])->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Recurring Polish public holidays enabled.')]);

        return to_route('administration.holiday-calendars.index', ['calendar' => $calendar]);
    }

    public function showXmlImport(Request $request, int $calendar): Response
    {
        $target = $request->user()->employeeProfile->organization->holidayCalendar()->whereKey($calendar)->firstOrFail();

        return Inertia::render('administration/HolidayXmlImport', ['calendarId' => $target->id]);
    }

    public function importXml(Request $request, int $calendar, HolidayXml $xml): RedirectResponse
    {
        $request->user()->employeeProfile->organization->holidayCalendar()->whereKey($calendar)->firstOrFail();
        $request->validate(['file' => ['required', 'file', 'max:256']]);
        $dates = $xml->parse($request->file('file')->getContent());
        $added = OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($calendar, $dates): int {
            $target = $organization->holidayCalendar()->whereKey($calendar)->firstOrFail();
            $now = Date::now();
            $rows = [];
            foreach ($dates as $date => $name) {
                $rows[] = [
                    'holiday_calendar_id' => $target->id,
                    'date' => $date,
                    'name' => $name,
                    'source' => 'xml',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $added = 0;
            foreach (array_chunk($rows, 100) as $chunk) {
                $added += Holiday::query()->insertOrIgnore($chunk);
            }

            return $added;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Import complete. Added: :added. Already in calendar: :existing.', [
            'added' => $added, 'existing' => count($dates) - $added,
        ])]);

        return to_route('administration.holiday-calendars.index', ['calendar' => $calendar]);
    }

    public function storeDay(Request $request, int $calendar): RedirectResponse
    {
        $data = $request->validate([
            'frequency' => ['sometimes', 'required', 'in:once,annual'],
            'date' => ['exclude_if:frequency,annual', 'required', 'date_format:Y-m-d'],
            'day' => ['exclude_unless:frequency,annual', 'required', 'integer', 'between:1,31'],
            'month' => ['exclude_unless:frequency,annual', 'required', 'integer', 'between:1,12'],
            'name' => ['required', 'string', 'max:255'],
        ]);
        OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($calendar, $data): void {
            $target = $organization->holidayCalendar()->whereKey($calendar)->firstOrFail();
            if (($data['frequency'] ?? 'once') === 'annual') {
                if (! checkdate((int) $data['month'], (int) $data['day'], 2000)) {
                    throw ValidationException::withMessages(['day' => __('Choose a valid day for this month.')]);
                }

                $monthDay = sprintf('%02d-%02d', $data['month'], $data['day']);
                if ($target->recurringHolidays()->where('month_day', $monthDay)->exists()) {
                    throw ValidationException::withMessages(['day' => __('A recurring day off already exists for this day and month.')]);
                }

                $target->recurringHolidays()->create(['month_day' => $monthDay, 'name' => $data['name']]);

                return;
            }

            if ($target->holidays()->where('date', $data['date'])->exists()) {
                throw ValidationException::withMessages(['date' => __('This date is already in the calendar.')]);
            }

            $target->holidays()->create(['date' => $data['date'], 'name' => $data['name'], 'source' => 'manual']);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Day off added.')]);

        return to_route('administration.holiday-calendars.index', ['calendar' => $calendar]);
    }

    public function destroyDay(Request $request, int $calendar, int $holiday): RedirectResponse
    {
        OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($calendar, $holiday): void {
            $organization->holidayCalendar()->whereKey($calendar)->firstOrFail()->holidays()
                ->where('source', '!=', 'poland')->findOrFail($holiday)->delete();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Day off removed.')]);

        return to_route('administration.holiday-calendars.index', ['calendar' => $calendar]);
    }

    public function destroyRecurringDay(Request $request, int $calendar, int $holiday): RedirectResponse
    {
        OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($calendar, $holiday): void {
            $organization->holidayCalendar()->whereKey($calendar)->firstOrFail()->recurringHolidays()
                ->findOrFail($holiday)->delete();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Day off removed.')]);

        return to_route('administration.holiday-calendars.index', ['calendar' => $calendar]);
    }
}
