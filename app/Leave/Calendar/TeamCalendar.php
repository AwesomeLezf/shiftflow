<?php

namespace App\Leave\Calendar;

use App\Enums\EmployeeRole;
use App\Enums\LeaveRequestStatus;
use App\Models\EmployeeProfile;
use App\Models\Holiday;
use App\Models\LeaveApprovalStep;
use App\Models\LeaveRequest;
use App\Models\Organization;
use App\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @phpstan-type DaySummary array{working_day: bool, available: int, partial: int, away: int, off: int}
 * @phpstan-type HolidayEvent array{kind: 'holiday', name: string, count: int, start: string, end: string}
 * @phpstan-type LeaveEvent array{kind: 'approved'|'pending', employee: string, leave_type_id: int|null, leave_type: string|null, substitute: string|null, partial: bool, start: string, end: string}
 */
class TeamCalendar
{
    /** @return HasMany<Team, Organization> */
    public function teams(EmployeeProfile $viewer): HasMany
    {
        $teams = $viewer->organization->teams();
        if ($viewer->role !== EmployeeRole::Administrator) {
            $teams->whereHas('members', fn (Builder $members) => $members->whereKey($viewer->id)
                ->when($viewer->role === EmployeeRole::TeamManager, fn (Builder $query) => $query
                    ->where('employee_profile_team.is_manager', true)));
        }

        return $teams;
    }

    /** @return HasMany<EmployeeProfile, Organization> */
    public function people(EmployeeProfile $viewer, ?int $teamId): HasMany
    {
        $people = $viewer->organization->employeeProfiles()->where('is_active', true);
        if ($teamId !== null) {
            $team = $this->teams($viewer)->whereKey($teamId)->firstOrFail();

            return $people->whereHas('teams', fn (Builder $teams) => $teams->whereKey($team->id));
        }

        if ($viewer->role !== EmployeeRole::Administrator) {
            $teams = $this->teams($viewer)->select('teams.id');
            $people->where(fn (Builder $query) => $query->whereKey($viewer->id)
                ->orWhereHas('teams', fn (Builder $membership) => $membership->whereIn('teams.id', $teams->getQuery())));
        }

        return $people;
    }

