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
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeamCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_limits_people_and_details_to_the_viewers_scope(): void
    {
        $organization = $this->organization('studio');
        $other = $this->organization('outside');
        $viewer = $this->profile($organization, 'Lee');
        $manager = $this->profile($organization, 'Morgan', EmployeeRole::TeamManager);
        $admin = $this->profile($organization, 'Ada', EmployeeRole::Administrator);
        $teammate = $this->profile($organization, 'Sam');
        $distant = $this->profile($organization, 'Kim');
        $foreign = $this->profile($other, 'Alex');
        $team = $organization->teams()->create(['name' => 'Product']);
        $sideTeam = $organization->teams()->create(['name' => 'Design']);
        $foreignTeam = $other->teams()->create(['name' => 'Foreign']);
        $team->members()->attach([$viewer->id, $teammate->id]);
        $team->members()->attach($manager->id, ['is_manager' => true]);
        $sideTeam->members()->attach([$manager->id, $distant->id]);
        $foreignTeam->members()->attach($foreign->id);

        $private = $this->leaveType($organization, $manager, 'Sensitive type');
        $shared = $this->leaveType($organization, $manager, 'Annual leave', true);
        $foreignType = $this->leaveType($other, $foreign, 'Foreign leave');
        $privateLeave = $this->record($teammate, $private, '2026-12-21', LeaveRequestStatus::Approved, $viewer);
        $this->record($teammate, $shared, '2026-12-22', LeaveRequestStatus::Approved);
        $pending = $this->record($teammate, $private, '2026-12-23', LeaveRequestStatus::Pending);
        $this->record($teammate, $shared, '2026-12-24', LeaveRequestStatus::Rejected);
        $this->record($distant, $shared, '2026-12-21', LeaveRequestStatus::Approved);
        $this->record($foreign, $foreignType, '2026-12-21', LeaveRequestStatus::Approved);
        foreach ([$privateLeave, $pending] as $request) {
            $request->approvalStep()->create([
                'approver_profile_id' => $manager->id, 'status' => $request->status, 'comment' => 'Private note',
            ]);
        }

        $this->actingAs($viewer->user)->withoutVite()->get(route('team-calendar.show'))
            ->assertInertia(fn (Assert $page) => $page->component('leave/TeamCalendar', false)->has('teams', 1));
        $this->getJson($this->eventsUrl())->assertOk()->assertJsonCount(3, 'people')->assertJsonCount(2, 'events')
            ->assertJsonPath('events.0.employee', 'Sam')->assertJsonPath('events.0.kind', 'approved')
            ->assertJsonPath('events.0.leave_type', null)->assertJsonPath('events.0.leave_type_id', null)
            ->assertJsonPath('events.0.substitute', null)->assertJsonPath('events.1.leave_type', 'Annual leave')
            ->assertDontSee('Sensitive type')->assertDontSee('Private note');
        $this->getJson($this->eventsUrl(['team' => $foreignTeam->id]))->assertNotFound();
        $this->getJson($this->eventsUrl(['employee' => $distant->id]))->assertNotFound();
        $this->getJson($this->eventsUrl(['end' => '2027-03-01']))->assertUnprocessable()->assertJsonValidationErrors('end');

        $this->actingAs($manager->user)->getJson($this->eventsUrl())->assertOk()->assertJsonCount(3, 'events')
            ->assertJsonPath('events.0.leave_type', 'Sensitive type')->assertJsonPath('events.0.substitute', 'Lee')
            ->assertJsonPath('events.2.kind', 'pending')->assertDontSee('Private note');
        $this->getJson($this->eventsUrl(['team' => $sideTeam->id]))->assertNotFound();

        $this->actingAs($admin->user)->getJson($this->eventsUrl())->assertOk()
            ->assertJsonCount(5, 'people')->assertJsonCount(3, 'events')->assertDontSee('Foreign leave');
        $this->getJson($this->eventsUrl(['employee' => $foreign->id]))->assertNotFound();

        $viewer->update(['is_active' => false]);
        $this->actingAs($viewer->user->fresh())->getJson($this->eventsUrl())->assertForbidden();
    }

    public function test_availability_uses_workdays_approved_leave_and_company_holidays(): void
    {
        $organization = $this->organization('studio');
        $viewer = $this->profile($organization, 'Ada', EmployeeRole::Administrator);
        $employee = $this->profile($organization, 'Sam');
        $calendar = $organization->holidayCalendars()->create(['name' => 'Local']);
        $calendar->holidays()->create(['date' => '2026-12-25', 'name' => 'Office closure', 'source' => 'manual']);
        $location = $organization->locations()->create([
            'name' => 'Warsaw', 'timezone' => 'Europe/Warsaw',
        ]);
        $employee->update(['location_id' => $location->id]);
        $days = $this->leaveType($organization, $viewer, 'Annual leave');
        $hours = $this->leaveType($organization, $viewer, 'Hourly leave', unit: 'hours');
        $this->record($employee, $days, '2026-12-24', LeaveRequestStatus::Approved)
            ->update(['ends_on' => '2026-12-28']);
        $this->record($employee, $hours, '2026-12-29', LeaveRequestStatus::Approved)
            ->update(['minutes_per_day' => 120]);
        $this->record($viewer, $days, '2026-12-28', LeaveRequestStatus::Pending);

        $this->actingAs($viewer->user)->getJson($this->eventsUrl(['start' => '2026-12-24', 'end' => '2026-12-30']))
            ->assertOk()->assertJsonCount(5, 'events')
            ->assertJsonFragment(['start' => '2026-12-24', 'end' => '2026-12-25', 'employee' => 'Sam'])
            ->assertJsonFragment(['start' => '2026-12-28', 'end' => '2026-12-29', 'employee' => 'Sam'])
            ->assertJsonPath('availability.2026-12-24.away', 1)
            ->assertJsonPath('availability.2026-12-25.off', 2)
            ->assertJsonPath('availability.2026-12-25.available', 0)
            ->assertJsonPath('availability.2026-12-25.working_day', false)
            ->assertJsonPath('availability.2026-12-26.working_day', false)
            ->assertJsonPath('availability.2026-12-26.off', 2)
            ->assertJsonPath('availability.2026-12-28.available', 1)
            ->assertJsonPath('availability.2026-12-29.partial', 1)
            ->assertJsonMissingPath('availability.2026-12-30')
            ->assertJsonFragment(['kind' => 'holiday', 'name' => 'Office closure', 'count' => 2]);
    }

    public function test_optional_substitute_is_validated_when_previewing_and_submitting(): void
    {
        $organization = $this->organization('studio');
        $employee = $this->profile($organization, 'Lee');
        $teammate = $this->profile($organization, 'Sam');
        $approver = $this->profile($organization, 'Ada', EmployeeRole::Administrator);
        $team = $organization->teams()->create(['name' => 'Product']);
        $team->members()->attach([$employee->id, $teammate->id]);
        $type = $this->leaveType($organization, $approver, 'Annual leave');
        $data = ['leave_type_id' => $type->id, 'starts_on' => '2026-12-21', 'ends_on' => '2026-12-21'];

        $this->actingAs($employee->user)->postJson(route('leave-requests.preview'), [...$data, 'substitute_profile_id' => $approver->id])
            ->assertUnprocessable()->assertJsonValidationErrors('substitute_profile_id');
        $this->postJson(route('leave-requests.preview'), [...$data, 'substitute_profile_id' => $teammate->id])->assertOk();
        $team->members()->detach($teammate->id);
        $this->postJson(route('leave-requests.store'), [...$data, 'substitute_profile_id' => $teammate->id])
            ->assertUnprocessable()->assertJsonValidationErrors('substitute_profile_id');
        $team->members()->attach($teammate->id);
        $this->post(route('leave-requests.store'), [...$data, 'substitute_profile_id' => $teammate->id])->assertRedirect(route('dashboard'));
        $leave = $employee->leaveRequests()->sole();
        $this->assertSame($teammate->id, $leave->substitute_profile_id);
        $this->withoutVite()->get(route('leave-requests.show', $leave))
            ->assertInertia(fn (Assert $page) => $page->where('leaveRequest.substitute.user.name', 'Sam'));
    }

    /** @param array<string, int|string> $filters */
    private function eventsUrl(array $filters = []): string
    {
        return route('team-calendar.events', [...['start' => '2026-12-21', 'end' => '2026-12-28'], ...$filters]);
    }

    private function organization(string $name): Organization
    {
        return Organization::query()->create(['name' => $name, 'slug' => $name, 'timezone' => 'Europe/Warsaw']);
    }

    private function profile(Organization $organization, string $name, EmployeeRole $role = EmployeeRole::Employee): EmployeeProfile
    {
        return User::factory()->create(['name' => $name])->employeeProfile()->create([
            'organization_id' => $organization->id, 'role' => $role,
        ]);
    }

    private function leaveType(Organization $organization, EmployeeProfile $approver, string $name, bool $shared = false, string $unit = 'days'): LeaveType
    {
        return $organization->leaveTypes()->create([
            'name' => $name, 'unit' => $unit, 'balance_mode' => 'unlimited', 'approver_profile_id' => $approver->id,
            'show_name_in_team_calendar' => $shared,
        ]);
    }

    private function record(EmployeeProfile $profile, LeaveType $type, string $date, LeaveRequestStatus $status, ?EmployeeProfile $substitute = null): LeaveRequest
    {
        return $profile->leaveRequests()->create([
            'leave_type_id' => $type->id, 'starts_on' => $date, 'ends_on' => $date, 'status' => $status,
            'timezone' => 'Europe/Warsaw', 'unit' => $type->unit, 'working_days' => 1, 'amount_hundredths' => 100,
            'substitute_profile_id' => $substitute?->id,
        ]);
    }
}
