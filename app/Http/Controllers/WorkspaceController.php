<?php

namespace App\Http\Controllers;

use App\Enums\LeaveRequestStatus;
use App\Leave\Calendar\TeamCalendar;
use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use App\People\PeopleOverview;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function personal(Request $request): Response
    {
        return $this->render($request, 'personal');
    }

    public function team(Request $request): Response
    {
        return $this->render($request, 'team');
    }

    public function administration(Request $request): Response
    {
        return $this->render($request, 'administration');
    }

    private function render(Request $request, string $workspace): Response
    {
        $profile = $request->user()->employeeProfile;
        abort_if($profile?->is_active === false, 403);

        return Inertia::render('Dashboard', [
            'workspace' => $workspace,
            'leaveOverview' => $workspace === 'personal' && $profile !== null ? $this->leaveOverview($profile) : null,
            'recentRequests' => $workspace === 'personal' && $profile !== null
                ? $profile->leaveRequests()->with('leaveType:id,name')->latest('id')->limit(4)
                    ->get(['id', 'leave_type_id', 'starts_on', 'ends_on', 'amount_hundredths', 'unit', 'status']) : [],
            'teamToday' => $workspace !== 'administration' && $profile !== null ? $this->teamToday($profile, app(TeamCalendar::class)) : null,
            'coverage' => $workspace === 'personal' && $profile !== null ? $this->coverage($profile) : [],
            'peopleOverview' => $workspace === 'administration' && $profile !== null
                ? app(PeopleOverview::class)->forOrganization($profile->organization) : null,
            'teamPendingApprovals' => $workspace === 'team' && $profile !== null
                ? LeaveRequest::query()->assignedTo($profile)->awaitingDecision()
                    ->where('employee_profile_id', '!=', $profile->id)->count()
                : null,
            'managedTeams' => $workspace === 'team'
                ? $profile?->teams()->where('teams.organization_id', $profile->organization_id)
                    ->wherePivot('is_manager', true)->withCount('members')->orderBy('name')->get()
                : [],
            'profile' => $profile === null ? null : [
                'id' => $profile->id,
                'role' => $profile->role->value,
                'organization' => [
                    'name' => $profile->organization->name,
                    'timezone' => $profile->organization->timezone,
                ],
            ],
        ]);
    }

    /** @return list<array{id: int, name: string, starts_on: string, ends_on: string}> */
    private function coverage(EmployeeProfile $profile): array
    {
        $utc = Date::now('UTC');
        $requests = LeaveRequest::query()->inOrganization($profile->organization_id)
            ->where('substitute_profile_id', $profile->id)->where('status', LeaveRequestStatus::Approved)
            ->where('starts_on', '<=', $utc->addDay()->toDateString())->where('ends_on', '>=', $utc->subDay()->toDateString())
            ->with('employee.user:id,name')->orderBy('ends_on')->orderBy('id')->get();

        return array_values($requests->filter(function (LeaveRequest $leave) use ($utc): bool {
            $today = $utc->setTimezone($leave->timezone)->toDateString();

            return $leave->starts_on <= $today && $leave->ends_on >= $today;
        })->map(fn (LeaveRequest $leave) => [
            'id' => $leave->id, 'name' => $leave->employee->user->name,
            'starts_on' => $leave->starts_on, 'ends_on' => $leave->ends_on,
        ])->all());
    }

    /** @return array{people_count: int, away: list<string>, partial: list<string>, counts: array{working_day: bool, available: int, partial: int, away: int, off: int}} */
    private function teamToday(EmployeeProfile $profile, TeamCalendar $calendar): array
    {
        $today = CarbonImmutable::parse(Date::now($profile->organization->timezone)->toDateString(), 'UTC');
        $people = $calendar->people($profile, null)->whereKeyNot($profile->id)
            ->with(['user:id,name', 'location:id,holiday_calendar_id'])
            ->get(['id', 'user_id', 'location_id', 'holiday_calendar_id']);
        $range = $calendar->range($profile, $people, $today, $today->addDay());

        $away = [];
        $partial = [];
        foreach ($range['events'] as $event) {
            if ($event['kind'] !== 'approved') {
                continue;
            }

            if ($event['partial']) {
                $partial[] = $event['employee'];
            } else {
                $away[] = $event['employee'];
            }
        }

        sort($away, SORT_NATURAL | SORT_FLAG_CASE);
        sort($partial, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'people_count' => $range['people_count'],
            'away' => $away,
            'partial' => $partial,
            'counts' => $range['availability'][$today->toDateString()],
        ];
    }

    /**
     * @return array{year: int, pending_count: int, balances: list<array{id: int, name: string, unit: string, reserved_hundredths: int, used_hundredths: int, available_hundredths: int}>}
     */
    private function leaveOverview(EmployeeProfile $profile): array
    {
        $year = Date::now($profile->leaveTimezone())->year;
        $balances = $profile->leaveBalances()->where('year', $year)
            ->whereHas('leaveType', fn (Builder $query) => $query->where('organization_id', $profile->organization_id))
            ->with('leaveType:id,name,unit')
            ->withAvailability()->get()
            ->sortBy('leaveType.name')->map(fn ($balance) => [
                'id' => $balance->id,
                'name' => $balance->leaveType->name,
                'unit' => $balance->leaveType->unit->value,
                'reserved_hundredths' => $balance->reservedHundredths(),
                'used_hundredths' => $balance->usedHundredths(),
                'available_hundredths' => $balance->availableHundredths(),
            ])->all();

        return [
            'year' => $year,
            'pending_count' => $profile->leaveRequests()->where('status', LeaveRequestStatus::Pending)->count(),
            'balances' => array_values($balances),
        ];
    }
}