    /**
     * @param  Collection<int, EmployeeProfile>  $people
     * @return array{events: list<HolidayEvent|LeaveEvent>, availability: array<string, DaySummary>, people_count: int}
     */
    public function range(EmployeeProfile $viewer, Collection $people, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $organization = $viewer->organization;
        $calendarIds = $people->map(fn (EmployeeProfile $person) => $person->holidayCalendarId())->filter()->unique()->values();
        $holidays = Holiday::query()->whereIn('holiday_calendar_id', $organization->holidayCalendars()
            ->whereKey($calendarIds->all())->select('holiday_calendars.id')->getQuery())
            ->where('date', '>=', $start->toDateString())->where('date', '<', $end->toDateString())
            ->get()->groupBy('holiday_calendar_id')->map(fn ($calendar) => $calendar->keyBy('date'));

        $requests = LeaveRequest::query()->inOrganization($organization->id)
            ->whereIn('employee_profile_id', $people->modelKeys())
            ->where('starts_on', '<', $end->toDateString())->where('ends_on', '>=', $start->toDateString())
            ->whereHas('leaveType', fn (Builder $types) => $types->where('organization_id', $organization->id))
            ->where(fn (Builder $query) => $query->where('status', LeaveRequestStatus::Approved)
                ->orWhere(fn (Builder $pending) => $pending->where('status', LeaveRequestStatus::Pending)->visibleTo($viewer)))
            ->addSelect(['reviewed_by_viewer' => LeaveApprovalStep::query()->selectRaw('count(*)')
                ->whereColumn('leave_request_id', 'leave_requests.id')->assignedTo($viewer->id)
                ->where(fn (Builder $active) => $active->where('is_current', true)->orWhereNotNull('activated_at'))])
            ->with(['leaveType:id,name,show_name_in_team_calendar',
                'substitute:id,organization_id,user_id', 'substitute.user:id,name'])
            ->orderBy('id')->get()->groupBy('employee_profile_id');

        $weekdays = [];
        for ($date = $start; $date < $end; $date = $date->addDay()) {
            $weekdays[$date->toDateString()] = in_array($date->dayOfWeekIso, $organization->working_days, true);
        }
        $counts = [];

        $holidayEvents = [];
        $events = [];
        foreach ($people as $person) {
            $daysOff = $holidays->get($person->holidayCalendarId() ?? 0);
            $working = [];
            foreach ($weekdays as $date => $workingDay) {
                $holiday = $daysOff?->get($date);
                if ($holiday instanceof Holiday) {
                    $name = $holiday->source === 'poland' ? __($holiday->name) : $holiday->name;
                    $holidayEvents[$date][$name] = ($holidayEvents[$date][$name] ?? 0) + 1;
                }

                if ($holiday !== null || ! $workingDay) {
                    $counts[$date]['off'] = ($counts[$date]['off'] ?? 0) + 1;

                    continue;
                }

                $working[$date] = 'available';
            }

            foreach ($requests->get($person->id, collect()) as $leave) {
                $details = $person->id === $viewer->id || (int) $leave->reviewed_by_viewer > 0;
                $showType = $details || $leave->leaveType->show_name_in_team_calendar;
                $partial = $leave->minutes_per_day !== null && $leave->minutes_per_day < $organization->minutes_per_workday;
                $event = [
                    'kind' => $leave->status === LeaveRequestStatus::Pending ? 'pending' : 'approved',
                    'employee' => $person->user->name,
                    'leave_type_id' => $showType ? $leave->leave_type_id : null,
                    'leave_type' => $showType ? $leave->leaveType->name : null,
                    'substitute' => $details && $leave->substitute?->organization_id === $organization->id
                        ? $leave->substitute->user->name : null,
                    'partial' => $partial,
                ];

                $days = [];
                foreach (array_keys($working) as $date) {
                    if ($date < $leave->starts_on || $date > $leave->ends_on) {
                        continue;
                    }
                    $days[] = $date;
                    if ($leave->status === LeaveRequestStatus::Approved) {
                        $working[$date] = $partial && $working[$date] !== 'away' ? 'partial' : 'away';
                    }
                }

                foreach ($this->consecutiveRanges($days) as $range) {
                    $events[] = [...$event, ...$range];
                }
            }

            foreach ($working as $date => $status) {
                $counts[$date][$status] = ($counts[$date][$status] ?? 0) + 1;
            }
        }

        foreach ($holidayEvents as $date => $names) {
            foreach ($names as $name => $count) {
                $events[] = [
                    'kind' => 'holiday', 'name' => (string) $name, 'count' => $count,
                    'start' => $date, 'end' => CarbonImmutable::parse($date, 'UTC')->addDay()->toDateString(),
                ];
            }
        }

        $availability = [];
        foreach ($weekdays as $date => $workingDay) {
            $availability[$date] = [
                'working_day' => $workingDay,
                'available' => $counts[$date]['available'] ?? 0,
                'partial' => $counts[$date]['partial'] ?? 0,
                'away' => $counts[$date]['away'] ?? 0,
                'off' => $counts[$date]['off'] ?? 0,
            ];
        }

        return ['events' => $events, 'availability' => $availability, 'people_count' => $people->count()];
    }

    /**
     * @param  list<string>  $dates
     * @return list<array{start: string, end: string}>
     */
    private function consecutiveRanges(array $dates): array
    {
        $ranges = [];
        foreach ($dates as $date) {
            $end = CarbonImmutable::parse($date, 'UTC')->addDay()->toDateString();
            $last = array_key_last($ranges);
            if ($last !== null && $ranges[$last]['end'] === $date) {
                $ranges[$last]['end'] = $end;
            } else {
                $ranges[] = ['start' => $date, 'end' => $end];
            }
        }

        return $ranges;
    }
}
