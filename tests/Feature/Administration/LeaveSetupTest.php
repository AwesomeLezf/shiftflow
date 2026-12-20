<?php

namespace Tests\Feature\Administration;

use App\Enums\EmployeeRole;
use App\Models\EmployeeProfile;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LeaveSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_configure_leave_types_opening_balance_and_one_approver(): void
    {
        $organization = $this->organization('studio');
        $admin = $this->employee($organization, EmployeeRole::Administrator);
        $manager = $this->employee($organization, EmployeeRole::TeamManager);
        $employee = $this->employee($organization, EmployeeRole::Employee);
        $this->actingAs($admin->user)->withoutVite();

        $this->post(route('administration.leave-types.store'), $this->type('Annual leave'))
            ->assertRedirect(route('administration.leave-types.index'));
        $pool = $organization->leaveTypes()->sole();

        $this->post(route('administration.leave-types.store'), [
            ...$this->type('Personal leave', 'days', 'shared'), 'balance_source_id' => $pool->id,
        ])->assertSessionHasNoErrors();
        $this->post(route('administration.leave-types.store'), $this->type('Remote work', 'hours', 'unlimited'))
            ->assertSessionHasNoErrors();
        $this->assertTrue($organization->leaveTypes()->where('name', 'Personal leave')->sole()->balancePool()->is($pool));
        $this->assertNull($organization->leaveTypes()->where('name', 'Remote work')->sole()->balancePool());

        $this->get(route('administration.leave-types.index'))
            ->assertInertia(fn (Assert $page) => $page->component('administration/LeaveTypes', false)
                ->has('leaveTypes', 3)->where('leaveTypes.1.balance_source.name', 'Annual leave'));

        $this->patch(route('administration.approval-workflows.update', $pool), ['approver_profile_id' => $manager->id])
            ->assertRedirect(route('administration.approval-workflows.index'));
        $this->get(route('administration.approval-workflows.index'))
            ->assertInertia(fn (Assert $page) => $page->component('administration/ApprovalWorkflows', false)
                ->has('employees', 3)->where('leaveTypes.0.approver_profile_id', $manager->id));

        $key = ['employee_profile_id' => $employee->id, 'leave_type_id' => $pool->id, 'year' => 2026];
        $this->post(route('administration.opening-balances.store'), [
            ...$key, 'amount' => '20,25', 'reason' => 'Initial allowance',
        ])->assertRedirect(route('administration.opening-balances.index', ['year' => 2026]));
        $record = $pool->balances()->sole();
        $this->assertSame(2025, $record->amount_hundredths);

        $correction = [...$key, 'amount' => '19.5', 'reason' => 'Corrected allowance'];
        $this->post(route('administration.opening-balances.store'), $correction)->assertSessionHasNoErrors();
        $this->post(route('administration.opening-balances.store'), $correction)->assertSessionHasNoErrors();
        $this->assertSame(1, $pool->balances()->count());
        $this->assertSame(2, $record->openingChanges()->count());
        $this->assertSame($admin->user_id, $record->openingChanges()->oldest('id')->firstOrFail()->actor_user_id);

        $this->get(route('administration.opening-balances.show', $record))
            ->assertInertia(fn (Assert $page) => $page->component('administration/OpeningBalanceHistory', false)
                ->where('balance.amount_hundredths', 1950)
                ->where('history.data.0.previous_hundredths', 2025)
                ->where('history.data.0.reason', 'Corrected allowance')
                ->where('history.data.1.previous_hundredths', null));
        $this->get(route('administration.opening-balances.index', ['year' => 2027]))
            ->assertInertia(fn (Assert $page) => $page->has('balances.data', 0));
    }

    public function test_mismatched_pool_invalid_amount_and_changes_to_a_used_pool_are_rejected(): void
    {
        $organization = $this->organization('studio');
        $admin = $this->employee($organization, EmployeeRole::Administrator);
        $this->actingAs($admin->user);

        $pool = $organization->leaveTypes()->create($this->type('Annual leave'));
        $this->postJson(route('administration.leave-types.store'), [
            ...$this->type('Hourly leave', 'hours', 'shared'), 'balance_source_id' => $pool->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('balance_source_id');
        $this->patchJson(route('administration.leave-types.update', $pool), [
            ...$this->type('Annual leave', 'days', 'shared'), 'balance_source_id' => $pool->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('balance_source_id');

        $shared = $organization->leaveTypes()->create([
            ...$this->type('Personal leave', 'days', 'shared'), 'balance_source_id' => $pool->id,
        ]);
        $this->postJson(route('administration.leave-types.store'), [
            ...$this->type('Other leave', 'days', 'shared'), 'balance_source_id' => $shared->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('balance_source_id');

        $balance = ['employee_profile_id' => $admin->id, 'year' => 2026, 'reason' => 'Test balance'];
        $this->postJson(route('administration.opening-balances.store'), [
            ...$balance, 'leave_type_id' => $shared->id, 'amount' => '10',
        ])->assertUnprocessable()->assertJsonValidationErrors('leave_type_id');
        $this->postJson(route('administration.opening-balances.store'), [
            ...$balance, 'leave_type_id' => $pool->id, 'amount' => '0.001',
        ])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->post(route('administration.opening-balances.store'), [
            ...$balance, 'leave_type_id' => $pool->id, 'amount' => '0',
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, $pool->balances()->sole()->amount_hundredths);

        $this->patchJson(route('administration.leave-types.update', $pool), $this->type('Annual leave', 'hours', 'unlimited'))
            ->assertUnprocessable()->assertJsonValidationErrors(['unit', 'balance_mode']);
    }

    public function test_only_organization_administrators_can_manage_configuration_and_approver_must_be_active(): void
    {
        $organization = $this->organization('studio');
        $admin = $this->employee($organization, EmployeeRole::Administrator);
        $employee = $this->employee($organization, EmployeeRole::Employee);
        $inactive = $this->employee($organization, EmployeeRole::Employee);
        $inactive->update(['is_active' => false]);
        $external = $this->organization('outside');
        $externalEmployee = $this->employee($external, EmployeeRole::Employee);
        $externalPool = $external->leaveTypes()->create($this->type('External pool'));
        $externalBalance = $externalPool->balances()->create([
            'employee_profile_id' => $externalEmployee->id, 'year' => 2026, 'amount_hundredths' => 700,
        ]);
        $pool = $organization->leaveTypes()->create($this->type('Annual leave'));

        $this->actingAs($employee->user)->get(route('administration.leave-types.index'))->assertForbidden();
        $this->patchJson(route('administration.approval-workflows.update', $pool), ['approver_profile_id' => $employee->id])->assertForbidden();

        $this->actingAs($admin->user)->get(route('administration.opening-balances.show', $externalBalance))->assertNotFound();
        $this->patchJson(route('administration.approval-workflows.update', $externalPool), ['approver_profile_id' => $admin->id])->assertNotFound();
        $this->postJson(route('administration.opening-balances.store'), [
            'employee_profile_id' => $externalEmployee->id, 'leave_type_id' => $externalPool->id,
            'year' => 2026, 'amount' => '2', 'reason' => 'Test balance',
        ])->assertUnprocessable()->assertJsonValidationErrors(['employee_profile_id', 'leave_type_id']);
        foreach ([$externalEmployee, $inactive] as $invalidApprover) {
            $this->patchJson(route('administration.approval-workflows.update', $pool), ['approver_profile_id' => $invalidApprover->id])
                ->assertUnprocessable()->assertJsonValidationErrors('approver_profile_id');
        }
        $this->patch(route('administration.approval-workflows.update', $pool), ['approver_profile_id' => $employee->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($employee->id, $pool->fresh()->approver_profile_id);
        $this->patch(route('administration.approval-workflows.update', $pool), ['approver_profile_id' => null])
            ->assertSessionHasNoErrors();
        $this->assertNull($pool->fresh()->approver_profile_id);
    }

    public function test_working_calendar_has_a_default_and_can_be_updated(): void
    {
        $organization = $this->organization('studio');
        $admin = $this->employee($organization, EmployeeRole::Administrator);
        $this->actingAs($admin->user)->withoutVite();

        $this->get(route('administration.working-calendar.show'))
            ->assertInertia(fn (Assert $page) => $page->where('calendar.working_days', [1, 2, 3, 4, 5])
                ->where('calendar.minutes_per_workday', 480));
        $this->patchJson(route('administration.working-calendar.update'), ['working_days' => [8], 'minutes_per_workday' => 1441])
            ->assertUnprocessable()->assertJsonValidationErrors(['working_days.0', 'minutes_per_workday']);
        $this->patch(route('administration.working-calendar.update'), ['working_days' => [6, 2, 4], 'minutes_per_workday' => 450])
            ->assertRedirect(route('administration.working-calendar.show'));
        $this->assertSame([2, 4, 6], $organization->fresh()->working_days);
        $this->assertSame(450, $organization->fresh()->minutes_per_workday);
    }

    public function test_only_unused_leave_types_can_be_deleted(): void
    {
        $organization = $this->organization('studio');
        $admin = $this->employee($organization, EmployeeRole::Administrator);
        $pool = $organization->leaveTypes()->create($this->type('Annual leave'));
        $shared = $organization->leaveTypes()->create([
            ...$this->type('Personal leave', 'days', 'shared'), 'balance_source_id' => $pool->id,
        ]);
        $external = $this->organization('outside')->leaveTypes()->create($this->type('External pool'));
        $this->actingAs($admin->user);

        $this->deleteJson(route('administration.leave-types.destroy', $external))->assertNotFound();
        $this->deleteJson(route('administration.leave-types.destroy', $pool))
            ->assertUnprocessable()->assertJsonValidationErrors('deletion');
        $this->delete(route('administration.leave-types.destroy', $shared))->assertRedirect(route('administration.leave-types.index'));
        $this->assertModelMissing($shared);

        $balance = $pool->balances()->create([
            'employee_profile_id' => $admin->id, 'year' => 2026, 'amount_hundredths' => 100,
        ]);
        $this->deleteJson(route('administration.leave-types.destroy', $pool))
            ->assertUnprocessable()->assertJsonValidationErrors('deletion');
        $this->assertModelExists($balance);
        $this->assertModelExists($pool);
    }

    public function test_batch_can_delete_a_balance_pool_with_its_unused_shared_types(): void
    {
        $organization = $this->organization('studio');
        $admin = $this->employee($organization, EmployeeRole::Administrator);
        $pool = $organization->leaveTypes()->create($this->type('Annual leave'));
        $shared = $organization->leaveTypes()->create([
            ...$this->type('Personal leave', 'days', 'shared'), 'balance_source_id' => $pool->id,
        ]);
        $this->actingAs($admin->user)->delete(route('administration.leave-types.destroy-selected'), [
            'ids' => [$pool->id, $shared->id],
        ])->assertRedirect(route('administration.leave-types.index'));

        $this->assertModelMissing($shared);
        $this->assertModelMissing($pool);
    }

    private function organization(string $slug): Organization
    {
        return Organization::query()->create(['name' => $slug, 'slug' => $slug, 'timezone' => 'Europe/Warsaw']);
    }

    private function employee(Organization $organization, EmployeeRole $role): EmployeeProfile
    {
        $user = User::factory()->create();

        return $user->employeeProfile()->create(['organization_id' => $organization->id, 'role' => $role]);
    }

    /** @return array{name: string, unit: string, balance_mode: string} */
    private function type(string $name, string $unit = 'days', string $mode = 'own'): array
    {
        return ['name' => $name, 'unit' => $unit, 'balance_mode' => $mode];
    }
}
