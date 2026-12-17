<?php

namespace Tests\Feature\Administration;

use App\Enums\EmployeeRole;
use App\Models\EmployeeProfile;
use App\Models\LeavePolicyCalculation;
use App\Models\LeaveType;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LeavePolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_monthly_preview_matches_recorded_calculation_without_posting_to_the_balance(): void
    {
        [$organization, $admin, $employee, $pool] = $this->setupPolicy();
        $employee->update(['hired_on' => '2026-07-01']);
        $previous = $pool->balances()->create([
            'employee_profile_id' => $employee->id, 'year' => 2025, 'amount_hundredths' => 900,
        ]);

        $this->actingAs($admin->user)->withoutVite();
        $this->post(route('administration.leave-policies.store'), [
            ...$this->version(), 'name' => 'Standard leave', 'leave_type_id' => $pool->id,
        ])->assertRedirect();
        $policy = $organization->leavePolicies()->sole();
        $this->get(route('administration.leave-policies.show', $policy))
            ->assertInertia(fn (Assert $page) => $page->component('administration/LeavePolicyForm', false)->has('versions.data', 1));

        $input = ['employee_profile_id' => $employee->id, 'leave_type_id' => $pool->id, 'as_of' => '2026-12-31'];
        $preview = $this->postJson(route('administration.leave-policies.preview.calculate'), $input)
            ->assertOk()->assertJsonPath('result.entitlement_hundredths', 1200)
            ->assertJsonPath('result.accrued_hundredths', 1200)
            ->assertJsonPath('result.carryover_hundredths', 500)
            ->assertJsonPath('result.total_hundredths', 1700)
            ->assertJsonPath('result.grants.0.date', '2026-07-31')
            ->assertJsonPath('result.grants.0.amount_hundredths', 200)
            ->assertJsonCount(6, 'result.grants');
        $this->assertDatabaseCount('leave_policy_calculations', 0);

        $data = [...$input, 'fingerprint' => $preview->json('fingerprint')];
        $this->post(route('administration.leave-policies.preview.record'), $data)->assertRedirect();
        $record = LeavePolicyCalculation::query()->sole();
        $this->assertSame($preview->json('inputs'), $record->inputs);
        $this->assertSame($preview->json('result'), $record->result);
        $this->assertSame($admin->user_id, $record->recorded_by_user_id);
        $this->post(route('administration.leave-policies.preview.record'), $data)
            ->assertRedirect(route('administration.leave-policies.preview.show', ['calculation' => $record->id]));
        $this->assertDatabaseCount('leave_policy_calculations', 1);
        $this->assertDatabaseCount('leave_balances', 1);
        $this->assertSame(900, $previous->fresh()->amount_hundredths);

        $employee->update(['work_percentage' => 80]);
        $this->postJson(route('administration.leave-policies.preview.record'), $data)
            ->assertUnprocessable()->assertJsonValidationErrors('fingerprint');
        $this->get(route('administration.leave-policies.preview.show', ['calculation' => $record->id]))
            ->assertInertia(fn (Assert $page) => $page->component('administration/LeavePolicyPreview', false)
                ->where('recorded.inputs.work_percentage', 100)
                ->where('recorded.result.total_hundredths', 1700));
    }

    public function test_current_versions_match_all_conditions_and_resolve_priority_ties(): void
    {
        [$organization, $admin, $employee, $pool] = $this->setupPolicy();
        $contract = $organization->contractTypes()->create(['name' => 'Employment']);
        $location = $organization->locations()->create(['name' => 'Warsaw', 'timezone' => 'Europe/Warsaw']);
        $team = $organization->teams()->create(['name' => 'Design']);
        $employee->update([
            'location_id' => $location->id, 'contract_type_id' => $contract->id,
            'hired_on' => '2025-03-31', 'work_percentage' => 75,
        ]);
        $employee->teams()->attach($team);

        $this->actingAs($admin->user);
        $criteria = [
            'contract_type_id' => $contract->id, 'team_id' => $team->id, 'location_id' => $location->id,
            'work_percentage' => 75, 'minimum_tenure_months' => 12, 'priority' => 10,
        ];
        foreach ([
            ['name' => 'Fallback', 'priority' => 0, 'annual_amount' => '12'],
            [...$criteria, 'name' => 'Specific', 'annual_amount' => '24'],
            [...$criteria, 'name' => 'Same priority', 'annual_amount' => '36'],
        ] as $values) {
            $this->post(route('administration.leave-policies.store'), [
                ...$this->version(), 'leave_type_id' => $pool->id, ...$values,
            ])->assertRedirect();
        }

        $policy = $organization->leavePolicies()->where('name', 'Specific')->sole();
        $update = [
            ...$this->version(), ...$criteria, 'effective_from' => '2026-07-01',
            'work_percentage' => 80,
        ];
        $this->post(route('administration.leave-policies.versions.store', $policy), $update)
            ->assertRedirect(route('administration.leave-policies.show', $policy));
        $this->postJson(route('administration.leave-policies.versions.store', $policy), $update)
            ->assertUnprocessable()->assertJsonValidationErrors('effective_from');

        $input = ['employee_profile_id' => $employee->id, 'leave_type_id' => $pool->id];
        $url = route('administration.leave-policies.preview.calculate');
        $this->postJson($url, [...$input, 'as_of' => '2026-03-30'])->assertOk()
            ->assertJsonPath('result.policy_name', 'Fallback');
        $this->postJson($url, [...$input, 'as_of' => '2026-03-31'])->assertOk()
            ->assertJsonPath('result.policy_name', 'Specific')->assertJsonPath('result.entitlement_hundredths', 1800);
        $this->postJson($url, [...$input, 'as_of' => '2026-07-01'])->assertOk()
            ->assertJsonPath('result.policy_name', 'Same priority');

        $employee->teams()->detach();
        $this->postJson($url, [...$input, 'as_of' => '2026-07-01'])->assertOk()
            ->assertJsonPath('result.policy_name', 'Fallback');
    }

    public function test_partial_first_month_and_part_time_are_prorated_with_exact_cumulative_rounding(): void
    {
        [$organization, $admin, $employee, $pool] = $this->setupPolicy();
        $employee->update(['hired_on' => '2026-07-16', 'work_percentage' => 50]);
        $this->actingAs($admin->user)->post(route('administration.leave-policies.store'), [
            ...$this->version(), 'name' => 'Annual grant', 'leave_type_id' => $pool->id,
            'frequency' => 'annual',
        ])->assertRedirect();

        $policy = $organization->leavePolicies()->sole();
        $input = ['employee_profile_id' => $employee->id, 'leave_type_id' => $pool->id, 'as_of' => '2026-07-16'];
        $url = route('administration.leave-policies.preview.calculate');
        $this->postJson($url, $input)->assertOk()
            ->assertJsonPath('result.entitlement_hundredths', 552)
            ->assertJsonPath('result.accrued_hundredths', 552)
            ->assertJsonPath('result.grants.0.date', '2026-07-16');

        $this->post(route('administration.leave-policies.versions.store', $policy), [
            ...$this->version(), 'effective_from' => '2026-07-17',
        ])->assertRedirect();
        $this->postJson($url, [...$input, 'as_of' => '2026-07-17'])->assertOk()
            ->assertJsonPath('result.accrued_hundredths', 0)
            ->assertJsonPath('result.entitlement_hundredths', 552)
            ->assertJsonPath('result.grants.0.amount_hundredths', 52)
            ->assertJsonPath('result.grants.0.due', false);
        $this->postJson($url, [...$input, 'as_of' => '2026-07-31'])->assertOk()
            ->assertJsonPath('result.accrued_hundredths', 52)
            ->assertJsonPath('result.grants.0.due', true);
    }

    public function test_policy_setup_and_previews_reject_cross_organization_inputs_and_invalid_profiles(): void
    {
        [$organization, $admin, $employee, $pool] = $this->setupPolicy();
        [$external, $otherAdmin, $outsideEmployee, $outsidePool] = $this->setupPolicy('outside');
        $outsideTeam = $external->teams()->create(['name' => 'External']);
        $this->actingAs($employee->user)->get(route('administration.leave-policies.index'))->assertForbidden();
        $this->actingAs($admin->user)->postJson(route('administration.leave-policies.store'), [
            ...$this->version(), 'name' => 'Invalid', 'leave_type_id' => $outsidePool->id, 'team_id' => $outsideTeam->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['leave_type_id', 'team_id']);
        $this->post(route('administration.leave-policies.store'), [
            ...$this->version(), 'name' => 'Valid', 'leave_type_id' => $pool->id,
        ])->assertRedirect();
        $input = ['employee_profile_id' => $employee->id, 'leave_type_id' => $pool->id, 'as_of' => '2026-12-31'];
        $this->postJson(route('administration.leave-policies.preview.calculate'), [
            ...$input, 'employee_profile_id' => $outsideEmployee->id, 'leave_type_id' => $outsidePool->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['employee_profile_id', 'leave_type_id']);
        $this->postJson(route('administration.leave-policies.preview.calculate'), $input)
            ->assertUnprocessable()->assertJsonValidationErrors('employee_profile_id');

        $employee->update(['hired_on' => '2026-07-01']);
        $preview = $this->postJson(route('administration.leave-policies.preview.calculate'), $input)->assertOk();
        $this->post(route('administration.leave-policies.preview.record'), [...$input, 'fingerprint' => $preview->json('fingerprint')])
            ->assertRedirect();
        $record = LeavePolicyCalculation::query()->sole();
        $policy = $organization->leavePolicies()->sole();
        $this->actingAs($otherAdmin->user)->get(route('administration.leave-policies.show', $policy))->assertNotFound();
        $this->get(route('administration.leave-policies.preview.show', ['calculation' => $record->id]))->assertNotFound();
    }

    /** @return array{Organization, EmployeeProfile, EmployeeProfile, LeaveType} */
    private function setupPolicy(string $slug = 'studio'): array
    {
        $organization = Organization::query()->create(['name' => $slug, 'slug' => $slug, 'timezone' => 'Europe/Warsaw']);
        $admin = User::factory()->create()->employeeProfile()->create([
            'organization_id' => $organization->id, 'role' => EmployeeRole::Administrator,
        ]);
        $employee = User::factory()->create()->employeeProfile()->create([
            'organization_id' => $organization->id, 'role' => EmployeeRole::Employee,
        ]);
        $pool = $organization->leaveTypes()->create(['name' => 'Annual leave', 'unit' => 'days', 'balance_mode' => 'own']);

        return [$organization, $admin, $employee, $pool];
    }

    private function version(): array
    {
        return [
            'effective_from' => '2026-01-01', 'priority' => 0, 'minimum_tenure_months' => 0,
            'annual_amount' => '24', 'frequency' => 'monthly', 'prorate_first_year' => true,
            'prorate_work_percentage' => true, 'carryover_limit' => '5',
        ];
    }
}
