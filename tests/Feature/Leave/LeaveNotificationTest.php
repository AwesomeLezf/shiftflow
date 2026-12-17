<?php

namespace Tests\Feature\Leave;

use App\Enums\EmployeeRole;
use App\Enums\LeaveNotificationKind;
use App\Enums\Locale;
use App\Models\EmployeeProfile;
use App\Models\LeaveType;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\LeaveRequestNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class LeaveNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_submission_and_decision_notify_the_correct_recipients_in_both_channels(): void
    {
        [$employee, $approver, $type] = $this->setupLeave();
        $employee->user->forceFill(['locale' => Locale::Polish])->save();
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        $this->actingAs($employee->user)->post(route('leave-requests.store'), $this->input($type))
            ->assertRedirect(route('dashboard'));
        $leave = $employee->leaveRequests()->sole();

        $this->withoutVite()->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->hasFlash('submittedLeaveRequest', ['id' => $leave->id]));
        $this->assertSame(
            ['leave_request_id' => $leave->id, 'kind' => 'submitted'],
            $employee->user->notifications()->sole()->data,
        );
        $this->assertSame(
            ['leave_request_id' => $leave->id, 'kind' => 'approval_requested'],
            $approver->user->notifications()->sole()->data,
        );

        $emails = $transport->messages();
        $this->assertCount(2, $emails);
        $confirmation = $emails[0]->getOriginalMessage();
        $assignment = $emails[1]->getOriginalMessage();
        $this->assertSame('Złożono wniosek o nieobecność', $confirmation->getSubject());
        $this->assertSame('New leave request to review', $assignment->getSubject());
        $this->assertSame($employee->user->email, $confirmation->getTo()[0]->getAddress());
        $this->assertSame($approver->user->email, $assignment->getTo()[0]->getAddress());
        $this->assertStringContainsString(route('leave-requests.show', $leave), $assignment->getTextBody());

        $this->actingAs($approver->user)->patch(route('approvals.decide', $leave), [
            'decision' => 'approved', 'comment' => 'Internal cover details.',
        ])->assertRedirect(route('leave-requests.show', $leave));
        $this->patchJson(route('approvals.decide', $leave), ['decision' => 'rejected'])
            ->assertUnprocessable();
        $this->assertSame(2, $employee->user->notifications()->count());
        $this->assertSame(1, $approver->user->notifications()->count());
        $this->assertTrue($employee->user->notifications()->where('data', 'like', '%"kind":"approved"%')->exists());

        $emails = $transport->messages();
        $this->assertCount(3, $emails);
        $decision = $emails[2]->getOriginalMessage();
        $this->assertSame('Zatwierdzono wniosek o nieobecność', $decision->getSubject());
        $this->assertSame($employee->user->email, $decision->getTo()[0]->getAddress());
        $this->assertStringContainsString(route('leave-requests.show', $leave), $decision->getTextBody());
        $this->assertStringNotContainsString('Internal cover details.', $decision->getTextBody());

        $this->post(route('logout'));
        $this->get(route('leave-requests.show', $leave))->assertRedirect(route('login'));
    }

    public function test_inbox_and_read_actions_are_recipient_scoped_and_links_still_enforce_leave_access(): void
    {
        [$employee, $approver, $type] = $this->setupLeave();
        $otherUser = User::factory()->create();
        $otherUser->employeeProfile()->create([
            'organization_id' => $employee->organization_id, 'role' => EmployeeRole::Administrator,
        ]);
        $this->actingAs($employee->user)->post(route('leave-requests.store'), $this->input($type))
            ->assertRedirect(route('dashboard'));
        $leave = $employee->leaveRequests()->sole();
        $entry = $approver->user->notifications()->sole();

        $this->withoutVite()->actingAs($otherUser)->get(route('notifications.index'))
            ->assertInertia(fn (Assert $page) => $page->has('notifications.data', 0)->where('unreadNotifications', 0));
        $this->patch(route('notifications.read', $entry), ['open' => true])->assertNotFound();
        $this->get(route('leave-requests.show', $leave))->assertNotFound();
        $this->assertNull($entry->fresh()->read_at);

        $this->actingAs($approver->user)->get(route('notifications.index'))
            ->assertInertia(fn (Assert $page) => $page->component('notifications/Index', false)
                ->where('unreadNotifications', 1)->where('notifications.data.0.id', $entry->id)
                ->where('notifications.data.0.can_open', true));
        $this->patch(route('notifications.read', $entry), ['open' => true])
            ->assertRedirect(route('leave-requests.show', $leave));
        $readAt = $entry->fresh()->read_at;
        $this->assertNotNull($readAt);
        $this->from(route('notifications.index'))->patch(route('notifications.read', $entry))
            ->assertRedirect(route('notifications.index'));
        $this->assertEquals($readAt, $entry->fresh()->read_at);

        $this->patch(route('approvals.decide', $leave), ['decision' => 'rejected'])
            ->assertRedirect(route('leave-requests.show', $leave));
        $this->actingAs($employee->user)->get(route('notifications.index'))
            ->assertInertia(fn (Assert $page) => $page->where('unreadNotifications', 2)
                ->where('notifications.data', fn ($entries) => collect($entries)->pluck('title')->contains('Leave request rejected')));
    }

    public function test_rollback_leaves_no_notification_or_queued_mail_and_unverified_approvers_only_get_in_app_updates(): void
    {
        config(['queue.default' => 'database']);
        [$employee, $approver, $type] = $this->setupLeave();
        $approver->user->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($employee->user);
        try {
            DB::transaction(function () use ($type): void {
                $this->post(route('leave-requests.store'), $this->input($type))->assertRedirect(route('dashboard'));
                $this->assertDatabaseCount('notifications', 2);
                $this->assertDatabaseCount('jobs', 0);

                throw new RuntimeException('Roll back the test request.');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('Roll back the test request.', $exception->getMessage());
        }

        $this->assertDatabaseCount('leave_requests', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('jobs', 0);

        $this->post(route('leave-requests.store'), $this->input($type))->assertRedirect(route('dashboard'));
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseCount('jobs', 1);
        $leave = $employee->leaveRequests()->sole();
        $assignment = new LeaveRequestNotification($leave->id, LeaveNotificationKind::ApprovalRequested);
        $this->assertFalse($assignment->shouldSend($approver->user, 'mail'));

        $approver->user->markEmailAsVerified();
        $this->assertTrue($assignment->shouldSend($approver->user, 'mail'));
        $this->actingAs($approver->user)->patch(route('approvals.decide', $leave), ['decision' => 'rejected'])
            ->assertRedirect(route('leave-requests.show', $leave));
        $this->assertFalse($assignment->shouldSend($approver->user, 'mail'));
        $this->assertDatabaseCount('jobs', 2);
    }

    /** @return array{EmployeeProfile, EmployeeProfile, LeaveType} */
    private function setupLeave(): array
    {
        $organization = Organization::query()->create(['name' => 'Studio', 'slug' => 'studio', 'timezone' => 'Europe/Warsaw']);
        $employee = $this->employee($organization, EmployeeRole::Employee);
        $approver = $this->employee($organization, EmployeeRole::TeamManager);
        $type = $organization->leaveTypes()->create([
            'name' => 'Annual leave', 'unit' => 'days', 'balance_mode' => 'unlimited', 'approver_profile_id' => $approver->id,
        ]);

        return [$employee, $approver, $type];
    }

    private function employee(Organization $organization, EmployeeRole $role): EmployeeProfile
    {
        return User::factory()->create()->employeeProfile()->create([
            'organization_id' => $organization->id, 'role' => $role,
        ]);
    }

    /** @return array{leave_type_id: int, starts_on: string, ends_on: string} */
    private function input(LeaveType $type): array
    {
        return ['leave_type_id' => $type->id, 'starts_on' => '2026-12-21', 'ends_on' => '2026-12-21'];
    }
}
