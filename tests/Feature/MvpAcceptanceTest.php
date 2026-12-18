<?php

namespace Tests\Feature;

use App\Enums\EmployeeRole;
use App\Enums\LeaveRequestStatus;
use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MvpAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_employee_and_manager_complete_the_leave_workflow(): void
    {
        $this->travelTo(Date::parse('2026-12-18T10:00:00Z'));
        $org = $this->organization('studio');
        $admin = $this->person($org, 'Administrator', EmployeeRole::Administrator);
        $manager = $this->person($org, 'Manager', EmployeeRole::TeamManager);
        $employee = $this->person($org, 'Employee', EmployeeRole::Employee);
        $outsider = $this->person($this->organization('outside'), 'Outsider', EmployeeRole::Administrator);
        $team = $org->teams()->create(['name' => 'Product']);
        $team->members()->attach($employee->id);
        $team->members()->attach($manager->id, ['is_manager' => true]);

        $this->actingAs($admin->user)->withoutVite();
        $calendar = $org->holidayCalendars()->create(['name' => 'Poland']);
        $import = route('administration.holiday-calendars.import', $calendar);
        $this->post($import, ['year' => 2026])->assertRedirect();
        $this->post($import, ['year' => 2026])->assertRedirect();
        $this->assertSame(14, $calendar->holidays()->count());
        $employee->update(['holiday_calendar_id' => $calendar->id, 'hired_on' => '2025-01-01']);

        $pool = $org->leaveTypes()->create(['name' => 'Annual pool', 'unit' => 'days', 'balance_mode' => 'own', 'approver_profile_id' => $admin->id]);
        $shared = $org->leaveTypes()->create(['name' => 'Shared time off', 'unit' => 'days', 'balance_mode' => 'shared',
            'balance_source_id' => $pool->id, 'approver_profile_id' => $admin->id]);
        $policy = $org->leavePolicies()->create(['name' => 'Annual grant', 'leave_type_id' => $pool->id]);
        $policy->versions()->create(['effective_from' => '2026-01-01', 'frequency' => 'annual', 'annual_hundredths' => 1200, 'prorate_first_year' => true]);
        $this->artisan('leave:accrue', ['--as-of' => '2026-12-18'])->expectsOutput('Posted 1 balance entries.')->assertSuccessful();
        $this->artisan('leave:accrue', ['--as-of' => '2026-12-18'])->expectsOutput('Posted 0 balance entries.')->assertSuccessful();
        $balance = $pool->balances()->sole();

        $this->post(route('administration.approval-workflows.versions.store', $shared), [
            'enabled' => true, 'automatic' => false, 'team_id' => $team->id,
            'steps' => [['approver_ids' => [$manager->id]], ['approver_ids' => [$admin->id]]],
        ])->assertRedirect();
        $category = $org->hrFieldCategories()->create(['name' => 'Private HR']);
        $field = $category->fields()->create([
            'name' => 'Private HR note', 'kind' => 'text',
            'permissions' => ['employee' => 'hidden', 'team_manager' => 'hidden', 'administrator' => 'edit'],
        ]);
        $this->patch(route('hr-profile.fields.update', [$employee, $field]), ['value' => 'Private value'])->assertRedirect();

        $data = ['leave_type_id' => $shared->id, 'starts_on' => '2026-12-24', 'ends_on' => '2026-12-28'];
        $this->actingAs($employee->user)->get(route('hr-profile.show', $employee))
            ->assertInertia(fn (Assert $page) => $page->has('fields', 0));
        $this->postJson(route('leave-requests.preview'), $data)->assertOk()->assertJsonPath('working_days', 1)
            ->assertJsonPath('periods.0.available_hundredths', 1200)->assertJsonPath('approval_steps', 2);
        $this->post(route('leave-requests.store'), $data)->assertRedirect(route('dashboard'));
        $leave = $employee->leaveRequests()->sole();
        $this->assertSame(100, (int) $balance->pendingReservations()->sum('amount_hundredths'));
        $this->assertSame(1, $manager->user->notifications()->get()->where('data.kind', 'approval_requested')->count());

        $details = route('leave-requests.show', $leave);
        $this->actingAs($outsider->user)->get($details)->assertNotFound();
        $this->get(route('hr-profile.show', $employee))->assertNotFound();
        $this->get(route('administration.balances.show', $balance))->assertNotFound();
        $this->actingAs($manager->user)->get(route('approvals.index'))
            ->assertInertia(fn (Assert $page) => $page->has('requests.data', 1)->where('requests.data.0.id', $leave->id));
        $this->get(route('hr-profile.fields.history', [$employee, $field]))->assertForbidden();
        $stepId = $leave->approvalStep->id;
        $decision = route('approvals.decide', $leave);
        $this->patch($decision, ['step_id' => $stepId, 'decision' => 'approved'])->assertRedirect($details);
        $this->patchJson($decision, ['step_id' => $stepId, 'decision' => 'approved'])->assertNotFound();
        $this->assertDatabaseCount('leave_usages', 0);
        $this->assertSame(100, (int) $balance->pendingReservations()->sum('amount_hundredths'));

        $this->actingAs($admin->user)->patch($decision, ['step_id' => $leave->fresh()->approvalStep->id, 'decision' => 'approved'])->assertRedirect($details);
        $this->assertSame(LeaveRequestStatus::Approved, $leave->fresh()->status);
        $this->assertDatabaseCount('leave_usages', 1);
        $this->assertSame(1, $employee->user->notifications()->get()->where('data.kind', 'approved')->count());

        $cancel = route('leave-requests.withdrawal.store', $leave);
        $this->actingAs($employee->user)->post($cancel)->assertRedirect($details);
        $this->postJson($cancel)->assertUnprocessable();
        $this->assertDatabaseCount('leave_refunds', 1);
        $this->assertSame(1200, $pool->balances()->withAvailability()->sole()->availableHundredths());
        $this->assertSame(LeaveRequestStatus::Cancelled, LeaveRequest::query()->findOrFail($leave->id)->status);
    }

    private function organization(string $name): Organization
    {
        return Organization::query()->create(['name' => $name, 'slug' => $name, 'timezone' => 'Europe/Warsaw']);
    }

    private function person(Organization $organization, string $name, EmployeeRole $role): EmployeeProfile
    {
        return User::factory()->create(['name' => $name])->employeeProfile()->create([
            'organization_id' => $organization->id, 'role' => $role,
        ]);
    }
}
