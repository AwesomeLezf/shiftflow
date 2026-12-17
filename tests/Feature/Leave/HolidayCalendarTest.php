<?php

namespace Tests\Feature\Leave;

use App\Enums\EmployeeRole;
use App\Leave\Holidays\PolishPublicHolidays;
use App\Models\EmployeeProfile;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HolidayCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_and_repeated_import_preserve_existing_dates(): void
    {
        $organization = $this->organization('studio');
        $admin = $this->profile($organization, EmployeeRole::Administrator);
        $this->actingAs($admin->user)->withoutVite();
        $url = route('administration.holiday-calendars.index');
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('calendarId', null));
        $this->post(route('administration.holiday-calendars.store'), ['name' => 'Poland'])->assertRedirect();
        $calendar = $organization->holidayCalendars()->sole();

        $manualUrl = route('administration.holiday-calendars.days.store', $calendar);
        $manual = ['year' => 2026, 'date' => '2026-12-24', 'name' => 'Company winter break'];
        $this->post($manualUrl, $manual)->assertRedirect();
        $this->postJson($manualUrl, $manual)->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->postJson($manualUrl, [...$manual, 'date' => '2027-01-02'])
            ->assertUnprocessable()->assertJsonValidationErrors('date');

        $this->get(route('administration.holiday-calendars.index', ['calendar' => $calendar->id, 'year' => 2026, 'preview' => 1]))
            ->assertInertia(fn (Assert $page) => $page->component('administration/HolidayCalendars', false)
                ->has('preview', 14)
                ->where('preview.0.date', '2026-01-01')
                ->where('preview.0.existing', false)
                ->where('preview.11.date', '2026-12-24')
                ->where('preview.11.existing', true));
        $this->assertDatabaseCount('holidays', 1);

        $importUrl = route('administration.holiday-calendars.import', $calendar);
        $this->postJson($importUrl, ['year' => 2024])->assertUnprocessable()->assertJsonValidationErrors('year');
        $this->post($importUrl, ['year' => 2026])->assertRedirect();
        $this->post($importUrl, ['year' => 2026])->assertRedirect();
        $this->assertDatabaseCount('holidays', 14);
        $this->assertDatabaseHas('holidays', ['date' => '2026-12-24', 'source' => 'manual', 'name' => 'Company winter break']);
        $this->assertDatabaseHas('holidays', ['date' => '2026-04-06', 'source' => 'poland', 'name' => 'Easter Monday']);
        $this->assertDatabaseHas('holidays', ['date' => '2026-06-04', 'source' => 'poland', 'name' => 'Corpus Christi']);

        $anotherYear = app(PolishPublicHolidays::class)->forYear(2027);
        $this->assertSame('Pentecost', $anotherYear['2027-05-16']);
        $this->assertSame('Corpus Christi', $anotherYear['2027-05-27']);
    }

    public function test_calendars_and_assignments_are_scoped_to_the_administrator_organization(): void
    {
        $organization = $this->organization('studio');
        $admin = $this->profile($organization, EmployeeRole::Administrator);
        $employee = $this->profile($organization);
        $local = $organization->holidayCalendars()->create(['name' => 'Local']);
        $foreign = $this->organization('outside')->holidayCalendars()->create(['name' => 'Foreign']);
        $foreignDay = $foreign->holidays()->create(['date' => '2026-12-24', 'name' => 'Foreign day', 'source' => 'manual']);

        $this->actingAs($employee->user)->get(route('administration.holiday-calendars.index'))->assertForbidden();
        $this->actingAs($admin->user)
            ->get(route('administration.holiday-calendars.index', ['calendar' => $foreign->id]))->assertNotFound();
        $this->postJson(route('administration.holiday-calendars.import', $foreign), ['year' => 2026])->assertNotFound();
        $this->deleteJson(route('administration.holiday-calendars.days.destroy', [$local, $foreignDay]))->assertNotFound();

        $locationData = ['name' => 'Warsaw', 'timezone' => 'Europe/Warsaw', 'holiday_calendar_id' => $foreign->id];
        $locationUrl = route('administration.catalog.store', 'locations');
        $this->postJson($locationUrl, $locationData)->assertUnprocessable()->assertJsonValidationErrors('holiday_calendar_id');
        $this->assertSame($organization->id, $local->organization_id);
        $this->postJson($locationUrl, [...$locationData, 'holiday_calendar_id' => $local->id])->assertRedirect();
        $location = $organization->locations()->sole();
        $this->assertSame($local->id, $location->holiday_calendar_id);

        $employeeData = [
            'name' => $employee->user->name, 'email' => $employee->user->email, 'role' => 'employee',
            'is_active' => true, 'team_ids' => [], 'holiday_calendar_id' => $foreign->id,
        ];
        $employeeUrl = route('administration.employees.update', $employee);
        $this->patchJson($employeeUrl, $employeeData)->assertUnprocessable()->assertJsonValidationErrors('holiday_calendar_id');
        $this->patch($employeeUrl, [...$employeeData, 'holiday_calendar_id' => $local->id])->assertRedirect();
        $this->assertSame($local->id, $employee->fresh()->holiday_calendar_id);
        $this->patch($employeeUrl, [...$employeeData, 'holiday_calendar_id' => null])->assertRedirect();
        $this->assertNull($employee->fresh()->holiday_calendar_id);
    }

    public function test_requests_exclude_holidays_using_the_employee_override_or_location_calendar(): void
    {
        $organization = $this->organization('studio');
        $admin = $this->profile($organization, EmployeeRole::Administrator);
        $employee = $this->profile($organization);
        $locationCalendar = $organization->holidayCalendars()->create(['name' => 'Warsaw']);
        $individualCalendar = $organization->holidayCalendars()->create(['name' => 'Individual']);
        $location = $organization->locations()->create([
            'name' => 'Warsaw', 'timezone' => 'Europe/Warsaw', 'holiday_calendar_id' => $locationCalendar->id,
        ]);
        $employee->update(['location_id' => $location->id]);
        foreach (['2026-12-24', '2026-12-25', '2026-12-26'] as $date) {
            $locationCalendar->holidays()->create(['date' => $date, 'name' => 'Christmas', 'source' => 'manual']);
        }

        $pool = $organization->leaveTypes()->create([
            'name' => 'Annual leave', 'unit' => 'days', 'balance_mode' => 'own', 'approver_profile_id' => $admin->id,
        ]);
        $balance2026 = $pool->balances()->create(['employee_profile_id' => $employee->id, 'year' => 2026, 'amount_hundredths' => 300]);
        $balance2027 = $pool->balances()->create(['employee_profile_id' => $employee->id, 'year' => 2027, 'amount_hundredths' => 300]);

        $preview = route('leave-requests.preview');
        $data = ['leave_type_id' => $pool->id, 'starts_on' => '2026-12-24', 'ends_on' => '2026-12-28'];
        $this->actingAs($employee->user)->postJson($preview, $data)->assertOk()->assertJsonPath('working_days', 1);
        $this->postJson($preview, [...$data, 'ends_on' => '2026-12-24'])
            ->assertUnprocessable()->assertJsonValidationErrors('ends_on');

        $day = $individualCalendar->holidays()->create(['date' => '2027-01-01', 'name' => 'New Year', 'source' => 'manual']);
        $employee->update(['holiday_calendar_id' => $individualCalendar->id]);
        $this->actingAs($employee->user->fresh())->postJson($preview, $data)->assertOk()->assertJsonPath('working_days', 3);
        $crossYear = [...$data, 'starts_on' => '2026-12-31', 'ends_on' => '2027-01-04'];
        $this->postJson($preview, $crossYear)->assertOk()->assertJsonPath('working_days', 2)
            ->assertJsonPath('periods.0.amount_hundredths', 100)->assertJsonPath('periods.1.amount_hundredths', 100);
        $this->post(route('leave-requests.store'), $crossYear)->assertRedirect(route('dashboard'));

        $this->actingAs($admin->user)->delete(route('administration.holiday-calendars.days.destroy', [$individualCalendar, $day]))
            ->assertRedirect();
        $this->assertModelMissing($day);
        $leave = $employee->leaveRequests()->sole();
        $this->assertSame(2, $leave->working_days);
        $this->assertSame(100, (int) $balance2026->pendingReservations()->sum('amount_hundredths'));
        $this->assertSame(100, (int) $balance2027->pendingReservations()->sum('amount_hundredths'));
    }

    private function organization(string $name): Organization
    {
        return Organization::query()->create(['name' => $name, 'slug' => $name, 'timezone' => 'Europe/Warsaw']);
    }

    private function profile(Organization $organization, EmployeeRole $role = EmployeeRole::Employee): EmployeeProfile
    {
        return User::factory()->create()->employeeProfile()->create([
            'organization_id' => $organization->id, 'role' => $role,
        ]);
    }
}
