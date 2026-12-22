<?php

namespace Tests\Feature\Leave;

use App\Enums\EmployeeRole;
use App\Leave\Requests\WorkingCalendar;
use App\Models\EmployeeProfile;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HolidayCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_recurring_import_needs_no_year_and_keeps_saved_dates(): void
    {
        $organization = $this->organization('studio');
        $admin = $this->profile($organization, EmployeeRole::Administrator);
        $this->actingAs($admin->user)->withoutVite();
        $url = route('administration.holiday-calendars.index');
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('calendarId', null));
        $this->post(route('administration.holiday-calendars.store'), ['name' => 'Poland'])->assertRedirect();
        $calendar = $organization->holidayCalendars()->sole();

        $manualUrl = route('administration.holiday-calendars.days.store', $calendar);
        $manual = ['date' => '2026-12-24', 'name' => 'Company winter break'];
        $this->post($manualUrl, $manual)->assertRedirect();
        $this->postJson($manualUrl, $manual)->assertUnprocessable()->assertJsonValidationErrors('date');

        $this->get($url)->assertInertia(fn (Assert $page) => $page->component('administration/HolidayCalendars', false)
            ->where('polishHolidaysImported', false)->has('polishHolidayRules', 14)
            ->where('polishHolidayRules.0.monthDay', '01-01')
            ->where('polishHolidayRules.10.monthDay', null));

        $importUrl = route('administration.holiday-calendars.import', $calendar);
        $this->post($importUrl)->assertRedirect();
        $this->post($importUrl)->assertRedirect();
        $this->assertDatabaseCount('holidays', 1);
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('polishHolidaysImported', true)->has('holidays', 1));

        $calendar->refresh();
        $days = $calendar->holidaysBetween(CarbonImmutable::parse('2026-12-24'), CarbonImmutable::parse('2027-12-31'));
        $this->assertSame('Company winter break', $days['2026-12-24']);
        $this->assertSame("New Year's Day", $days['2027-01-01']);
        $this->assertSame('Corpus Christi', $days['2027-05-27']);
        $this->assertSame('Easter Sunday', $calendar->holidaysBetween(
            CarbonImmutable::parse('2040-04-01'), CarbonImmutable::parse('2040-04-01'),
        )['2040-04-01']);
    }

    public function test_manual_days_can_repeat_annually_without_a_year(): void
    {
        $organization = $this->organization('studio');
        $admin = $this->profile($organization, EmployeeRole::Administrator);
        $employee = $this->profile($organization);
        $calendar = $organization->holidayCalendars()->create(['name' => 'Company calendar']);
        $store = route('administration.holiday-calendars.days.store', $calendar);
        $annual = ['frequency' => 'annual', 'day' => 15, 'month' => 3, 'name' => 'Company anniversary'];

        $this->actingAs($admin->user)->withoutVite()->post($store, $annual)->assertRedirect();
        $this->postJson($store, $annual)->assertUnprocessable()->assertJsonValidationErrors('day');
        $this->postJson($store, [...$annual, 'day' => 30, 'month' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('day');
        $this->post($store, [...$annual, 'day' => 29, 'month' => 2, 'name' => 'Leap day'])->assertRedirect();
        $this->get(route('administration.holiday-calendars.index'))
            ->assertInertia(fn (Assert $page) => $page->has('recurringHolidays', 2)
                ->where('recurringHolidays.1.monthDay', '03-15'));

        $this->assertSame(
            ['2027-03-15' => 'Company anniversary', '2028-02-29' => 'Leap day', '2028-03-15' => 'Company anniversary'],
            $calendar->holidaysBetween(CarbonImmutable::parse('2027-02-01'), CarbonImmutable::parse('2028-04-01')),
        );
        $start = CarbonImmutable::parse('2027-03-15');
        $end = CarbonImmutable::parse('2027-03-16');
        $this->assertSame(1, WorkingCalendar::forEmployee($employee, $start, $end)->count($start, $end));

        $holiday = $calendar->recurringHolidays()->where('month_day', '03-15')->firstOrFail();
        $this->delete(route('administration.holiday-calendars.recurring-days.destroy', [$calendar, $holiday]))->assertRedirect();
        $this->assertModelMissing($holiday);
    }

    public function test_xml_import_preserves_existing_dates_and_rejects_invalid_files_atomically(): void
    {
        $organization = $this->organization('studio');
        $admin = $this->profile($organization, EmployeeRole::Administrator);
        $employee = $this->profile($organization);
        $calendar = $organization->holidayCalendars()->create(['name' => 'Company calendar']);
        $calendar->holidays()->create(['date' => '2027-01-02', 'name' => 'Original', 'source' => 'manual']);
        $url = route('administration.holiday-calendars.import-xml', $calendar);
        $formUrl = route('administration.holiday-calendars.show-xml-import', $calendar);
        $xml = '<holidays><holiday date="2027-01-02" name="Replacement"/><holiday date="2028-02-29" name="Company &amp; team day"/></holidays>';
        $file = fn (string $content) => ['file' => UploadedFile::fake()->createWithContent('holidays.xml', $content)];

        $this->actingAs($employee->user)->post($url, $file($xml))->assertForbidden();
        $this->get($formUrl)->assertForbidden();
        $this->actingAs($admin->user)->withoutVite()->get($formUrl)
            ->assertInertia(fn (Assert $page) => $page->component('administration/HolidayXmlImport', false)
                ->where('calendarId', $calendar->id));
        $this->from($formUrl)->post($url, $file('<holidays/>'))->assertRedirect($formUrl)->assertSessionHasErrors('file');
        $this->post($url, $file($xml))->assertRedirect(route('administration.holiday-calendars.index', ['calendar' => $calendar->id]));
        $this->post($url, $file($xml))->assertRedirect();
        $this->postJson($url, $file('<holidays><holiday date="2029-01-03" name="Valid"/><holiday date="2029-02-29" name="Invalid"/></holidays>'))
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson($url, $file('<holidays><holiday date="2030-01-01" name="First"/><holiday date="2030-01-01" name="Duplicate"/></holidays>'))
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson($url, $file('<!DOCTYPE holidays><holidays><holiday date="2030-01-01" name="Invalid"/></holidays>'))
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertDatabaseCount('holidays', 2);
        $this->assertDatabaseHas('holidays', ['date' => '2027-01-02', 'source' => 'manual', 'name' => 'Original']);
        $this->assertDatabaseHas('holidays', ['date' => '2028-02-29', 'source' => 'xml', 'name' => 'Company & team day']);
    }

    public function test_migration_preserves_previously_imported_dates_and_exceptions(): void
    {
        $migration = require database_path('migrations/2026_12_18_160000_enable_recurring_polish_holidays.php');
        $migration->down();

        $organization = $this->organization('studio');
        $calendar = $organization->holidayCalendars()->create(['name' => 'Company calendar']);
        $calendar->forceFill(['polish_holidays_imported' => true])->save();
        $calendar->holidays()->create(['date' => '2026-12-24', 'name' => 'Christmas Eve', 'source' => 'poland']);

        $migration->up();

        $calendar->refresh();
        $this->assertSame(2035, $calendar->polish_holidays_stored_through);
        $days = $calendar->holidaysBetween(CarbonImmutable::parse('2026-12-24'), CarbonImmutable::parse('2026-12-26'));
        $this->assertSame(['2026-12-24' => 'Christmas Eve'], $days);
        $days = $calendar->holidaysBetween(CarbonImmutable::parse('2036-01-01'), CarbonImmutable::parse('2036-01-01'));
        $this->assertSame(['2036-01-01' => "New Year's Day"], $days);
    }

    public function test_an_organization_can_only_manage_one_calendar(): void
    {
        $organization = $this->organization('studio');
        $admin = $this->profile($organization, EmployeeRole::Administrator);
        $employee = $this->profile($organization);
        $local = $organization->holidayCalendars()->create(['name' => 'Company calendar']);
        $legacy = $organization->holidayCalendars()->create(['name' => 'Archived calendar']);
        $foreign = $this->organization('outside')->holidayCalendars()->create(['name' => 'Foreign']);
        $foreignDay = $foreign->holidays()->create(['date' => '2026-12-24', 'name' => 'Foreign day', 'source' => 'manual']);

        $url = route('administration.holiday-calendars.index');
        $this->actingAs($employee->user)->get($url)->assertForbidden();
        $this->actingAs($admin->user)->withoutVite()->get($url)
            ->assertInertia(fn (Assert $page) => $page->where('calendarId', $local->id)->where('hasLegacyCalendars', true));
        $this->postJson(route('administration.holiday-calendars.store'), ['name' => 'Another calendar'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->get(route('administration.holiday-calendars.index', ['calendar' => $foreign->id]))->assertNotFound();
        $this->get(route('administration.holiday-calendars.show-xml-import', $foreign))->assertNotFound();
        $this->get(route('administration.holiday-calendars.show-xml-import', $legacy))->assertNotFound();
        $this->postJson(route('administration.holiday-calendars.import', $foreign), ['year' => 2026])->assertNotFound();
        $this->postJson(route('administration.holiday-calendars.import', $legacy), ['year' => 2026])->assertNotFound();
        $this->deleteJson(route('administration.holiday-calendars.days.destroy', [$local, $foreignDay]))->assertNotFound();
        $this->assertModelExists($legacy);
    }

    public function test_requests_use_the_company_calendar_and_keep_existing_deductions(): void
    {
        $organization = $this->organization('studio');
        $admin = $this->profile($organization, EmployeeRole::Administrator);
        $employee = $this->profile($organization);
        $calendar = $organization->holidayCalendars()->create(['name' => 'Company calendar']);
        $legacy = $organization->holidayCalendars()->create(['name' => 'Old calendar']);
        $legacy->holidays()->create(['date' => '2026-12-28', 'name' => 'Old closure', 'source' => 'manual']);
        $location = $organization->locations()->create(['name' => 'Warsaw', 'timezone' => 'Europe/Warsaw']);
        $location->forceFill(['holiday_calendar_id' => $legacy->id])->save();
        $employee->forceFill(['location_id' => $location->id, 'holiday_calendar_id' => $legacy->id])->save();

        foreach (['2026-12-24', '2026-12-25', '2026-12-26'] as $date) {
            $calendar->holidays()->create(['date' => $date, 'name' => 'Christmas', 'source' => 'manual']);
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

        $day = $calendar->holidays()->create(['date' => '2027-01-01', 'name' => 'New Year', 'source' => 'manual']);
        $crossYear = [...$data, 'starts_on' => '2026-12-31', 'ends_on' => '2027-01-04'];
        $this->postJson($preview, $crossYear)->assertOk()->assertJsonPath('working_days', 2)
            ->assertJsonPath('periods.0.amount_hundredths', 100)->assertJsonPath('periods.1.amount_hundredths', 100);
        $this->post(route('leave-requests.store'), $crossYear)->assertRedirect(route('dashboard'));

        $this->actingAs($admin->user)->delete(route('administration.holiday-calendars.days.destroy', [$calendar, $day]))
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
