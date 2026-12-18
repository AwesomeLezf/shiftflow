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
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LeaveWithdrawalTest extends TestCase
{
    use RefreshDatabase;

    public function test_withdrawal_releases_pending_leave_and_future_cancellation_refunds_once(): void
    {
        [$owner, $admin, $type] = $this->setupLeave();
        $balance = $type->balances()->sole();
        $pending = $this->submit($owner, $type, '2026-12-21');
        $url = route('leave-requests.withdrawal.store', $pending);
        $this->actingAs($admin->user)->postJson($url)->assertNotFound();
        $this->actingAs($owner->user)->post($url)->assertRedirect();
        $this->assertSame(LeaveRequestStatus::Withdrawn, $pending->fresh()->status);
        $this->assertSame(0, $balance->pendingReservations()->count());

        $approved = $this->submit($owner, $type, '2026-12-21');
        $this->actingAs($admin->user)->patch(route('approvals.decide', $approved), ['decision' => 'approved'])->assertRedirect();
        $this->assertSame(1, $balance->usages()->count());
        $cancel = route('leave-requests.withdrawal.store', $approved);
        $this->actingAs($owner->user)->post($cancel)->assertRedirect();
        $this->postJson($cancel)->assertUnprocessable();
        $this->assertSame(LeaveRequestStatus::Cancelled, $approved->fresh()->status);
        $this->assertSame(0, $balance->usages()->count());
        $this->assertDatabaseCount('leave_usages', 1);
        $this->assertDatabaseCount('leave_refunds', 1);
        $this->assertSame(300, $type->balances()->withAvailability()->sole()->availableHundredths());

        $this->actingAs($admin->user)->withoutVite()->get(route('administration.balances.show', $balance))
            ->assertInertia(fn (Assert $page) => $page->has('history.data', 7)->where('history.data.0.kind', 'refund'));
    }

    public function test_started_leave_cannot_be_cancelled_and_substitute_sees_only_current_coverage(): void
    {
        [$owner, $admin, $type, $substitute] = $this->setupLeave();
        $leave = $this->submit($owner, $type, '2026-12-21', $substitute);
        $this->actingAs($admin->user)->patch(route('approvals.decide', $leave), ['decision' => 'approved'])->assertRedirect();
        $this->actingAs($substitute->user)->withoutVite()->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->has('coverage', 0));

        $this->travelTo(Date::parse('2026-12-20T23:15:00Z'));
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('coverage', 1)
            ->where('coverage.0.name', $owner->user->name)->missing('coverage.0.reason'));
        $this->get(route('leave-requests.show', $leave))->assertNotFound();
        $this->actingAs($owner->user)->postJson(route('leave-requests.withdrawal.store', $leave))
            ->assertUnprocessable()->assertJsonValidationErrors('withdrawal');
        $this->assertDatabaseCount('leave_refunds', 0);
    }

    public function test_reminders_are_sent_once_to_the_current_approver_and_stop_after_withdrawal(): void
    {
        [$owner, $admin, $type] = $this->setupLeave();
        $leave = $this->submit($owner, $type, '2026-12-21');
        $this->artisan('leave:remind-approvers')->expectsOutput('Reminded approvers for 0 steps.')->assertSuccessful();
        $this->travel(25)->hours();
        $this->artisan('leave:remind-approvers')->expectsOutput('Reminded approvers for 1 steps.')->assertSuccessful();
        $this->artisan('leave:remind-approvers')->expectsOutput('Reminded approvers for 0 steps.')->assertSuccessful();
        $this->assertSame(1, $admin->user->notifications()->get()->where('data.kind', 'approval_reminder')->count());
        $this->post(route('leave-requests.withdrawal.store', $leave))->assertRedirect();
        $this->artisan('leave:remind-approvers')->expectsOutput('Reminded approvers for 0 steps.')->assertSuccessful();
    }

    /** @return array{EmployeeProfile, EmployeeProfile, LeaveType, EmployeeProfile} */
    private function setupLeave(): array
    {
        $this->travelTo(Date::parse('2026-12-18T10:00:00Z'));
        $org = Organization::query()->create(['name' => 'Studio', 'slug' => 'studio', 'timezone' => 'Europe/Warsaw']);
        $admin = User::factory()->create()->employeeProfile()->create(['organization_id' => $org->id, 'role' => EmployeeRole::Administrator]);
        $owner = User::factory()->create()->employeeProfile()->create(['organization_id' => $org->id, 'role' => EmployeeRole::Employee]);
        $substitute = User::factory()->create()->employeeProfile()->create(['organization_id' => $org->id, 'role' => EmployeeRole::Employee]);
        $org->teams()->create(['name' => 'Product'])->members()->attach([$owner->id, $substitute->id]);
        $type = $org->leaveTypes()->create(['name' => 'Annual leave', 'unit' => 'days', 'balance_mode' => 'own', 'approver_profile_id' => $admin->id]);
        $type->balances()->create(['employee_profile_id' => $owner->id, 'year' => 2026, 'amount_hundredths' => 300]);

        return [$owner, $admin, $type, $substitute];
    }

    private function submit(EmployeeProfile $owner, LeaveType $type, string $date, ?EmployeeProfile $substitute = null): LeaveRequest
    {
        $this->actingAs($owner->user)->post(route('leave-requests.store'), [
            'leave_type_id' => $type->id, 'starts_on' => $date, 'ends_on' => $date, 'substitute_profile_id' => $substitute?->id,
        ])->assertRedirect();

        return $owner->leaveRequests()->latest('id')->firstOrFail();
    }
}
