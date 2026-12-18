<?php

namespace Tests\Feature;

use App\Enums\EmployeeRole;
use App\Models\EmployeeProfile;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmployeeSavedViewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_views_restore_filters_and_columns_and_are_private_to_each_administrator(): void
    {
        $org = $this->organization('studio');
        $admin = $this->profile($org, 'One Admin', EmployeeRole::Administrator);
        $other = $this->profile($org, 'Other Admin', EmployeeRole::Administrator);
        $employee = $this->profile($org, 'Jamie');
        $position = $org->positions()->create(['name' => 'Engineer']);
        $employee->update(['position_id' => $position->id]);
        $team = $org->teams()->create(['name' => 'Product']);
        $team->members()->attach($employee->id);
        $excluded = $this->profile($org, 'Jamie Inactive');
        $excluded->update(['position_id' => $position->id, 'is_active' => false]);
        $team->members()->attach($excluded->id);

        $data = ['name' => 'Product engineers', 'filters' => ['team' => $team->id, 'position' => $position->id, 'status' => 'active'], 'columns' => ['location', 'teams']];
        $save = route('administration.employee-views.store');
        $this->actingAs($admin->user)->post($save, $data)->assertRedirect();
        $view = $org->employeeSavedViews()->sole();
        $url = route('administration.employees.index', ['view' => $view->id]);
        $this->withoutVite()->get($url)->assertInertia(fn (Assert $page) => $page->has('employees.data', 1)
            ->where('employees.data.0.user.name', 'Jamie')->where('columns', ['location', 'teams'])->where('filters.status', 'active'));
        $this->post($save, [...$data, 'columns' => []])->assertRedirect($url);
        $this->assertSame(1, $org->employeeSavedViews()->count());

        $this->actingAs($other->user)->get($url)->assertNotFound();
        $this->get(route('administration.employees.index'))->assertInertia(fn (Assert $page) => $page->has('views', 0));
        $this->post($save, $data)->assertRedirect();
        $this->assertSame(2, $org->employeeSavedViews()->count());
        $this->actingAs($employee->user)->postJson($save, $data)->assertForbidden();
    }

    public function test_dashboard_reminders_and_totals_are_private_and_handle_year_boundaries(): void
    {
        $this->travelTo(Date::parse('2026-12-29T12:00:00Z'));
        $org = $this->organization('studio');
        $admin = $this->profile($org, 'Admin', EmployeeRole::Administrator);
        $employee = $this->profile($org, 'Jamie');
        $employee->update(['birthday_month_day' => '01-04', 'hired_on' => '2024-01-03']);
        $outsider = $this->profile($this->organization('outside'), 'Outside');
        $outsider->update(['birthday_month_day' => '01-02']);
        $type = $org->leaveTypes()->create(['name' => 'Annual leave', 'unit' => 'days', 'balance_mode' => 'own']);
        $type->balances()->create(['employee_profile_id' => $employee->id, 'year' => 2026, 'amount_hundredths' => 400]);

        $this->actingAs($admin->user)->withoutVite()->get(route('administration.workspace'))
            ->assertInertia(fn (Assert $page) => $page->where('peopleOverview.employees', 2)
                ->where('peopleOverview.balances.days', 400)->has('peopleOverview.reminders', 2)
                ->where('peopleOverview.reminders.0.kind', 'anniversary')
                ->where('peopleOverview.reminders.1.kind', 'birthday')
                ->where('peopleOverview.reminders.1.date', '2027-01-04'));
        $this->actingAs($employee->user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('peopleOverview', null));
        $this->get(route('administration.workspace'))->assertForbidden();
    }

    private function organization(string $name): Organization
    {
        return Organization::query()->create(['name' => $name, 'slug' => $name, 'timezone' => 'Europe/Warsaw']);
    }

    private function profile(Organization $org, string $name, EmployeeRole $role = EmployeeRole::Employee): EmployeeProfile
    {
        return User::factory()->create(['name' => $name])->employeeProfile()->create(['organization_id' => $org->id, 'role' => $role]);
    }
}
