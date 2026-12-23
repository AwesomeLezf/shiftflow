<?php

namespace Tests\Feature\Leave;

use App\Enums\EmployeeRole;
use App\Enums\LeaveRequestStatus;
use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LeaveRequestSubmissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_contract_eligibility_limits_the_request_form_preview_and_submission(): void
    {
        $this->travelTo(Date::parse('2026-12-17T12:00:00Z'));
        $organization = $this->organization();
        $admin = $this->employee($organization, EmployeeRole::Administrator);
        $eligible = $this->employee($organization);
        $other = $this->employee($organization);
        $contract = $organization->contractTypes()->create(['name' => 'Eligible contract']);
        $otherContract = $organization->contractTypes()->create(['name' => 'Other contract']);
        $foreign = $this->organization('outside')->contractTypes()->create(['name' => 'Foreign contract']);
        $eligible->update(['contract_type_id' => $contract->id]);
        $other->update(['contract_type_id' => $otherContract->id]);
        $public = $this->leaveType($organization, $admin, 'All staff', mode: 'unlimited');

        $store = route('administration.leave-types.store');
        $settings = ['name' => 'Restricted leave', 'unit' => 'days', 'balance_mode' => 'unlimited', 'availability' => 'contract_types'];
        $this->actingAs($admin->user)->withoutVite()->postJson($store, $settings)
            ->assertUnprocessable()->assertJsonValidationErrors('contract_type_ids');
        $this->postJson($store, [...$settings, 'contract_type_ids' => [$foreign->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('contract_type_ids.0');
        $this->post($store, [...$settings, 'contract_type_ids' => [$contract->id]])->assertSessionHasNoErrors()->assertRedirect();
        $restricted = $organization->leaveTypes()->where('name', 'Restricted leave')->sole();
        $restricted->update(['approver_profile_id' => $admin->id]);

        $this->get(route('administration.leave-types.index'))->assertInertia(fn (Assert $page) => $page
            ->where('leaveTypes.1.eligible_contract_types.0.id', $contract->id));
        $delete = route('administration.catalog.destroy', ['catalog' => 'contract-types', 'entry' => $contract->id]);
        $this->deleteJson($delete)->assertUnprocessable()->assertJsonValidationErrors('deletion');

        $data = $this->dates($restricted, '2026-12-21', '2026-12-21');
        foreach ([$admin, $other] as $profile) {
            $this->actingAs($profile->user)->get(route('leave-requests.create'))
                ->assertInertia(fn (Assert $page) => $page->has('leaveTypes', 1)->where('leaveTypes.0.id', $public->id));
            $this->postJson(route('leave-requests.preview'), $data)->assertUnprocessable()->assertJsonValidationErrors('leave_type_id');
            $this->postJson(route('leave-requests.store'), $data)->assertUnprocessable()->assertJsonValidationErrors('leave_type_id');
        }

        $this->actingAs($eligible->user)->get(route('leave-requests.create'))
            ->assertInertia(fn (Assert $page) => $page->has('leaveTypes', 2)->where('leaveTypes.1.id', $restricted->id));
        $this->postJson(route('leave-requests.preview'), $data)->assertOk();
        $this->post(route('leave-requests.store'), $data)->assertRedirect(route('dashboard'));
        $this->assertDatabaseCount('leave_requests', 1);

        $this->actingAs($admin->user)->patch(route('administration.leave-types.update', $restricted), [
            ...$settings, 'availability' => 'everyone',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertFalse($restricted->eligibleContractTypes()->exists());
        $this->actingAs($other->user)->postJson(route('leave-requests.preview'), $data)->assertOk();
    }

    public function test_preview_and_submission_share_the_workday_calculation_and_reserve_each_year(): void
    {
        $this->travelTo(Date::parse('2026-12-17T12:00:00+00:00'));
        $organization = $this->organization();
        $employee = $this->employee($organization);
        $approver = $this->employee($organization, EmployeeRole::TeamManager);
        $employee->update(['location_id' => $organization->locations()->create(['name' => 'Berlin', 'timezone' => 'Europe/Berlin'])->id]);
        $pool = $this->leaveType($organization, $approver, 'Annual leave');
        $shared = $this->leaveType($organization, $approver, 'Shared leave', 'days', 'shared', $pool->id);

        $balance2026 = $pool->balances()->create(['employee_profile_id' => $employee->id, 'year' => 2026, 'amount_hundredths' => 250]);
        $balance2027 = $pool->balances()->create(['employee_profile_id' => $employee->id, 'year' => 2027, 'amount_hundredths' => 400]);
        $data = $this->dates($shared, '2026-12-31', '2027-01-04');
        $this->actingAs($employee->user)->withoutVite();

        $this->get(route('leave-requests.create'))
            ->assertInertia(fn (Assert $page) => $page->component('leave/NewRequest', false)->has('leaveTypes', 2));

        $preview = $this->postJson(route('leave-requests.preview'), $data)->assertOk()
            ->assertJsonPath('unit', 'days')->assertJsonPath('working_days', 3)
            ->assertJsonPath('pool_name', 'Annual leave')->assertJsonPath('approver_name', $approver->user->name)
            ->assertJsonPath('periods.0.remaining_hundredths', 150)
            ->assertJsonPath('periods.1.remaining_hundredths', 200);
        $this->assertDatabaseCount('leave_requests', 0);
        $this->assertDatabaseCount('leave_reservations', 0);

        $this->post(route('leave-requests.store'), [
            ...$data, 'employee_profile_id' => $approver->id, 'amount_hundredths' => 1,
        ])->assertRedirect(route('dashboard'));

        $leave = $employee->leaveRequests()->sole();
        $this->assertSame($preview->json('amount_hundredths'), $leave->amount_hundredths);
        $this->assertSame(LeaveRequestStatus::Pending, $leave->status);
        $this->assertSame('Europe/Berlin', $leave->timezone);
        $this->assertSame($shared->id, $leave->leave_type_id);
        $this->assertSame($approver->id, $leave->approvalStep->approver_profile_id);
        $this->assertSame(LeaveRequestStatus::Pending, $leave->approvalStep->status);
        $this->assertSame(100, (int) $balance2026->pendingReservations()->sum('amount_hundredths'));
        $this->assertSame(200, (int) $balance2027->pendingReservations()->sum('amount_hundredths'));
        $this->assertSame(250, $balance2026->fresh()->amount_hundredths);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('leaveOverview.pending_count', 1)->where('leaveOverview.balances.0.available_hundredths', 150)
            ->where('leaveOverview.balances.0.reserved_hundredths', 100));
    }

    public function test_all_roles_can_submit_hourly_requests_without_a_balance_when_eligible(): void
    {
        $organization = $this->organization();
        $organization->update(['working_days' => [1, 6], 'minutes_per_workday' => 450]);
        $approver = $this->employee($organization);
        $type = $this->leaveType($organization, $approver, 'Hourly leave', 'hours', 'unlimited');

        foreach (EmployeeRole::cases() as $role) {
            $employee = $this->employee($organization, $role);
            $this->actingAs($employee->user);
            $data = $this->dates($type, '2026-12-19', '2026-12-21');
            $this->postJson(route('leave-requests.preview'), $data)->assertOk()
                ->assertJsonPath('amount_hundredths', 1500)->assertJsonPath('periods.0.available_hundredths', null);

            $partial = [...$data, 'minutes_per_day' => 80];
            $preview = $this->postJson(route('leave-requests.preview'), $partial)->assertOk()
                ->assertJsonPath('amount_hundredths', 267)->assertJsonPath('working_days', 2);
            $this->post(route('leave-requests.store'), $partial)->assertRedirect(route('dashboard'));
            $leave = $employee->leaveRequests()->sole();
            $this->assertSame($preview->json('amount_hundredths'), $leave->amount_hundredths);
            $this->assertSame(80, $leave->minutes_per_day);
            $this->assertSame($organization->timezone, $leave->timezone);
            $this->assertSame(0, $leave->reservations()->count());
        }
    }

    public function test_submission_rechecks_overlaps_and_balance_and_retries_do_not_duplicate_requests(): void
    {
        $organization = $this->organization();
        $employee = $this->employee($organization);
        $admin = $this->employee($organization, EmployeeRole::Administrator);
        $pool = $this->leaveType($organization, $admin, 'Annual leave');
        $shared = $this->leaveType($organization, $admin, 'Personal leave', 'days', 'shared', $pool->id);
        $pool->balances()->create(['employee_profile_id' => $employee->id, 'year' => 2026, 'amount_hundredths' => 100]);
        $this->actingAs($employee->user);

        $stale = $this->dates($shared, '2026-12-22', '2026-12-22');
        $first = $this->dates($pool, '2026-12-21', '2026-12-21');
        $this->postJson(route('leave-requests.preview'), $stale)->assertOk();
        $this->post(route('leave-requests.store'), $first)->assertRedirect(route('dashboard'));
        $this->postJson(route('leave-requests.store'), $first)->assertUnprocessable()->assertJsonValidationErrors('starts_on');
        $this->postJson(route('leave-requests.store'), $stale)->assertUnprocessable()->assertJsonValidationErrors('leave_type_id');
        $this->assertDatabaseCount('leave_requests', 1);
        $this->assertDatabaseCount('leave_reservations', 1);
        $this->assertDatabaseCount('leave_approval_steps', 1);

        $this->actingAs($admin->user)->postJson(route('administration.balances.adjust', $pool->balances()->sole()), [
            'direction' => 'decrease', 'amount' => '0.5', 'reason' => 'Test lower available balance',
            'operation_id' => (string) Str::uuid(),
        ])->assertUnprocessable()->assertJsonValidationErrors('amount');
    }

    public function test_invalid_types_dates_and_approvers_fail_with_field_errors(): void
    {
        $organization = $this->organization();
        $employee = $this->employee($organization);
        $approver = $this->employee($organization, EmployeeRole::TeamManager);
        $type = $this->leaveType($organization, $approver, 'Unlimited leave', 'days', 'unlimited');
        $foreign = $this->leaveType($this->organization('outside'), $approver, 'Foreign leave', 'days', 'unlimited');
        $this->actingAs($employee->user);

        $this->postJson(route('leave-requests.preview'), $this->dates($foreign, '2026-12-21', '2026-12-22'))
            ->assertUnprocessable()->assertJsonValidationErrors('leave_type_id');
        $this->postJson(route('leave-requests.preview'), $this->dates($type, '2026-12-22', '2026-12-21'))
            ->assertUnprocessable()->assertJsonValidationErrors('ends_on');
        $this->postJson(route('leave-requests.preview'), $this->dates($type, '2026-12-19', '2026-12-20'))
            ->assertUnprocessable()->assertJsonValidationErrors('ends_on');
        $this->postJson(route('leave-requests.preview'), [...$this->dates($type, '2026-12-21', '2026-12-21'), 'minutes_per_day' => 90])
            ->assertUnprocessable()->assertJsonValidationErrors('minutes_per_day');

        $type->update(['approver_profile_id' => $employee->id]);
        $this->postJson(route('leave-requests.store'), $this->dates($type, '2026-12-21', '2026-12-21'))
            ->assertUnprocessable()->assertJsonValidationErrors('leave_type_id');
        $type->update(['approver_profile_id' => $approver->id]);
        $approver->update(['is_active' => false]);
        $this->postJson(route('leave-requests.store'), $this->dates($type, '2026-12-21', '2026-12-21'))
            ->assertUnprocessable()->assertJsonValidationErrors('leave_type_id');

        $employee->update(['is_active' => false]);
        $this->actingAs($employee->user->fresh())
            ->postJson(route('leave-requests.store'), $this->dates($type, '2026-12-21', '2026-12-21'))->assertForbidden();
        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_rejected_requests_do_not_block_the_dates_but_approved_requests_do(): void
    {
        $organization = $this->organization();
        $employee = $this->employee($organization);
        $type = $this->leaveType($organization, $this->employee($organization), 'Unlimited leave', 'days', 'unlimited');
        $data = $this->dates($type, '2026-12-21', '2026-12-21');

        $this->actingAs($employee->user)->post(route('leave-requests.store'), $data)->assertRedirect(route('dashboard'));
        $request = LeaveRequest::query()->sole();
        $request->update(['status' => LeaveRequestStatus::Rejected]);
        $this->postJson(route('leave-requests.preview'), $data)->assertOk();

        $request->update(['status' => LeaveRequestStatus::Approved]);
        $this->postJson(route('leave-requests.preview'), $data)->assertUnprocessable()->assertJsonValidationErrors('starts_on');
    }

    private function organization(string $slug = 'studio'): Organization
    {
        return Organization::query()->create(['name' => $slug, 'slug' => $slug, 'timezone' => 'Europe/Warsaw'])->fresh();
    }

    private function employee(Organization $organization, EmployeeRole $role = EmployeeRole::Employee): EmployeeProfile
    {
        return User::factory()->create()->employeeProfile()->create([
            'organization_id' => $organization->id, 'role' => $role,
        ]);
    }

    private function leaveType(Organization $organization, EmployeeProfile $approver, string $name, string $unit = 'days', string $mode = 'own', ?int $source = null): LeaveType
    {
        return $organization->leaveTypes()->create([
            'name' => $name, 'unit' => $unit, 'balance_mode' => $mode,
            'balance_source_id' => $source, 'approver_profile_id' => $approver->id,
        ]);
    }

    /** @return array{leave_type_id: int, starts_on: string, ends_on: string} */
    private function dates(LeaveType $type, string $start, string $end): array
    {
        return ['leave_type_id' => $type->id, 'starts_on' => $start, 'ends_on' => $end];
    }
}
