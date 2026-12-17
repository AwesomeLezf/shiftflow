<?php

namespace App\Http\Controllers\Administration;

use App\Leave\Holidays\PolishPublicHolidays;
use App\Models\Holiday;
use App\Models\HolidayCalendar;
use App\Models\Organization;
use App\Support\OrganizationAdminWrite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class HolidayCalendarController
{
    public function index(Request $request, PolishPublicHolidays $source): Response
    {
        $organization = $request->user()->employeeProfile->organization;
        $data = $request->validate([
            'calendar' => ['nullable', 'integer'],
            'year' => ['nullable', 'integer', 'between:1900,9999'],
            'preview' => ['nullable', 'boolean'],
        ]);
        $year = (int) ($data['year'] ?? Date::now($organization->timezone)->year);
        $calendars = $organization->holidayCalendars()->orderBy('name')->get(['id', 'name']);
        $calendar = isset($data['calendar']) ? $calendars->find((int) $data['calendar']) : $calendars->first();
        abort_if(isset($data['calendar']) && $calendar === null, 404);

        $holidays = $calendar?->holidays()->whereBetween('date', ["$year-01-01", "$year-12-31"])
            ->orderBy('date')->get(['id', 'date', 'name', 'source']);
        $preview = null;
        if ($request->boolean('preview') && $holidays !== null && in_array($year, $source->years(), true)) {
            $saved = $holidays->keyBy('date');
            $preview = [];
            foreach ($source->forYear($year) as $date => $name) {
                $preview[] = ['date' => $date, 'name' => __($name), 'existing' => $saved->has($date)];
            }
        }

        return Inertia::render('administration/HolidayCalendars', [
            'calendars' => $calendars,
            'calendarId' => $calendar?->id,
            'year' => $year,
            'holidays' => $holidays?->map(fn (Holiday $holiday) => [
                'id' => $holiday->id,
                'date' => $holiday->date,
                'name' => $holiday->source === 'poland' ? __($holiday->name) : $holiday->name,
                'source' => $holiday->source,
            ]) ?? [],
            'preview' => $preview,
            'importYears' => $source->years(),
            'sourceUrl' => $source::SOURCE_URL,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $calendar = OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($request): HolidayCalendar {
            return $organization->holidayCalendars()->create($request->validate([
                'name' => ['required', 'string', 'max:255', Rule::unique('holiday_calendars')->where('organization_id', $organization->id)],
            ]));
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Holiday calendar created.')]);

        return to_route('administration.holiday-calendars.index', ['calendar' => $calendar->id]);
    }

    public function import(Request $request, int $calendar, PolishPublicHolidays $source): RedirectResponse
    {
        $data = $request->validate(['year' => ['required', 'integer', Rule::in($source->years())]]);
        $year = (int) $data['year'];
        $candidates = $source->forYear($year);
        $added = OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($calendar, $candidates): int {
            $target = $organization->holidayCalendars()->findOrFail($calendar);
            $existing = $target->holidays()->whereIn('date', array_keys($candidates))->pluck('date')->all();
            $new = array_diff_key($candidates, array_fill_keys($existing, true));
            foreach ($new as $date => $name) {
                $target->holidays()->create(['date' => $date, 'name' => $name, 'source' => 'poland']);
            }

            return count($new);
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Import complete. Added: :added. Already in calendar: :existing.', [
                'added' => $added, 'existing' => count($candidates) - $added,
            ]),
        ]);

        return to_route('administration.holiday-calendars.index', ['calendar' => $calendar, 'year' => $year]);
    }

    public function storeDay(Request $request, int $calendar): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:1900,9999'],
            'date' => ['required', 'date_format:Y-m-d'],
            'name' => ['required', 'string', 'max:255'],
        ]);
        if (! str_starts_with($data['date'], $data['year'].'-')) {
            throw ValidationException::withMessages(['date' => __('Choose a date in the selected year.')]);
        }

        OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($calendar, $data): void {
            $target = $organization->holidayCalendars()->findOrFail($calendar);
            if ($target->holidays()->where('date', $data['date'])->exists()) {
                throw ValidationException::withMessages(['date' => __('This date is already in the calendar.')]);
            }

            $target->holidays()->create(['date' => $data['date'], 'name' => $data['name'], 'source' => 'manual']);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Day off added.')]);

        return to_route('administration.holiday-calendars.index', ['calendar' => $calendar, 'year' => $data['year']]);
    }

    public function destroyDay(Request $request, int $calendar, int $holiday): RedirectResponse
    {
        $year = OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($calendar, $holiday): int {
            $day = $organization->holidayCalendars()->findOrFail($calendar)->holidays()->findOrFail($holiday);
            $year = (int) substr($day->date, 0, 4);
            $day->delete();

            return $year;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Day off removed.')]);

        return to_route('administration.holiday-calendars.index', ['calendar' => $calendar, 'year' => $year]);
    }
}
