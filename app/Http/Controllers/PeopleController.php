<?php

namespace App\Http\Controllers;

use App\Models\EmployeeProfile;
use App\Models\Organization;
use App\Models\Team;
use App\Models\User;
use App\People\HrFieldAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PeopleController
{
    public function index(Request $request): Response
    {
        $organization = $this->organization($request);
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'team' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = $data['search'] ?? '';
        $teamId = isset($data['team']) ? (int) $data['team'] : null;
        if ($teamId !== null) {
            $organization->teams()->findOrFail($teamId);
        }

        return Inertia::render('people/Directory', [
            'people' => $this->profiles($organization)
                ->when($search !== '', fn (Builder $query) => $query
                    ->whereHas('user', fn (Builder $user) => $user->whereLike('name', '%'.$search.'%')))
                ->when($teamId !== null, fn (Builder $query) => $query
                    ->whereHas('teams', fn (Builder $team) => $team->whereKey($teamId)))
                ->orderBy(User::query()->select('name')->whereColumn('users.id', 'employee_profiles.user_id'))
                ->orderBy('id')->paginate(20)->withQueryString()
                ->through(fn (EmployeeProfile $profile) => $this->card($profile)),
            'teams' => $organization->teams()->orderBy('name')->get(['id', 'name']),
            'filters' => ['search' => $search, 'team' => $teamId],
        ]);
    }

    public function show(Request $request, int $person, HrFieldAccess $access): Response
    {
        $organization = $this->organization($request);
        $profile = $this->profiles($organization)->whereKey($person)->firstOrFail();
        $profile->load(['teams' => fn ($relation) => $relation->where('teams.organization_id', $organization->id)
            ->orderBy('teams.name')->select('teams.id', 'teams.name')->with([
                'managers' => fn ($managers) => $managers->where('employee_profiles.organization_id', $organization->id)
                    ->with('user:id,name'),
            ])]);

        return Inertia::render('people/Contact', [
            'canAccessHr' => $access->contexts($request->user()->employeeProfile, $profile) !== [],
            'person' => [
                ...$this->card($profile),
                'work_email' => $profile->work_email,
                'work_phone' => $profile->work_phone,
                'team_contacts' => $profile->teams->map(fn (Team $team) => [
                    'id' => $team->id,
                    'name' => $team->name,
                    'managers' => $team->managers->sortBy('user.name')->values()->map(fn (EmployeeProfile $manager) => [
                        'id' => $manager->id, 'name' => $manager->user->name,
                    ]),
                ]),
            ],
        ]);
    }

    private function organization(Request $request): Organization
    {
        $profile = $request->user()->employeeProfile;
        abort_unless($profile?->is_active === true, 403);

        return $profile->organization;
    }

    /** @return HasMany<EmployeeProfile, Organization> */
    private function profiles(Organization $organization): HasMany
    {
        return $organization->employeeProfiles()->where('is_active', true)
            ->select(['id', 'organization_id', 'is_active', 'user_id', 'position_id', 'location_id', 'work_email', 'work_phone'])
            ->with([
                'user:id,name',
                'position' => fn ($relation) => $relation->where('organization_id', $organization->id)->select('id', 'name'),
                'location' => fn ($relation) => $relation->where('organization_id', $organization->id)->select('id', 'name'),
                'teams' => fn ($relation) => $relation->where('teams.organization_id', $organization->id)
                    ->orderBy('teams.name')->select('teams.id', 'teams.name'),
            ]);
    }

    /** @return array{id: int, name: string, position: string|null, location: string|null, teams: list<string>} */
    private function card(EmployeeProfile $profile): array
    {
        return [
            'id' => $profile->id,
            'name' => $profile->user->name,
            'position' => $profile->position->name ?? null,
            'location' => $profile->location->name ?? null,
            'teams' => array_values($profile->teams->map(fn (Team $team) => $team->name)->all()),
        ];
    }
}
