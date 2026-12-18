<?php

namespace App\Http\Controllers\Administration;

use App\Concerns\ProfileValidationRules;
use App\Enums\EmployeeRole;
use App\Models\EmployeeProfile;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController
{
    use ProfileValidationRules;

    public function index(Request $request): Response
    {
        $organization = $request->user()->employeeProfile->organization;
        $search = trim($request->string('search')->limit(100, '')->toString());
        $teamId = $request->integer('team');

        return Inertia::render('administration/Employees', [
            'employees' => $organization->employeeProfiles()
                ->with(['user:id,name,email', 'position:id,name', 'teams:id,name'])
                ->when($search !== '', fn (Builder $query) => $query->whereHas(
                    'user', fn (Builder $user) => $user->where(fn (Builder $matches) => $matches
                        ->whereLike('name', "%{$search}%")
                        ->orWhereLike('email', "%{$search}%")),
                ))
                ->when($teamId > 0, fn (Builder $query) => $query->whereHas('teams', fn (Builder $team) => $team->whereKey($teamId)))
                ->orderBy(User::query()->select('name')->whereColumn('users.id', 'employee_profiles.user_id'))
                ->orderBy('id')
                ->paginate(20)
                ->withQueryString(),
            'teams' => $organization->teams()->orderBy('name')->get(['id', 'name']),
            'filters' => ['search' => $search, 'team' => $teamId ?: null],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request->user()->employeeProfile->organization);
    }

    public function show(Request $request, int $employee): Response
    {
        $organization = $request->user()->employeeProfile->organization;

        return $this->form($organization, $organization->employeeProfiles()->findOrFail($employee));
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request);
    }

    public function update(Request $request, int $employee): RedirectResponse
    {
        return $this->save($request, $employee);
    }

    private function form(Organization $organization, ?EmployeeProfile $profile = null): Response
    {
        return Inertia::render('administration/EmployeeProfile', [
            'employee' => $profile?->load([
                'user:id,name,email', 'teams:id,name',
            ]),
            'positions' => $organization->positions()->orderBy('name')->get(['id', 'name']),
            'locations' => $organization->locations()->orderBy('name')->get(['id', 'name', 'timezone']),
            'holidayCalendars' => $organization->holidayCalendars()->orderBy('name')->get(['id', 'name']),
            'contractTypes' => $organization->contractTypes()->orderBy('name')->get(['id', 'name']),
            'teams' => $organization->teams()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function save(Request $request, ?int $employee = null): RedirectResponse
    {
        $actor = $request->user();
        $organization = $actor->employeeProfile->organization;

        $profile = DB::transaction(function () use ($request, $organization, $employee, $actor): EmployeeProfile {
            Organization::query()->lockForUpdate()->findOrFail($organization->getKey());
            $actor->unsetRelation('employeeProfile');
            abort_unless($actor->can('view-administration'), 403);

            $profile = $employee === null ? null : $organization->employeeProfiles()->findOrFail($employee);
            $user = $profile?->user;
            if (is_string($request->input('email'))) {
                $request->merge(['email' => Str::lower($request->input('email'))]);
            }

            $inOrganization = fn (string $table) => Rule::exists($table, 'id')->where('organization_id', $organization->getKey());

            $data = $request->validate([
                ...$this->profileRules($user?->id),
                'role' => ['required', Rule::enum(EmployeeRole::class)],
                'is_active' => ['required', 'boolean'],
                'position_id' => ['nullable', 'integer', $inOrganization('positions')],
                'location_id' => ['nullable', 'integer', $inOrganization('locations')],
                'holiday_calendar_id' => ['nullable', 'integer', $inOrganization('holiday_calendars')],
                'contract_type_id' => ['nullable', 'integer', $inOrganization('contract_types')],
                'work_email' => ['nullable', 'email', 'max:255'],
                'work_phone' => ['nullable', 'string', 'max:40', 'regex:/^[+0-9(). -]+$/'],
                'hired_on' => ['nullable', 'date_format:Y-m-d'],
                'work_percentage' => ['sometimes', 'required', 'integer', 'between:1,100'],
                'team_ids' => ['present', 'array'],
                'team_ids.*' => ['integer', 'distinct', $inOrganization('teams')],
            ]);

            $role = EmployeeRole::from($data['role']);
            $active = (bool) $data['is_active'];

            if (($role !== EmployeeRole::Administrator || ! $active) && $profile?->isOnlyActiveAdministrator()) {
                throw ValidationException::withMessages([
                    'role' => __('The organization must have an active administrator.'),
                ]);
            }

            $user ??= new User(['password' => Str::random(48)]);
            $user->fill(Arr::only($data, ['name', 'email']));
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
            $user->save();

            $profile ??= $user->employeeProfile()->make(['organization_id' => $organization->getKey()]);
            $profile->fill(Arr::except($data, ['name', 'email', 'team_ids']))->save();
            $profile->teams()->sync($data['team_ids']);

            if ($role !== EmployeeRole::TeamManager || ! $active) {
                $profile->teams()->newPivotQuery()->update(['is_manager' => false]);
            }

            return $profile;
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $employee === null ? __('Employee created.') : __('Employee profile saved.'),
        ]);

        if ($profile->user_id === $actor->id && ($profile->role !== EmployeeRole::Administrator || ! $profile->is_active)) {
            return $profile->is_active ? to_route('dashboard') : to_route('home');
        }

        return to_route('administration.employees.show', $profile);
    }
}
