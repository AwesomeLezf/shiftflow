<?php

namespace Tests\Feature\Leave;

use App\Enums\EmployeeRole;
use App\Enums\LeaveRequestStatus;
use App\Models\EmployeeProfile;
use App\Models\LeaveType;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_group_approval_advances_once_and_preserves_a_submitted_workflow_version(): void
    {
        [$organization, $admin, $owner, $type] = $this->setupOrganization();
        $reviewer = $this->profile($organization, 'Reviewer');
        $team = $organization->teams()->create(['name' => 'Product']);
        $team->members()->attach($owner->id);
        $scope = ['team_id' => $team->id];
        $first = ['approver_ids' => [$reviewer->id, $admin->id], 'substitute_id' => null];
        $second = ['approver_ids' => [$admin->id], 'substitute_id' => null];
        $this->saveWorkflow($admin, $type, [$first, $second], $scope);
        $version = $type->approvalWorkflows()->sole()->latestVersion;
        $balance = $type->balances()->create(['employee_profile_id' => $owner->id, 'year' => 2026, 'amount_hundredths' => 300]);
        $this->actingAs($owner->user)->postJson(route('leave-requests.preview'), $this->requestData($type))
            ->assertOk()->assertJsonPath('approval_steps', 2);
        $this->post(route('leave-requests.store'), $this->requestData($type))->assertRedirect(route('dashboard'));
        $leave = $owner->leaveRequests()->sole();
        $firstStep = $leave->approvalStep;
        $this->assertSame($version->id, $leave->leave_approval_workflow_version_id);
        $this->assertSame(2, $firstStep->assignees()->count());
        $this->assertSame(1, $balance->pendingReservations()->count());

        $this->saveWorkflow($admin, $type, [], [...$scope, 'automatic' => true]);
        $this->assertSame(2, $type->approvalWorkflows()->sole()->latestVersion->number);

        $url = route('approvals.decide', $leave);
        $this->actingAs($admin->user)->withoutVite()->patch($url, ['decision' => 'approved', 'step_id' => $firstStep->id, 'comment' => 'First approval'])->assertRedirect();
        $leave->refresh();
        $this->assertSame(LeaveRequestStatus::Pending, $leave->status);
        $this->assertSame(2, $leave->approvalStep->position);
        $this->assertSame(1, $balance->pendingReservations()->count());
        $this->assertDatabaseCount('leave_usages', 0);
        $this->patchJson($url, ['decision' => 'approved', 'step_id' => $firstStep->id])
            ->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->actingAs($reviewer->user)->patchJson($url, ['decision' => 'approved', 'step_id' => $firstStep->id])->assertNotFound();
        $this->get(route('leave-requests.show', $leave))->assertInertia(fn (Assert $page) => $page->where('canDecide', false)
            ->where('leaveRequest.approval_steps.0.comment', 'First approval'));
        $this->actingAs($admin->user)->patch($url, ['decision' => 'approved', 'step_id' => $leave->approvalStep->id])->assertRedirect();
        $this->assertSame(LeaveRequestStatus::Approved, $leave->fresh()->status);
        $this->assertDatabaseCount('leave_usages', 1);

        $this->actingAs($owner->user)->post(route('leave-requests.store'), $this->requestData($type, '2026-12-22'))->assertRedirect();
        $automatic = $owner->leaveRequests()->latest('id')->firstOrFail();
        $this->assertSame(LeaveRequestStatus::Approved, $automatic->status);
        $this->assertSame(0, $automatic->approvalSteps()->count());
        $this->assertDatabaseCount('leave_usages', 2);
    }

    public function test_specific_scope_wins_and_an_unavailable_approver_routes_to_a_substitute(): void
    {
        [$organization, $admin, $owner, $type] = $this->setupOrganization();
        $reviewer = $this->profile($organization, 'Reviewer');
        $substitute = $this->profile($organization, 'Substitute');
        $location = $organization->locations()->create(['name' => 'Warsaw', 'timezone' => 'Europe/Warsaw']);
        $team = $organization->teams()->create(['name' => 'Product']);
        $team->members()->attach($owner->id);
        $owner->update(['location_id' => $location->id]);
        $this->saveWorkflow($admin, $type, [], ['automatic' => true]);
        $this->saveWorkflow($admin, $type, [['approver_ids' => [$admin->id]]], ['team_id' => $team->id]);
        $specific = ['location_id' => $location->id, 'team_id' => $team->id];
        $this->saveWorkflow($admin, $type, [['approver_ids' => [$reviewer->id], 'substitute_id' => $substitute->id]], $specific);

        $reviewer->leaveRequests()->create([
            'leave_type_id' => $type->id, 'starts_on' => '2026-12-18', 'ends_on' => '2026-12-18',
            'timezone' => 'Europe/Warsaw', 'unit' => 'days', 'working_days' => 1,
            'amount_hundredths' => 100, 'status' => LeaveRequestStatus::Approved,
        ]);
        $type->balances()->create(['employee_profile_id' => $owner->id, 'year' => 2026, 'amount_hundredths' => 300]);
        $this->actingAs($owner->user)->postJson(route('leave-requests.preview'), $this->requestData($type))
            ->assertOk()->assertJsonPath('approver_name', 'Substitute');
        $this->post(route('leave-requests.store'), $this->requestData($type))->assertRedirect();
        $leave = $owner->leaveRequests()->sole();
        $this->assertSame($substitute->id, $leave->approvalStep->approver_profile_id);
        $this->actingAs($substitute->user)->patch(route('approvals.decide', $leave), ['decision' => 'rejected', 'step_id' => $leave->approvalStep->id])->assertRedirect();
        $this->assertSame(LeaveRequestStatus::Rejected, $leave->fresh()->status);
        $this->assertDatabaseCount('leave_usages', 0);

        $substitute->update(['is_active' => false]);
        $this->actingAs($owner->user)->postJson(route('leave-requests.preview'), $this->requestData($type))
            ->assertUnprocessable()->assertJsonValidationErrors('leave_type_id');
        $this->saveWorkflow($admin, $type, [], [...$specific, 'enabled' => false]);
        $this->actingAs($owner->user)->postJson(route('leave-requests.preview'), $this->requestData($type))
            ->assertOk()->assertJsonPath('approver_name', 'Administrator');
    }

    public function test_an_unavailable_next_step_keeps_the_current_decision_open(): void
    {
        [$organization, $admin, $owner, $type] = $this->setupOrganization();
        $reviewer = $this->profile($organization, 'Reviewer');
        $this->saveWorkflow($admin, $type, [
            ['approver_ids' => [$admin->id]],
            ['approver_ids' => [$reviewer->id]],
        ]);
        $type->balances()->create(['employee_profile_id' => $owner->id, 'year' => 2026, 'amount_hundredths' => 300]);
        $this->actingAs($owner->user)->post(route('leave-requests.store'), $this->requestData($type))->assertRedirect();
        $leave = $owner->leaveRequests()->sole();
        $step = $leave->approvalStep;
        $reviewer->update(['is_active' => false]);

        $url = route('approvals.decide', $leave);
        $decision = ['decision' => 'approved', 'step_id' => $step->id];
        $this->actingAs($admin->user)->patchJson($url, $decision)
            ->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->assertSame(LeaveRequestStatus::Pending, $step->fresh()->status);
        $this->assertDatabaseCount('leave_usages', 0);

        $reviewer->update(['is_active' => true]);
        $this->patch($url, $decision)->assertRedirect();
        $next = $leave->fresh()->approvalStep;
        $this->assertSame($reviewer->id, $next->approver_profile_id);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $reviewer->user_id]);
    }

    public function test_workflow_configuration_rejects_cross_organization_and_empty_steps(): void
    {
        [, $admin, , $type] = $this->setupOrganization();
        $foreign = Organization::query()->create(['name' => 'Outside', 'slug' => 'outside', 'timezone' => 'UTC']);
        $other = $this->profile($foreign, 'Outside');
        $url = route('administration.approval-workflows.versions.store', $type);
        $this->actingAs($admin->user)->postJson($url, ['enabled' => true, 'automatic' => false, 'steps' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('steps');
        $this->postJson($url, ['enabled' => true, 'automatic' => false, 'steps' => [['approver_ids' => []]]])
            ->assertUnprocessable()->assertJsonValidationErrors('steps.0.approver_ids');
        $this->postJson($url, ['enabled' => true, 'automatic' => false, 'steps' => [['approver_ids' => [$other->id]]]])
            ->assertUnprocessable()->assertJsonValidationErrors('steps.0.approver_ids.0');
    }

    /** @return array{Organization, EmployeeProfile, EmployeeProfile, LeaveType} */
    private function setupOrganization(): array
    {
        $this->travelTo(Date::parse('2026-12-18T12:00:00+00:00'));
        $organization = Organization::query()->create(['name' => 'Studio', 'slug' => 'studio', 'timezone' => 'Europe/Warsaw']);
        $admin = $this->profile($organization, 'Administrator', EmployeeRole::Administrator);
        $owner = $this->profile($organization, 'Owner');
        $type = $organization->leaveTypes()->create(['name' => 'Annual leave', 'unit' => 'days', 'balance_mode' => 'own', 'approver_profile_id' => $admin->id]);

        return [$organization, $admin, $owner, $type];
    }

    private function profile(Organization $organization, string $name, EmployeeRole $role = EmployeeRole::Employee): EmployeeProfile
    {
        return User::factory()->create(['name' => $name])->employeeProfile()->create([
            'organization_id' => $organization->id, 'role' => $role,
        ]);
    }

    /** @param list<array{approver_ids: list<int>, substitute_id?: int|null}> $steps
     * @param  array<string,int|bool>  $scope
     */
    private function saveWorkflow(EmployeeProfile $admin, LeaveType $type, array $steps, array $scope = []): void
    {
        $this->actingAs($admin->user)->postJson(route('administration.approval-workflows.versions.store', $type), [
            'enabled' => true, 'automatic' => false, 'steps' => $steps, ...$scope,
        ])->assertRedirect();
    }

    /** @return array{leave_type_id: int, starts_on: string, ends_on: string} */
    private function requestData(LeaveType $type, string $date = '2026-12-21'): array
    {
        return ['leave_type_id' => $type->id, 'starts_on' => $date, 'ends_on' => $date];
    }
}
