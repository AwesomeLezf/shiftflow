<?php

namespace Tests\Feature\Administration;

use App\Enums\EmployeeRole;
use App\Models\EmployeeProfile;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SetupGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_required_setup_can_be_completed_without_a_location_team_or_request(): void
    {
        $organization = Organization::query()->create(['name' => 'Studio', 'slug' => 'studio', 'timezone' => 'UTC']);
        $admin = $this->profile($organization, EmployeeRole::Administrator);
        $url = route('administration.setup-guide');
        $finish = route('administration.finish-setup-guide');
        $this->actingAs($admin->user)->withoutVite();

        $this->get(route('administration.employees.index'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.showSetupGuide', true));
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->component('administration/SetupGuide', false)
            ->where('canFinish', false)
            ->where('progress.organizationSettings', false)->where('progress.people', false)
            ->where('progress.leaveType', false)->missing('progress.balances'));
        $this->post($finish)->assertForbidden();

        $settingsUrl = route('administration.settings.update');
        $this->patchJson($settingsUrl, ['name' => 'Studio', 'timezone' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('timezone');
        $this->assertNull($organization->refresh()->setup_settings_confirmed_at);
        $this->patch($settingsUrl, ['name' => 'Studio', 'timezone' => 'UTC'])
            ->assertRedirect(route('administration.settings.show'));
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('progress.organizationSettings', true)->where('progress.holidays', false));

        $this->get(route('administration.employees.create'))
            ->assertInertia(fn (Assert $page) => $page->has('locations', 0));
        $organization->holidayCalendars()->create(['name' => 'Office holidays'])->holidays()->create([
            'date' => '2027-01-01', 'name' => 'New Year', 'source' => 'manual',
        ]);
        $organization->contractTypes()->create(['name' => 'Employment']);
        $organization->positions()->create(['name' => 'Specialist']);
        $organization->leaveTypes()->create(['name' => 'Unpaid leave', 'unit' => 'days', 'balance_mode' => 'unlimited']);
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('progress.leaveType', false));
        $pool = $organization->leaveTypes()->create(['name' => 'Annual leave', 'unit' => 'days', 'balance_mode' => 'own']);
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('progress.leaveType', false));

        $this->patch(route('administration.leave-types.update', $pool), [
            'name' => $pool->name, 'unit' => 'days', 'balance_mode' => 'own', 'annual_amount' => '20',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('progress.leaveType', true)->where('progress.people', false));

        $employee = $this->profile($organization, EmployeeRole::Employee);
        $manager = $this->profile($organization, EmployeeRole::TeamManager);
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('progress.people', true)->where('progress.team', false)
            ->where('progress.assignments', false)->where('progress.approvals', false));

        $pool->update(['approver_profile_id' => $manager->id]);
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('canFinish', true)->where('progress.approvals', true));
        $this->post($finish)->assertRedirect(route('administration.employees.index'));
        $this->get($url)->assertRedirect(route('administration.employees.index'));
        $this->get(route('administration.employees.index'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.showSetupGuide', false));

        $this->actingAs($manager->user)->get($url)->assertForbidden();
        $this->actingAs($employee->user)->get($url)->assertForbidden();
        $this->post($finish)->assertForbidden();
    }

    public function test_an_administrator_can_dismiss_the_guide_once_an_employee_is_active(): void
    {
        $organization = Organization::query()->create(['name' => 'Studio', 'slug' => 'studio', 'timezone' => 'UTC']);
        $admin = $this->profile($organization, EmployeeRole::Administrator);
        $employee = $this->profile($organization, EmployeeRole::Employee);
        $finish = route('administration.finish-setup-guide');

        $this->actingAs($admin->user)->withoutVite()->get(route('administration.setup-guide'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('canFinish', true)->where('progress.people', false)->where('progress.approvals', false));
        $this->post($finish)->assertRedirect(route('administration.employees.index'));
        $this->assertNotNull($organization->refresh()->setup_guide_finished_at);

        $employee->update(['is_active' => false]);
        $this->post($finish)->assertRedirect(route('administration.employees.index'));
        $this->get(route('administration.employees.index'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.showSetupGuide', false));
    }

    public function test_guide_reports_profile_setup_before_any_employees_are_added(): void
    {
        $organization = Organization::query()->create(['name' => 'Studio', 'slug' => 'studio', 'timezone' => 'UTC']);
        $admin = $this->profile($organization, EmployeeRole::Administrator);
        $holidayCalendar = $organization->holidayCalendars()->create(['name' => 'Office holidays']);
        $url = route('administration.setup-guide');
        $this->actingAs($admin->user)->withoutVite()->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('progress.positions', false)->where('progress.holidays', false)
            ->where('progress.organizationSettings', false)->where('progress.contractTypes', false));

        $organization->positions()->create(['name' => 'Specialist']);
        $holidayCalendar->holidays()->create(['date' => '2027-01-01', 'name' => 'New Year', 'source' => 'manual']);
        $organization->locations()->create([
            'name' => 'Warsaw', 'timezone' => 'Europe/Warsaw',
        ]);
        $organization->contractTypes()->create(['name' => 'Employment']);
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('progress.positions', true)->where('progress.holidays', true)
            ->where('progress.organizationSettings', false)->where('progress.contractTypes', true)
            ->where('progress.people', false));
    }

    private function profile(Organization $organization, EmployeeRole $role): EmployeeProfile
    {
        return User::factory()->create()->employeeProfile()->create([
            'organization_id' => $organization->id,
            'role' => $role,
        ]);
    }
}
