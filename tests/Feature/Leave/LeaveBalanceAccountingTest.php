<?php

namespace Tests\Feature\Leave;

use App\Enums\EmployeeRole;
use App\Enums\LeaveBalanceEntryKind;
use App\Models\EmployeeProfile;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LeaveBalanceAccountingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_restricted_pool_grants_an_allowance_to_eligible_employees_and_shared_types(): void
    {
        $this->travelTo(Date::parse('2026-10-12T12:00:00Z'));
        [$organization, $admin, $employee, $pool] = $this->setupBalance();
        $contract = $organization->contractTypes()->create(['name' => 'Eligible contract']);
        $employee->update(['contract_type_id' => $contract->id]);
        $this->actingAs($admin->user)->patch(route('administration.leave-types.update', $pool), [
            'name' => $pool->name, 'unit' => 'days', 'balance_mode' => 'own', 'annual_amount' => '26',
            'availability' => 'contract_types', 'contract_type_ids' => [$contract->id],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([$employee->id], $pool->balances()->pluck('employee_profile_id')->all());

        $this->post(route('administration.leave-types.store'), [
            'name' => 'Shared leave', 'unit' => 'days', 'balance_mode' => 'shared',
            'balance_source_id' => $pool->id, 'availability' => 'everyone',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2600, $pool->balances()->where('employee_profile_id', $admin->id)->withAvailability()->sole()->availableHundredths());
        $this->assertSame(2, $pool->balances()->count());
    }

    public function test_a_type_can_grant_the_full_allowance_from_a_midyear_hire_date(): void
    {
        $this->travelTo(Date::parse('2026-10-12T12:00:00Z'));
        [$organization, $admin, $employee] = $this->setupBalance();
        $employee->update(['hired_on' => '2026-07-01']);
        $config = [
            'name' => 'Additional leave', 'unit' => 'days', 'balance_mode' => 'own', 'annual_amount' => '26',
        ];

        $this->actingAs($admin->user)->withoutVite()->post(route('administration.leave-types.store'), [
            ...$config, 'prorate_first_year' => false,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $pool = $organization->leaveTypes()->where('name', 'Additional leave')->sole();
        $balance = $pool->balances()->where('employee_profile_id', $employee->id)->withAvailability()->sole();
        $this->assertSame(2600, $balance->availableHundredths());
        $this->get(route('administration.leave-types.index'))
            ->assertInertia(fn (Assert $page) => $page->where('leaveTypes.0.prorate_first_year', false));

        $url = route('administration.leave-types.update', $pool);
        $this->patch($url, $config)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertFalse($pool->defaultPolicy()->sole()->latestVersion->prorate_first_year);
        $this->patch($url, [...$config, 'prorate_first_year' => true])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue($pool->defaultPolicy()->sole()->latestVersion->prorate_first_year);
        $this->assertSame(1, $balance->entries()->count());
    }

    public function test_a_type_grants_a_prorated_default_allowance_with_individual_adjustments(): void
    {
        $this->travelTo(Date::parse('2026-10-12T12:00:00Z'));
        [$organization, $admin, $employee, $pool] = $this->setupBalance();
        $employee->update(['hired_on' => '2026-07-01']);
        $imported = User::factory()->create()->employeeProfile()->create([
            'organization_id' => $organization->id, 'role' => EmployeeRole::Employee,
        ]);
        $pool->balances()->create(['employee_profile_id' => $imported->id, 'year' => 2026, 'amount_hundredths' => 500]);
        $location = $organization->locations()->create(['name' => 'Branch', 'timezone' => 'Europe/Warsaw']);
        $branchEmployee = User::factory()->create()->employeeProfile()->create([
            'organization_id' => $organization->id, 'role' => EmployeeRole::Employee, 'location_id' => $location->id,
        ]);
        $policy = $organization->leavePolicies()->create(['name' => 'Branch allowance', 'leave_type_id' => $pool->id]);
        $policy->versions()->create([
            'effective_from' => '2026-10-12', 'frequency' => 'annual',
            'annual_hundredths' => 3000, 'location_id' => $location->id,
        ]);
        $url = route('administration.leave-types.update', $pool);
        $config = ['name' => $pool->name, 'unit' => 'days', 'balance_mode' => 'own', 'annual_amount' => '26'];

        $this->actingAs($admin->user)->withoutVite()->patch($url, $config)->assertSessionHasNoErrors()->assertRedirect();
        $this->get(route('administration.leave-types.index'))
            ->assertInertia(fn (Assert $page) => $page->where('leaveTypes.0.annual_allowance_hundredths', 2600)
                ->missing('leaveTypes.0.default_policy'));
        $this->get(route('administration.setup-guide'))
            ->assertInertia(fn (Assert $page) => $page->where('progress.leaveType', true)->missing('progress.balances'));
        $balance = fn (EmployeeProfile $profile, int $year = 2026) => $pool->balances()
            ->where('employee_profile_id', $profile->id)->where('year', $year)->withAvailability()->sole();
        $this->assertSame(1300, $balance($employee)->availableHundredths());
        $this->assertSame(2600, $balance($admin)->availableHundredths());
        $this->assertSame(500, $balance($imported)->availableHundredths());
        $this->assertSame(3000, $balance($branchEmployee)->availableHundredths());

        $this->post(route('administration.employees.store'), [
            'name' => 'New manager', 'email' => 'new-manager@example.test',
            'role' => EmployeeRole::TeamManager->value, 'is_active' => true,
            'hired_on' => '2026-10-01', 'team_ids' => [],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $manager = User::query()->where('email', 'new-manager@example.test')->sole()->employeeProfile;
        $this->assertSame(650, $balance($manager)->availableHundredths());

        $this->post(route('administration.balances.adjust', $balance($employee)), [
            'direction' => 'increase', 'amount' => '2', 'reason' => 'Individual correction', 'operation_id' => (string) Str::uuid(),
        ])->assertRedirect();
        $this->artisan('leave:accrue')->expectsOutput('Posted 0 balance entries.')->assertSuccessful();
        $this->assertSame(1500, $balance($employee)->availableHundredths());
        $this->assertSame(2600, $balance($admin)->availableHundredths());

        $this->travelTo(Date::parse('2027-01-02T12:00:00Z'));
        $this->artisan('leave:accrue')->assertSuccessful();
        $this->assertSame(2600, $balance($employee, 2027)->availableHundredths());
        $this->assertSame(1500, $balance($employee)->availableHundredths());
    }

    public function test_accrual_catches_up_and_carryover_posts_both_sides_once(): void
    {
        $this->travelTo(Date::parse('2027-02-01T12:00:00+00:00'));
        [$organization, $admin, $employee, $pool] = $this->setupBalance();
        $employee->update(['hired_on' => '2026-07-01']);
        $this->policy($organization, $pool);
        $source = $pool->balances()->create(['employee_profile_id' => $employee->id, 'year' => 2026, 'amount_hundredths' => 100]);

        $this->actingAs($employee->user)->post(route('leave-requests.store'), [
            'leave_type_id' => $pool->id, 'starts_on' => '2026-12-30', 'ends_on' => '2026-12-30',
        ])->assertRedirect(route('dashboard'));

        $this->artisan('leave:accrue', ['--as-of' => '2027-01-03', '--organization' => $organization->slug])
            ->expectsOutput('Posted 8 balance entries.')->assertSuccessful();
        $this->artisan('leave:accrue', ['--as-of' => '2027-01-03'])
            ->expectsOutput('Posted 0 balance entries.')->assertSuccessful();

        $target = $pool->balances()->where('year', 2027)->withAvailability()->sole();
        $source = $pool->balances()->withAvailability()->findOrFail($source->id);
        $this->assertSame(6, $source->entries()->where('kind', LeaveBalanceEntryKind::Accrual)->count());
        $this->assertSame(500, $target->availableHundredths());
        $this->assertSame(700, $source->availableHundredths());
        $this->assertSame(100, $source->reservedHundredths());
        $this->assertSame(-500, $source->entries()->where('kind', LeaveBalanceEntryKind::CarryoverOut)->sole()->amount_hundredths);
        $this->assertSame($source->id, $target->entries()->sole()->related_balance_id);

        $this->artisan('leave:accrue', ['--as-of' => '2027-02-01'])
            ->expectsOutput('Posted 1 balance entries.')->assertSuccessful();
        $this->artisan('leave:accrue', ['--as-of' => '2027-02-01'])
            ->expectsOutput('Posted 0 balance entries.')->assertSuccessful();
        $this->assertSame(700, $pool->balances()->withAvailability()->findOrFail($target->id)->availableHundredths());

        $this->actingAs($admin->user)->postJson(route('administration.leave-policies.preview.calculate'), [
            'employee_profile_id' => $employee->id, 'leave_type_id' => $pool->id, 'as_of' => '2027-02-01',
        ])->assertOk()->assertJsonPath('result.carryover_hundredths', 500)
            ->assertJsonPath('inputs.previous_available_hundredths', 1200);
    }

    public function test_switching_from_monthly_to_annual_grants_tops_up_only_once(): void
    {
        $this->travelTo(Date::parse('2026-12-17T12:00:00+00:00'));
        [$organization, , $employee, $pool] = $this->setupBalance();
        $employee->update(['hired_on' => '2025-01-01']);
        $policy = $this->policy($organization, $pool);
        $policy->versions()->create([
            'effective_from' => '2026-07-01', 'frequency' => 'annual', 'annual_hundredths' => 2400, 'prorate_first_year' => true,
        ]);
        $policy->versions()->create([
            'effective_from' => '2026-08-01', 'frequency' => 'annual', 'annual_hundredths' => 3600, 'prorate_first_year' => true,
        ]);

        $this->artisan('leave:accrue', ['--as-of' => '2026-08-01'])->expectsOutput('Posted 7 balance entries.')->assertSuccessful();
        $balance = $pool->balances()->withAvailability()->sole();
        $this->assertSame(2400, $balance->availableHundredths());
        $this->assertSame(1200, $balance->entries()->where('event_key', 'annual:2026')->sole()->amount_hundredths);
        $this->artisan('leave:accrue', ['--as-of' => '2026-12-17'])->expectsOutput('Posted 0 balance entries.')->assertSuccessful();
        $this->assertDatabaseCount('leave_balance_entries', 7);
    }

    public function test_a_monthly_policy_does_not_backfill_months_before_its_first_effective_version(): void
    {
        $this->travelTo(Date::parse('2026-12-17T12:00:00+00:00'));
        [$organization, , $employee, $pool] = $this->setupBalance();
        $employee->update(['hired_on' => '2025-01-01']);
        $this->policy($organization, $pool, '2026-11-15');

        $this->artisan('leave:accrue', ['--as-of' => '2026-12-17'])->expectsOutput('Posted 1 balance entries.')->assertSuccessful();
        $entry = $pool->balances()->sole()->entries()->sole();
        $this->assertSame('monthly:2026-11', $entry->event_key);
        $this->assertSame(200, $entry->amount_hundredths);
    }

    public function test_adjustments_and_usage_explain_availability_and_shared_requests_cannot_overspend(): void
    {
        [$organization, $admin, $employee, $pool] = $this->setupBalance();
        $shared = $organization->leaveTypes()->create([
            'name' => 'Shared leave', 'unit' => 'days', 'balance_mode' => 'shared',
            'balance_source_id' => $pool->id, 'approver_profile_id' => $admin->id,
        ]);
        $balance = $pool->balances()->create(['employee_profile_id' => $employee->id, 'year' => 2026, 'amount_hundredths' => 200]);
        $this->actingAs($employee->user)->post(route('leave-requests.store'), [
            'leave_type_id' => $shared->id, 'starts_on' => '2026-12-21', 'ends_on' => '2026-12-21',
        ])->assertRedirect(route('dashboard'));

        $this->postJson(route('leave-requests.store'), [
            'leave_type_id' => $pool->id, 'starts_on' => '2026-12-22', 'ends_on' => '2026-12-23',
        ])->assertUnprocessable()->assertJsonValidationErrors('leave_type_id');

        $url = route('administration.balances.adjust', $balance);
        $this->postJson($url, [])->assertForbidden();
        $data = ['direction' => 'decrease', 'amount' => '0,5', 'reason' => 'Imported correction', 'operation_id' => (string) Str::uuid()];
        $this->actingAs($admin->user)->postJson($url, [...$data, 'amount' => '1.01'])
            ->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->post($url, $data)->assertRedirect(route('administration.balances.show', $balance));
        $this->post($url, $data)->assertRedirect(route('administration.balances.show', $balance));
        $this->postJson($url, [...$data, 'amount' => '0.2'])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->assertDatabaseCount('leave_balance_entries', 1);

        $leave = LeaveRequest::query()->sole();
        $this->patch(route('approvals.decide', $leave), ['decision' => 'approved'])->assertRedirect();
        $this->withoutVite()->get(route('administration.balances.show', $balance))
            ->assertInertia(fn (Assert $page) => $page->component('leave/BalanceHistory', false)
                ->where('balance.available_hundredths', 50)->where('balance.used_hundredths', 100)
                ->where('balance.reserved_hundredths', 0)->where('balance.movements_hundredths', -50)
                ->where('history.data', fn ($events) => collect($events)->pluck('kind')->sort()->values()->all()
                    === ['adjustment', 'opening', 'release', 'reservation', 'usage']));
        $this->get(route('administration.balances.index', ['year' => 2026, 'employee' => $employee->id]))
            ->assertInertia(fn (Assert $page) => $page->where('balances.data.0.available_hundredths', 50));

        $this->get(route('balances.show', $balance))->assertNotFound();
        $this->actingAs($employee->user)->get(route('balances.show', $balance))
            ->assertInertia(fn (Assert $page) => $page->where('isAdmin', false)->where('operationId', null));
        [, $otherAdmin] = $this->setupBalance('other');
        $this->actingAs($otherAdmin->user)->postJson($url, $data)->assertNotFound();
    }

    /** @return array{Organization, EmployeeProfile, EmployeeProfile, LeaveType} */
    private function setupBalance(string $slug = 'studio'): array
    {
        $organization = Organization::query()->create(['name' => $slug, 'slug' => $slug, 'timezone' => 'Europe/Warsaw']);
        $admin = User::factory()->create()->employeeProfile()->create([
            'organization_id' => $organization->id, 'role' => EmployeeRole::Administrator,
        ]);
        $employee = User::factory()->create()->employeeProfile()->create([
            'organization_id' => $organization->id, 'role' => EmployeeRole::Employee,
        ]);
        $pool = $organization->leaveTypes()->create([
            'name' => 'Annual leave', 'unit' => 'days', 'balance_mode' => 'own', 'approver_profile_id' => $admin->id,
        ]);

        return [$organization, $admin, $employee, $pool];
    }

    private function policy(Organization $organization, LeaveType $pool, string $effectiveFrom = '2026-01-01'): LeavePolicy
    {
        $policy = $organization->leavePolicies()->create(['name' => 'Standard policy', 'leave_type_id' => $pool->id]);
        $policy->versions()->create([
            'effective_from' => $effectiveFrom, 'frequency' => 'monthly', 'annual_hundredths' => 2400,
            'prorate_first_year' => true, 'carryover_limit_hundredths' => 500,
        ]);

        return $policy;
    }
}
