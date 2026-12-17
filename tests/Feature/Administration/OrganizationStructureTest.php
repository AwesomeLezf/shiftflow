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

        $this->patch(route('administration.teams.update', $design), [
            'name' => 'Design', 'member_ids' => [], 'manager_ids' => [$profile->id],
        ])->assertSessionHasNoErrors();
        $people->members()->attach($profile);
        $this->assertSame(2, $profile->teams()->count());

        $this->get(route('administration.teams.index'))
            ->assertInertia(fn (Assert $page) => $page->where('teams.0.members_count', 1)->where('teams.0.managers_count', 1));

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
