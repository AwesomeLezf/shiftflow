<?php

namespace Tests\Feature\Administration;

use App\Enums\EmployeeRole;
use App\Enums\LeaveRequestStatus;
use App\Models\EmployeeProfile;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SetupGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_organization_has_an_empty_guide_and_progress_follows_its_configuration(): void
    {
        $organization = Organization::query()->create(['name' => 'Studio', 'slug' => 'studio', 'timezone' => 'UTC']);
        $admin = $this->profile($organization, EmployeeRole::Administrator);
        $url = route('administration.setup-guide');
        $this->actingAs($admin->user)->withoutVite();

        $this->get(route('administration.employees.index'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.showSetupGuide', true));
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->component('administration/SetupGuide', false)
            ->where('progress.team', false)->where('progress.people', false)
            ->where('progress.assignments', false)->where('progress.leaveType', false)
            ->where('progress.trial', false)->where('balanceRequired', false));

        $team = $organization->teams()->create(['name' => 'Product']);
        $employee = $this->profile($organization, EmployeeRole::Employee);
        $manager = $this->profile($organization, EmployeeRole::TeamManager);
        $team->members()->attach([$employee->id, $manager->id]);
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('progress.team', true)->where('progress.people', true)->where('progress.assignments', false));

        $team->members()->updateExistingPivot($manager->id, ['is_manager' => true]);
        $type = $organization->leaveTypes()->create([
            'name' => 'Annual leave', 'unit' => 'days', 'balance_mode' => 'own', 'approver_profile_id' => $manager->id,
        ]);
        $type->balances()->create([
            'employee_profile_id' => $employee->id, 'year' => Date::now('UTC')->year, 'amount_hundredths' => 2000,
        ]);
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('progress.assignments', true)->where('progress.leaveType', true)
            ->where('progress.approvals', true)->where('progress.balances', true)
            ->where('progress.trial', false)->where('balanceRequired', true));

        $day = Date::now('UTC')->addWeek()->toDateString();
        $trial = $employee->leaveRequests()->create([
            'leave_type_id' => $type->id, 'starts_on' => $day, 'ends_on' => $day,
            'timezone' => 'UTC', 'unit' => 'days', 'working_days' => 1,
            'amount_hundredths' => 100, 'status' => LeaveRequestStatus::Pending,
        ]);
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('progress.trial', false));

        $trial->update(['status' => LeaveRequestStatus::Approved]);
        $this->get($url)->assertRedirect(route('administration.employees.index'));
        $this->get(route('administration.employees.index'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.showSetupGuide', false));

        $this->actingAs($manager->user)->get($url)->assertForbidden();
        $this->actingAs($employee->user)->get($url)->assertForbidden();
    }

    private function profile(Organization $organization, EmployeeRole $role): EmployeeProfile
    {
        return User::factory()->create()->employeeProfile()->create([
            'organization_id' => $organization->id,
            'role' => $role,
        ]);
    }
}
