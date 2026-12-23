<?php

namespace App\Http\Controllers\Administration;

use App\Enums\EmployeeRole;
use App\Http\Requests\DeleteSelectedRecords;
use App\Models\EmployeeProfile;
use App\Models\LeaveApprovalWorkflow;
use App\Models\LeavePolicyVersion;
use App\Models\Organization;
use App\Models\Team;
use App\Support\OrganizationAdminWrite;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TeamController
{
    public function index(Request $request): Response
    {
        return $this->teamList($request->user()->employeeProfile->organization);
    }

    public function create(Request $request): Response
    {
        return $this->index($request);
    }

    public function show(Request $request, int $team): Response
    {
        $organization = $request->user()->employeeProfile->organization;

        return $this->teamList($organization, $organization->teams()->findOrFail($team));
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request);
    }

    public function update(Request $request, int $team): RedirectResponse
    {
        return $this->save($request, $team);
    }

    public function destroy(Request $request, int $team): RedirectResponse
    {
        $this->deleteTeams($request, [$team]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Team deleted.')]);

        return to_route('administration.teams.index');
    }

    public function destroySelected(DeleteSelectedRecords $request): RedirectResponse
    {
        $this->deleteTeams($request, $request->ids());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Selected teams deleted.')]);

        return to_route('administration.teams.index');
    }

    /** @param list<int> $ids */
    private function deleteTeams(Request $request, array $ids): void
    {
        OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($ids): void {
            $teams = $organization->teams()->findOrFail($ids);

            foreach ($teams as $team) {
                if (LeavePolicyVersion::query()->where('team_id', $team->id)->exists()
                    || LeaveApprovalWorkflow::query()->where('team_id', $team->id)->exists()) {
                    throw ValidationException::withMessages([
                        'deletion' => __('The team “:name” is used by a leave policy or approval workflow.', ['name' => $team->name]),
                    ]);
                }

                $team->delete();
            }
        });
    }

    private function teamList(Organization $organization, ?Team $team = null): Response
    {
        return Inertia::render('administration/Teams', [
            'teams' => $organization->teams()
                ->withCount(['members', 'members as managers_count' => fn ($query) => $query->where('employee_profile_team.is_manager', true)])
                ->orderBy('name')->get(),
            'team' => $team?->load('members:id'),
            'employees' => $this->employees($organization),
        ]);
    }

    /** @return Collection<int, EmployeeProfile> */
    private function employees(Organization $organization): Collection
    {
        return $organization->employeeProfiles()
            ->with('user:id,name,email')
            ->orderBy('id')
            ->get(['id', 'user_id', 'role', 'is_active']);
    }

    private function save(Request $request, ?int $teamId = null): RedirectResponse
    {
        $actor = $request->user();
        $organization = $actor->employeeProfile->organization;

        $team = DB::transaction(function () use ($request, $organization, $teamId, $actor): Team {
            Organization::query()->lockForUpdate()->findOrFail($organization->getKey());
            $actor->unsetRelation('employeeProfile');
            abort_unless($actor->can('view-administration'), 403);

            $team = $teamId === null ? $organization->teams()->make() : $organization->teams()->findOrFail($teamId);
            $name = Rule::unique('teams')->where('organization_id', $organization->getKey());
            $member = fn () => Rule::exists('employee_profiles', 'id')->where('organization_id', $organization->getKey());

            $data = $request->validate([
                'name' => ['required', 'string', 'max:255', $name->ignoreModel($team)],
                'member_ids' => ['present', 'array'],
                'member_ids.*' => ['integer', 'distinct', $member()],
                'manager_ids' => ['present', 'array'],
                'manager_ids.*' => ['integer', 'distinct', $member()
                    ->where('role', EmployeeRole::TeamManager->value)->where('is_active', true)],
            ]);

            $team->fill(['name' => $data['name']])->save();
            $memberships = array_fill_keys($data['member_ids'], ['is_manager' => false]);
            foreach ($data['manager_ids'] as $managerId) {
                $memberships[$managerId] = ['is_manager' => true];
            }
            $team->members()->sync($memberships);

            return $team;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Team saved.')]);

        return to_route('administration.teams.show', $team);
    }
}
