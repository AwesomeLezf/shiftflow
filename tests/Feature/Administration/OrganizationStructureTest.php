<?php

namespace Tests\Feature\Administration;

use App\Enums\EmployeeRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrganizationStructureTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_configure_the_organization_and_create_an_employee(): void
    {
        $organization = $this->organization('studio');
        $administrator = $this->account($organization, EmployeeRole::Administrator);
        $this->actingAs($administrator)->withoutVite();

        $this->patch(route('administration.settings.update'), [
            'name' => 'Studio', 'timezone' => 'Europe/Paris',
        ])->assertRedirect(route('administration.settings.show'));
        $this->assertSame('Europe/Paris', $organization->fresh()->timezone);

        foreach ([
            'positions' => ['name' => 'Designer'],
            'locations' => ['name' => 'Warsaw', 'timezone' => 'Europe/Warsaw'],
            'contract-types' => ['name' => 'Permanent'],
        ] as $catalog => $data) {
            $this->post(route('administration.catalog.store', $catalog), $data)
                ->assertRedirect(route('administration.catalog.index', $catalog));
        }

        $position = $organization->positions()->sole();
        $location = $organization->locations()->sole();
        $contract = $organization->contractTypes()->sole();

        $this->post(route('administration.teams.store'), [
            'name' => 'Design', 'member_ids' => [], 'manager_ids' => [],
        ])->assertSessionHasNoErrors();
        $design = $organization->teams()->sole();
        $people = $organization->teams()->create(['name' => 'People']);

        $this->get(route('administration.teams.create'))
            ->assertInertia(fn (Assert $page) => $page->component('administration/Teams', false)
                ->where('team', null)->has('teams', 2)->has('employees', 1));

        $this->post(route('administration.employees.store'), [
            'name' => 'Taylor Reed',
            'email' => 'TAYLOR@example.com',
            'role' => EmployeeRole::TeamManager->value,
            'is_active' => true,
            'position_id' => $position->id,
            'location_id' => $location->id,
            'contract_type_id' => $contract->id,
            'hired_on' => '2026-12-17',
            'team_ids' => [$design->id, $people->id],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $user = User::query()->where('email', 'taylor@example.com')->sole();
        $employee = $user->employeeProfile;
        $this->assertNull($user->email_verified_at);
        $this->assertSame($organization->id, $employee->organization_id);
        $this->assertSame(EmployeeRole::TeamManager, $employee->role);
        $this->assertSame($location->id, $employee->location_id);
        $this->assertSame($contract->id, $employee->contract_type_id);

        $this->get(route('administration.employees.index', ['search' => 'REED', 'team' => $design->id]))
            ->assertInertia(fn (Assert $page) => $page->component('administration/Employees', false)
                ->has('employees.data', 1)
                ->where('employees.data.0.user.name', 'Taylor Reed')
                ->where('employees.data.0.position.name', 'Designer')
                ->has('employees.data.0.teams', 2));

        $this->get(route('administration.employees.show', $employee))
            ->assertInertia(fn (Assert $page) => $page->component('administration/EmployeeProfile', false)
                ->where('employee.role', EmployeeRole::TeamManager->value)
                ->where('employee.position_id', $position->id)
                ->where('employee.hired_on', '2026-12-17')
                ->has('employee.teams', 2));

        Notification::fake();
        $this->post(route('logout'));
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_organization_boundaries_and_administrator_gate_are_enforced(): void
    {
        $organization = $this->organization('studio');
        $administrator = $this->account($organization, EmployeeRole::Administrator);
        $manager = $this->account($organization, EmployeeRole::TeamManager);
        $outside = $this->organization('outside');
        $outsideUser = $this->account($outside, EmployeeRole::TeamManager);
        $outsideTeam = $outside->teams()->create(['name' => 'External team']);
        $outsidePosition = $outside->positions()->create(['name' => 'External position']);

        $this->actingAs($manager)->get(route('administration.employees.index'))->assertForbidden();
        $this->actingAs($administrator)->get(route('administration.employees.show', $outsideUser->employeeProfile))->assertNotFound();
        $this->patch(route('administration.catalog.update', ['catalog' => 'positions', 'entry' => $outsidePosition]), ['name' => 'Changed'])
            ->assertNotFound();

        $this->postJson(route('administration.employees.store'), [
            'name' => 'Taylor Reed', 'email' => 'taylor@example.com',
            'role' => EmployeeRole::Employee->value, 'is_active' => true,
            'position_id' => $outsidePosition->id, 'team_ids' => [$outsideTeam->id],
        ])->assertUnprocessable()->assertJsonValidationErrors(['position_id', 'team_ids.0']);
        $this->assertDatabaseMissing('users', ['email' => 'taylor@example.com']);

        $this->postJson(route('administration.teams.store'), [
            'name' => 'Design', 'member_ids' => [], 'manager_ids' => [$outsideUser->employeeProfile->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('manager_ids.0');
    }

    public function test_team_assignment_adds_membership_and_role_changes_revoke_management(): void
    {
        $organization = $this->organization('studio');
        $administrator = $this->account($organization, EmployeeRole::Administrator);
        $manager = $this->account($organization, EmployeeRole::TeamManager);
        $employee = $this->account($organization, EmployeeRole::Employee);
        $design = $organization->teams()->create(['name' => 'Design']);
        $people = $organization->teams()->create(['name' => 'People']);
        $profile = $manager->employeeProfile;

        $this->actingAs($administrator)->withoutVite();
        $this->patchJson(route('administration.teams.update', $design), [
            'name' => 'Design', 'member_ids' => [], 'manager_ids' => [$employee->employeeProfile->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('manager_ids.0');

        $editTeam = route('administration.teams.show', $design);
        $this->patch(route('administration.teams.update', $design), [
            'name' => 'Design', 'member_ids' => [$employee->employeeProfile->id], 'manager_ids' => [$profile->id],
        ])->assertSessionHasNoErrors()->assertRedirect($editTeam);
        $this->get($editTeam)->assertInertia(fn (Assert $page) => $page
            ->component('administration/Teams', false)
            ->where('team.id', $design->id)->has('team.members', 2)
            ->where('teams.0.members_count', 2)->where('teams.0.managers_count', 1));
        $people->members()->attach($profile);
        $this->assertSame(2, $profile->teams()->count());

        $this->get(route('administration.teams.index'))
            ->assertInertia(fn (Assert $page) => $page->component('administration/Teams', false)
                ->where('team', null)->where('teams.0.members_count', 2)->where('teams.0.managers_count', 1));

        $this->actingAs($manager)->get(route('team.workspace'))
            ->assertInertia(fn (Assert $page) => $page->has('managedTeams', 1)->where('managedTeams.0.name', 'Design'));

        $this->actingAs($administrator)->patch(route('administration.employees.update', $profile), [
            'name' => $manager->name, 'email' => $manager->email,
            'role' => EmployeeRole::Employee->value, 'is_active' => true,
            'team_ids' => [$design->id, $people->id],
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, $profile->teams()->count());
        $this->assertFalse($profile->teams()->wherePivot('is_manager', true)->exists());
        $this->actingAs($manager->fresh())->get(route('team.workspace'))->assertForbidden();
    }

    public function test_the_last_active_administrator_cannot_be_deactivated_or_delete_their_account(): void
    {
        $organization = $this->organization('studio');
        $administrator = $this->account($organization, EmployeeRole::Administrator);
        $this->actingAs($administrator)->patchJson(route('administration.employees.update', $administrator->employeeProfile), [
            'name' => $administrator->name, 'email' => $administrator->email,
            'role' => EmployeeRole::Administrator->value, 'is_active' => false, 'team_ids' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->deleteJson(route('profile.destroy'), ['password' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertAuthenticatedAs($administrator);
        $this->assertTrue($administrator->employeeProfile()->sole()->is_active);
    }

    public function test_team_deletion_removes_assignments_and_protects_workflows_and_other_organizations(): void
    {
        $organization = $this->organization('studio');
        $administrator = $this->account($organization, EmployeeRole::Administrator);
        $manager = $this->account($organization, EmployeeRole::TeamManager);
        $team = $organization->teams()->create(['name' => 'Design']);
        $team->members()->attach($manager->employeeProfile, ['is_manager' => true]);
        $protected = $organization->teams()->create(['name' => 'People']);
        $organization->leaveTypes()->create(['name' => 'Annual leave', 'unit' => 'days', 'balance_mode' => 'unlimited'])
            ->approvalWorkflows()->create(['team_id' => $protected->id, 'scope_key' => 'team:'.$protected->id]);
        $external = $this->organization('outside')->teams()->create(['name' => 'External team']);

        $this->actingAs($manager)->deleteJson(route('administration.teams.destroy', $team))->assertForbidden();
        $this->actingAs($administrator)->deleteJson(route('administration.teams.destroy', $external))->assertNotFound();
        $bulk = route('administration.teams.destroy-selected');
        $this->deleteJson($bulk, ['ids' => [$team->id, $external->id]])->assertNotFound();
        $this->deleteJson($bulk, ['ids' => [$team->id, $protected->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('deletion');
        $this->assertModelExists($team);
        $another = $organization->teams()->create(['name' => 'Operations']);
        $this->delete($bulk, ['ids' => [$team->id, $another->id]])->assertRedirect(route('administration.teams.index'));

        $this->assertModelMissing($team);
        $this->assertModelMissing($another);
        $this->assertModelExists($protected);
        $this->assertModelExists($external);
        $this->assertModelExists($manager);
        $this->assertSame(0, $manager->employeeProfile->teams()->count());
    }

    public function test_catalog_entries_can_be_deleted_after_they_are_unassigned(): void
    {
        $organization = $this->organization('studio');
        $administrator = $this->account($organization, EmployeeRole::Administrator);
        $employee = $this->account($organization, EmployeeRole::Employee)->employeeProfile;
        $this->actingAs($administrator);

        foreach ([
            'positions' => [$organization->positions()->create(['name' => 'Designer']), 'position_id'],
            'locations' => [$organization->locations()->create(['name' => 'Warsaw', 'timezone' => 'Europe/Warsaw']), 'location_id'],
            'contract-types' => [$organization->contractTypes()->create(['name' => 'Permanent']), 'contract_type_id'],
        ] as $catalog => [$entry, $column]) {
            $url = route('administration.catalog.destroy', ['catalog' => $catalog, 'entry' => $entry]);
            $employee->update([$column => $entry->id]);
            $this->deleteJson($url)->assertUnprocessable()->assertJsonValidationErrors('deletion');
            $this->assertModelExists($entry);

            $employee->update([$column => null]);
            $this->delete($url)->assertRedirect(route('administration.catalog.index', $catalog));
            $this->assertModelMissing($entry);
        }

        $first = $organization->positions()->create(['name' => 'Writer']);
        $second = $organization->positions()->create(['name' => 'Engineer']);
        $employee->update(['position_id' => $second->id]);
        $bulk = route('administration.catalog.destroy-selected', 'positions');
        $this->deleteJson($bulk, ['ids' => [$first->id, $second->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('deletion');
        $this->assertModelExists($first);
        $this->assertModelExists($second);
        $employee->update(['position_id' => null]);
        $this->delete($bulk, ['ids' => [$first->id, $second->id]])
            ->assertRedirect(route('administration.catalog.index', 'positions'));
        $this->assertModelMissing($first);
        $this->assertModelMissing($second);
    }

    public function test_employee_bulk_deletion_is_atomic_and_organization_scoped(): void
    {
        $organization = $this->organization('studio');
        $administrator = $this->account($organization, EmployeeRole::Administrator);
        $first = $this->account($organization, EmployeeRole::Employee);
        $second = $this->account($organization, EmployeeRole::Employee);
        $protected = $this->account($organization, EmployeeRole::TeamManager);
        $external = $this->account($this->organization('outside'), EmployeeRole::Employee);
        $pool = $organization->leaveTypes()->create(['name' => 'Vacation', 'unit' => 'days', 'balance_mode' => 'own']);
        $balance = $pool->balances()->create([
            'employee_profile_id' => $protected->employeeProfile->id, 'year' => 2026, 'amount_hundredths' => 100,
        ]);
        $endpoint = route('administration.employees.destroy-selected');
        $firstId = $first->employeeProfile->id;

        $this->actingAs($first)->deleteJson($endpoint, ['employee_ids' => [$second->employeeProfile->id]])->assertForbidden();
        $this->actingAs($administrator)->deleteJson($endpoint, ['employee_ids' => [$firstId, $external->employeeProfile->id]])->assertNotFound();
        $this->deleteJson($endpoint, ['employee_ids' => [$firstId, $administrator->employeeProfile->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('deletion');
        $this->deleteJson($endpoint, ['employee_ids' => [$firstId, $protected->employeeProfile->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('deletion');
        $this->assertModelExists($first);
        $this->assertModelExists($balance);

        $this->delete($endpoint, ['employee_ids' => [$firstId, $second->employeeProfile->id]])
            ->assertRedirect(route('administration.employees.index'));
        $this->assertModelMissing($first);
        $this->assertModelMissing($second);
        $this->assertModelExists($external);
        $this->assertModelExists($administrator);
        $this->assertModelExists($protected);
    }

    public function test_employee_in_an_approval_workflow_cannot_be_deleted_from_the_editor(): void
    {
        $organization = $this->organization('studio');
        $administrator = $this->account($organization, EmployeeRole::Administrator);
        $manager = $this->account($organization, EmployeeRole::TeamManager);
        $employee = $this->account($organization, EmployeeRole::Employee);
        $workflow = $organization->leaveTypes()->create(['name' => 'Vacation', 'unit' => 'days', 'balance_mode' => 'unlimited'])
            ->approvalWorkflows()->create(['scope_key' => 'all']);
        $version = $workflow->versions()->create([
            'number' => 1, 'automatic' => false, 'enabled' => true,
            'steps' => [['approver_ids' => [$manager->employeeProfile->id], 'substitute_id' => null]],
        ]);

        $this->actingAs($administrator)->deleteJson(route('administration.employees.destroy', $manager->employeeProfile))
            ->assertUnprocessable()->assertJsonValidationErrors('deletion');
        $this->delete(route('administration.employees.destroy', $employee->employeeProfile))
            ->assertRedirect(route('administration.employees.index'));
        $this->assertModelExists($manager);
        $this->assertModelExists($version);
        $this->assertModelMissing($employee);
    }

    private function organization(string $slug): Organization
    {
        return Organization::query()->create(['name' => $slug, 'slug' => $slug, 'timezone' => 'UTC']);
    }

    private function account(Organization $organization, EmployeeRole $role): User
    {
        $user = User::factory()->create();
        $user->employeeProfile()->create(['organization_id' => $organization->id, 'role' => $role]);

        return $user;
    }
}
