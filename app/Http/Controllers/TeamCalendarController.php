<?php

namespace App\Http\Controllers;

use App\Leave\Calendar\TeamCalendar;
use App\Models\EmployeeProfile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TeamCalendarController
{
    public function show(Request $request, TeamCalendar $calendar): Response
    {
        $profile = $request->user()->employeeProfile;
        abort_unless($profile?->is_active === true, 403);

        return Inertia::render('leave/TeamCalendar', [
            'teams' => $calendar->teams($profile)->orderBy('name')->get(['id', 'name']),
            'today' => Date::now($profile->organization->timezone)->toDateString(),
        ]);
    }

    public function events(Request $request, TeamCalendar $calendar): JsonResponse
    {
        $profile = $request->user()->employeeProfile;
        abort_unless($profile?->is_active === true, 403);

        $data = $request->validate([
            'start' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01'],
            'end' => ['required', 'date_format:Y-m-d', 'after:start'],
            'team' => ['nullable', 'integer', 'min:1'],
            'employee' => ['nullable', 'integer', 'min:1'],
        ]);
        $start = CarbonImmutable::parse($data['start'], 'UTC');
        $end = CarbonImmutable::parse($data['end'], 'UTC');
        if ($end > $start->addDays(62)) {
            throw ValidationException::withMessages(['end' => __('Choose a calendar range of 62 days or fewer.')]);
        }

        $people = $calendar->people($profile, isset($data['team']) ? (int) $data['team'] : null)
            ->with(['user:id,name', 'location:id,holiday_calendar_id'])
            ->get(['id', 'user_id', 'location_id', 'holiday_calendar_id'])->sortBy('user.name')->values();
        $selected = $people;
        if (isset($data['employee'])) {
            $employee = $people->find((int) $data['employee']);
            abort_if($employee === null, 404);
            $selected = new Collection([$employee]);
        }

        return response()->json([
            ...$calendar->range($profile, $selected, $start, $end),
            'people' => $people->map(fn (EmployeeProfile $person) => ['id' => $person->id, 'name' => $person->user->name]),
        ])->header('Cache-Control', 'private, no-store');
    }
}
