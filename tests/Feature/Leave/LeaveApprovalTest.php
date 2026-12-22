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

class LeaveApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_approval_moves_each_reservation_to_usage_once_and_records_the_history(): void
    {
        $this->travelTo(Date::parse('2026-12-17T12:00:00+00:00'));
        $organization = $this->organization();
        $employee = $this->employee($organization);
        $manager = $this->employee($organization, EmployeeRole::TeamManager);
        $administrator = $this->employee($organization, EmployeeRole::Administrator);
        $type = $this->type($organization, $manager);
        $pool2026 = $type->balances()->create(['employee_profile_id' => $employee->id, 'year' => 2026, 'amount_hundredths' => 200]);
        $pool2027 = $type->balances()->create(['employee_profile_id' => $employee->id, 'year' => 2027, 'amount_hundredths' => 300]);
        $leave = $this->submit($employee, $type, '2026-12-31', '2027-01-04');
        $this->withoutVite();

        $this->actingAs($manager->user)->get(route('team.workspace'))
            ->assertInertia(fn (Assert $page) => $page->where('teamPendingApprovals', 1)->where('auth.canViewApprovals', true));
        $this->patch(route('approvals.decide', $leave), ['decision' => 'approved', 'comment' => 'Coverage arranged.'])
            ->assertRedirect(route('leave-requests.show', $leave));
        $this->patchJson(route('approvals.decide', $leave), ['decision' => 'rejected'])
            ->assertUnprocessable()->assertJsonValidationErrors('decision');

        $this->assertSame(LeaveRequestStatus::Approved, $leave->fresh()->status);
        $this->assertSame(LeaveRequestStatus::Approved, $leave->approvalStep->status);
        $this->assertSame($manager->user_id, $leave->approvalStep->decided_by_user_id);
        $this->assertNotNull($leave->approvalStep->decided_at);
        $this->assertSame(100, (int) $pool2026->usages()->sum('leave_usages.amount_hundredths'));
        $this->assertSame(200, (int) $pool2027->usages()->sum('leave_usages.amount_hundredths'));
        $this->assertDatabaseCount('leave_usages', 2);
        $this->assertSame(0, $pool2026->pendingReservations()->count());
        $this->assertSame(200, $pool2026->fresh()->amount_hundredths);
        $this->get(route('approvals.index'))->assertInertia(fn (Assert $page) => $page->has('requests.data', 0));

        $this->actingAs($employee->user)->get(route('leave-requests.show', $leave))
            ->assertInertia(fn (Assert $page) => $page->component('leave/RequestDetails', false)
                ->where('leaveRequest.approval_step.comment', 'Coverage arranged.')
                ->where('leaveRequest.approval_step.decided_by.name', $manager->user->name)
                ->where('leaveRequest.reservations.0.usage.amount_hundredths', 100)
                ->where('canDecide', false));
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('leaveOverview.pending_count', 0)->where('leaveOverview.balances.0.available_hundredths', 100)
            ->where('leaveOverview.balances.0.reserved_hundredths', 0)->where('leaveOverview.balances.0.used_hundredths', 100));
        $this->postJson(route('leave-requests.preview'), [
            'leave_type_id' => $type->id, 'starts_on' => '2026-12-28', 'ends_on' => '2026-12-29',
        ])->assertUnprocessable()->assertJsonValidationErrors('leave_type_id');

        $this->actingAs($administrator->user)->postJson(route('administration.balances.adjust', $pool2026), [
            'direction' => 'decrease', 'amount' => '1.5', 'reason' => 'Test lower available balance',
            'operation_id' => (string) Str::uuid(),
        ])->assertUnprocessable()->assertJsonValidationErrors('amount');
    }

    public function test_rejection_releases_the_reservation_and_allows_new_requests_for_the_same_dates(): void
    {
        $organization = $this->organization();
        $employee = $this->employee($organization);
        $approver = $this->employee($organization);
        $type = $this->type($organization, $approver);
        $balance = $type->balances()->create(['employee_profile_id' => $employee->id, 'year' => 2026, 'amount_hundredths' => 100]);
        $leave = $this->submit($employee, $type);

        $this->actingAs($approver->user)
            ->patchJson(route('approvals.decide', $leave), ['decision' => 'rejected', 'comment' => str_repeat('a', 1001)])
            ->assertUnprocessable()->assertJsonValidationErrors('comment');
        $this->assertSame(LeaveRequestStatus::Pending, $leave->fresh()->status);

        $this->patch(route('approvals.decide', $leave), [
            'decision' => 'rejected', 'comment' => 'No cover that day.', 'return_to_queue' => true,
        ])->assertRedirect(route('approvals.index'));
        $this->assertSame(LeaveRequestStatus::Rejected, $leave->fresh()->status);
        $this->assertSame('No cover that day.', $leave->approvalStep->comment);
        $this->assertSame(0, $balance->pendingReservations()->count());
        $this->assertSame(0, $balance->usages()->count());

        $replacement = $this->submit($employee, $type);
        $this->assertNotSame($leave->id, $replacement->id);
        $this->assertSame(1, $balance->pendingReservations()->count());
    }

    public function test_request_lists_details_and_decisions_are_scoped_to_owner_or_assigned_approver(): void
    {
        $organization = $this->organization();
        $owner = $this->employee($organization);
        $assigned = $this->employee($organization);
        $otherManager = $this->employee($organization, EmployeeRole::TeamManager);
        $administrator = $this->employee($organization, EmployeeRole::Administrator);
        $outside = $this->organization('outside');
        $outsideApprover = $this->employee($outside);
        $outsideOwner = $this->employee($outside);

        $type = $this->type($organization, $assigned, 'unlimited');
        $assignedElsewhere = $this->type($organization, $administrator, 'unlimited', 'Other leave');
        $leave = $this->submit($owner, $type);
        $otherLeave = $this->submit($administrator, $type, '2026-12-22', '2026-12-22');
        $this->submit($owner, $assignedElsewhere, '2026-12-23', '2026-12-23');
        $outsideLeave = $this->submit($outsideOwner, $this->type($outside, $outsideApprover, 'unlimited'));

        $this->withoutVite()->actingAs($owner->user)->get(route('leave-requests.index'))
            ->assertInertia(fn (Assert $page) => $page->component('leave/MyRequests', false)->has('requests.data', 2)
                ->where('requests.data.1.id', $leave->id));
        $this->get(route('leave-requests.show', $leave))->assertInertia(fn (Assert $page) => $page->where('canDecide', false));
        $this->get(route('leave-requests.show', $otherLeave))->assertNotFound();
        $this->patchJson(route('approvals.decide', $leave), ['decision' => 'approved'])->assertNotFound();

        $this->actingAs($otherManager->user)->get(route('approvals.index'))->assertForbidden();
        $this->get(route('leave-requests.show', $leave))->assertNotFound();
        $this->actingAs($administrator->user)->patchJson(route('approvals.decide', $leave), ['decision' => 'approved'])->assertNotFound();

        $this->actingAs($outsideApprover->user)->get(route('leave-requests.show', $leave))->assertNotFound();
        $this->patchJson(route('approvals.decide', $leave), ['decision' => 'approved'])->assertNotFound();

        $type->update(['approver_profile_id' => $otherManager->id]);
        $this->actingAs($assigned->user)->get(route('approvals.index'))
            ->assertInertia(fn (Assert $page) => $page->component('leave/Approvals', false)->has('requests.data', 2)
                ->where('requests.data.0.id', $leave->id)
                ->where('requests.data.0.approval_step.id', $leave->approvalStep->id)
                ->where('requests.data.0.approval_steps_count', 1)
                ->where('auth.canViewApprovals', true));
        $this->get(route('leave-requests.show', $leave))->assertInertia(fn (Assert $page) => $page->where('canDecide', true));
        $this->get(route('leave-requests.show', $outsideLeave))->assertNotFound();
        $this->patch(route('approvals.decide', $leave), ['decision' => 'approved'])->assertRedirect(route('leave-requests.show', $leave));
        $this->assertDatabaseCount('leave_usages', 0);

        $assigned->update(['is_active' => false]);
        $this->actingAs($assigned->user->fresh())->patchJson(route('approvals.decide', $otherLeave), ['decision' => 'approved'])->assertForbidden();
    }

    private function organization(string $slug = 'studio'): Organization
    {
        return Organization::query()->create(['name' => $slug, 'slug' => $slug, 'timezone' => 'Europe/Warsaw']);
    }

    private function employee(Organization $organization, EmployeeRole $role = EmployeeRole::Employee): EmployeeProfile
    {
        return User::factory()->create()->employeeProfile()->create([
            'organization_id' => $organization->id, 'role' => $role,
        ]);
    }

    private function type(Organization $organization, EmployeeProfile $approver, string $mode = 'own', string $name = 'Annual leave'): LeaveType
    {
        return $organization->leaveTypes()->create([
            'name' => $name, 'unit' => 'days', 'balance_mode' => $mode, 'approver_profile_id' => $approver->id,
        ]);
    }

    private function submit(EmployeeProfile $employee, LeaveType $type, string $start = '2026-12-21', string $end = '2026-12-21'): LeaveRequest
    {
        $this->actingAs($employee->user)->post(route('leave-requests.store'), [
            'leave_type_id' => $type->id, 'starts_on' => $start, 'ends_on' => $end,
        ])->assertRedirect(route('dashboard'));

        return $employee->leaveRequests()->latest('id')->firstOrFail();
    }
}
