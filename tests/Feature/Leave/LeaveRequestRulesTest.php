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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LeaveRequestRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_position_staffing_is_rechecked_when_a_request_is_submitted(): void
    {
        [$org, $admin, $employee, $type] = $this->setupOrganization();
        $catalog = route('administration.catalog.store', ['catalog' => 'positions']);
        $this->actingAs($admin->user)->postJson($catalog, ['name' => 'Support', 'minimum_staffing' => -1])
            ->assertUnprocessable()->assertJsonValidationErrors('minimum_staffing');
        $this->post($catalog, ['name' => 'Support', 'minimum_staffing' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $position = $org->positions()->sole();
        $coworker = $this->profile($org);
        $futureHire = $this->profile($org);
        $futureHire->update(['position_id' => $position->id, 'hired_on' => '2026-12-29']);
        $employee->update(['position_id' => $position->id]);
        $coworker->update(['position_id' => $position->id]);

        $org->holidayCalendars()->create(['name' => 'Office'])->holidays()->create([
            'date' => '2026-12-24', 'name' => 'Office closure', 'source' => 'manual',
        ]);
        $this->record($coworker, $type, '2026-12-24', '2026-12-24', LeaveRequestStatus::Approved);
        $dates = $this->dates($type, '2026-12-24', '2026-12-28');
        $this->actingAs($employee->user)->postJson(route('leave-requests.preview'), $dates)->assertOk();

        $this->actingAs($coworker->user)->post(route('leave-requests.store'), $this->dates($type, '2026-12-28', '2026-12-28'))
            ->assertRedirect(route('dashboard'));
        $this->actingAs($employee->user)->postJson(route('leave-requests.store'), $dates)
            ->assertUnprocessable()->assertJsonValidationErrors('request_rules')
            ->assertJsonPath('errors.request_rules.0', 'Minimum staffing for Support on 2026-12-28 is 1. This request would leave 0 available.');
        $this->assertSame(0, $employee->leaveRequests()->count());

        $coworker->leaveRequests()->where('status', LeaveRequestStatus::Pending)->sole()->update(['status' => LeaveRequestStatus::Rejected]);
        $this->post(route('leave-requests.store'), $dates)->assertRedirect(route('dashboard'));
    }

    public function test_a_warning_allows_submission_and_a_new_block_is_rechecked_when_saving(): void
    {
        [$org, $admin, $employee, $type] = $this->setupOrganization();
        $calendar = $org->holidayCalendars()->create(['name' => 'Office']);
        $calendar->holidays()->create(['date' => '2026-12-22', 'name' => 'Office closure', 'source' => 'manual']);
        $this->saveRules($admin, $type, [
            'minimum_length' => ['mode' => 'warn', 'value' => 2],
            'advance_notice' => ['mode' => 'warn', 'value' => 4],
        ]);

        $dates = $this->dates($type, '2026-12-21', '2026-12-22');
        $this->actingAs($employee->user)->postJson(route('leave-requests.preview'), $dates)
            ->assertOk()->assertJsonPath('working_days', 1)->assertJsonCount(2, 'warnings');
        $this->post(route('leave-requests.store'), $dates)->assertRedirect(route('dashboard'));
        $this->assertSame(1, $employee->leaveRequests()->count());

        $future = $this->dates($type, '2026-12-28', '2026-12-29');
        $this->postJson(route('leave-requests.preview'), $future)->assertOk();
        $this->saveRules($admin, $type, ['maximum_length' => ['mode' => 'block', 'value' => 1]]);
        $this->actingAs($employee->user)->postJson(route('leave-requests.store'), $future)
            ->assertUnprocessable()->assertJsonValidationErrors('request_rules')
            ->assertJsonPath('errors.request_rules.0', 'Request no more than 1 working day.');
        $this->assertSame(1, $employee->leaveRequests()->count());
    }

    public function test_weekly_limit_counts_active_same_type_requests_and_resets_on_monday(): void
    {
        [$org, $admin, $employee, $type] = $this->setupOrganization();
        $otherType = $org->leaveTypes()->create(['name' => 'Other', 'unit' => 'days', 'balance_mode' => 'unlimited', 'approver_profile_id' => $admin->id]);
        $this->saveRules($admin, $type, ['weekly_limit' => ['mode' => 'block', 'value' => 2]]);
        $this->record($employee, $type, '2026-12-21', '2026-12-21', LeaveRequestStatus::Pending);
        $this->record($employee, $type, '2026-12-22', '2026-12-22', LeaveRequestStatus::Rejected);
        $this->record($employee, $otherType, '2026-12-23', '2026-12-23', LeaveRequestStatus::Approved);

        $this->actingAs($employee->user)->postJson(route('leave-requests.preview'), $this->dates($type, '2026-12-24', '2026-12-25'))
            ->assertUnprocessable()->assertJsonValidationErrors('request_rules');
        $this->postJson(route('leave-requests.preview'), $this->dates($type, '2026-12-25', '2026-12-28'))
            ->assertOk()->assertJsonPath('working_days', 2);
    }

    public function test_hire_date_backdating_and_substitute_conflicts_respect_configured_modes(): void
    {
        [$org, $admin, $employee, $type] = $this->setupOrganization();
        $employee->update(['hired_on' => '2026-12-17']);
        $team = $org->teams()->create(['name' => 'Product']);
        $cover = $this->profile($org);
        $team->members()->attach([$employee->id, $cover->id]);
        $this->record($cover, $type, '2026-12-21', '2026-12-21', LeaveRequestStatus::Approved);
        $this->saveRules($admin, $type, [
            'hire_date' => ['mode' => 'warn'],
            'retroactive_limit' => ['mode' => 'warn', 'value' => 0],
            'require_substitute' => ['mode' => 'block'],
            'substitute_conflict' => ['mode' => 'warn'],
        ]);

        $this->actingAs($employee->user)->postJson(route('leave-requests.preview'), $this->dates($type, '2026-12-16', '2026-12-16'))
            ->assertUnprocessable()->assertJsonValidationErrors('request_rules');
        $this->postJson(route('leave-requests.preview'), [
            ...$this->dates($type, '2026-12-16', '2026-12-16'), 'substitute_profile_id' => $cover->id,
        ])->assertOk()->assertJsonCount(2, 'warnings');
        $this->postJson(route('leave-requests.preview'), [
            ...$this->dates($type, '2026-12-21', '2026-12-21'), 'substitute_profile_id' => $cover->id,
        ])->assertOk()->assertJsonCount(1, 'warnings')->assertJsonPath('warnings.0',
            'The substitute is unavailable on at least one requested working day. Choose another substitute or change the dates.');
    }

    public function test_private_attachments_and_reasons_follow_request_permissions(): void
    {
        Storage::fake('local');
        [$org, $admin, $employee, $type] = $this->setupOrganization();
        $outsider = $this->profile($org);
        $dates = $this->dates($type, '2026-12-21', '2026-12-21');
        $file = UploadedFile::fake()->create('evidence.pdf', 100, 'application/pdf');

        $this->actingAs($employee->user)->postJson(route('leave-requests.store'), [...$dates, 'attachments' => [$file]])
            ->assertUnprocessable()->assertJsonValidationErrors('attachments');
        $this->saveRules($admin, $type, [], ['request_reason_mode' => 'required', 'allow_request_attachments' => true]);
        $this->actingAs($employee->user)->postJson(route('leave-requests.preview'), $dates)
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson(route('leave-requests.store'), [...$dates, 'reason' => 'Private note', 'attachments' => [UploadedFile::fake()->create('script.html', 8, 'text/html')]])
            ->assertUnprocessable()->assertJsonValidationErrors('attachments.0');
        $this->post(route('leave-requests.store'), [...$dates, 'reason' => 'Private note', 'attachments' => [$file]])
            ->assertRedirect(route('dashboard'));

        $leave = $employee->leaveRequests()->sole();
        $attachment = $leave->attachments()->sole();
        Storage::disk('local')->assertExists($attachment->path);
        $url = route('leave-requests.attachments.show', [$leave, $attachment]);
        $this->get($url)->assertDownload('evidence.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $detail = route('leave-requests.show', $leave);
        $this->withoutVite()->get($detail)->assertInertia(fn (Assert $page) => $page->where('reason', 'Private note')
            ->where('attachments.0.name', 'evidence.pdf')->missing('attachments.0.path')->missing('leaveRequest.reason'));
        $this->actingAs($outsider->user)->get($url)->assertNotFound();
        $this->assertNotNull($attachment->path);
        $this->actingAs($admin->user)->get($detail)->assertInertia(fn (Assert $page) => $page
            ->where('reason', null)->missing('leaveRequest.reason'));
        $this->get($url)->assertDownload('evidence.pdf');

        $this->saveRules($admin, $type, [], ['request_reason_mode' => 'required', 'share_request_reason' => true]);
        $this->get($detail)->assertInertia(fn (Assert $page) => $page->where('reason', null));
        $this->actingAs($employee->user)->post(route('leave-requests.store'), [
            ...$this->dates($type, '2026-12-22', '2026-12-22'), 'reason' => 'Shared reason',
        ])->assertRedirect();
        $shared = $employee->leaveRequests()->latest('id')->firstOrFail();
        $this->actingAs($admin->user)->get(route('leave-requests.show', $shared))
            ->assertInertia(fn (Assert $page) => $page->where('reason', 'Shared reason'));
        $this->get(route('leave-requests.attachments.show', [$shared, $attachment]))->assertNotFound();
    }

    public function test_only_organization_administrators_can_change_rules_and_thresholds_are_validated(): void
    {
        [, $admin, $employee, $type] = $this->setupOrganization();
        $other = Organization::query()->create(['name' => 'Out', 'slug' => 'outside', 'timezone' => 'UTC']);
        $foreign = $other->leaveTypes()->create(['name' => 'Other', 'unit' => 'days', 'balance_mode' => 'unlimited']);
        $url = route('administration.leave-request-rules.update', $type);
        $this->actingAs($employee->user)->patchJson($url, [])->assertForbidden();
        $this->actingAs($admin->user)->patchJson(route('administration.leave-request-rules.update', $foreign), [])->assertNotFound();

        $payload = ['request_reason_mode' => 'hidden', 'allow_request_attachments' => false, 'share_request_reason' => false];
        $this->patchJson($url, [...$payload, 'request_rules' => ['weekly_limit' => ['mode' => 'block', 'value' => 8]]])
            ->assertUnprocessable()->assertJsonValidationErrors('request_rules.weekly_limit.value');
        $this->patchJson($url, [...$payload, 'request_rules' => ['weekly_limit' => ['mode' => 'warn']]])
            ->assertUnprocessable()->assertJsonValidationErrors('request_rules.weekly_limit.value');
        $this->patchJson($url, [...$payload, 'request_rules' => ['weekly_limit' => ['mode' => 'off']]])
            ->assertRedirect();
    }

    /** @return array{Organization, EmployeeProfile, EmployeeProfile, LeaveType} */
    private function setupOrganization(): array
    {
        $this->travelTo(Date::parse('2026-12-18T12:00:00+00:00'));
        $org = Organization::query()->create(['name' => 'Studio', 'slug' => 'studio', 'timezone' => 'Europe/Warsaw']);
        $admin = $this->profile($org, EmployeeRole::Administrator);
        $employee = $this->profile($org);
        $type = $org->leaveTypes()->create([
            'name' => 'Annual leave', 'unit' => 'days', 'balance_mode' => 'unlimited', 'approver_profile_id' => $admin->id,
        ]);

        return [$org, $admin, $employee, $type];
    }

    private function profile(Organization $organization, EmployeeRole $role = EmployeeRole::Employee): EmployeeProfile
    {
        return User::factory()->create()->employeeProfile()->create([
            'organization_id' => $organization->id, 'role' => $role,
        ]);
    }

    /** @param array<string, array{mode: string, value?: int}> $rules
     * @param  array<string, bool|string>  $fields
     */
    private function saveRules(EmployeeProfile $admin, LeaveType $type, array $rules, array $fields = []): void
    {
        $this->actingAs($admin->user)->patchJson(route('administration.leave-request-rules.update', $type), [
            'request_rules' => $rules, 'request_reason_mode' => 'hidden',
            'allow_request_attachments' => false, 'share_request_reason' => false, ...$fields,
        ])->assertRedirect();
    }

    /** @return array{leave_type_id: int, starts_on: string, ends_on: string} */
    private function dates(LeaveType $type, string $start, string $end): array
    {
        return ['leave_type_id' => $type->id, 'starts_on' => $start, 'ends_on' => $end];
    }

    private function record(EmployeeProfile $person, LeaveType $type, string $start, string $end, LeaveRequestStatus $status): LeaveRequest
    {
        return $person->leaveRequests()->create([
            ...$this->dates($type, $start, $end), 'timezone' => 'Europe/Warsaw', 'unit' => 'days',
            'working_days' => 1, 'amount_hundredths' => 100, 'status' => $status,
        ]);
    }
}
