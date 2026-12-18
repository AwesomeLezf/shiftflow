<?php

namespace Tests\Feature;

use App\Enums\EmployeeRole;
use App\Models\EmployeeProfile;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PeopleDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_directory_filters_and_shows_only_work_contact_data_in_the_organization(): void
    {
        $org = $this->organization('studio');
        $viewer = $this->person($org, 'Lee');
        $colleague = $this->person($org, 'Jamie');
        $manager = $this->person($org, 'Morgan', EmployeeRole::TeamManager);
        $inactive = $this->person($org, 'Jamie Inactive');
        $inactive->update(['is_active' => false]);
        $outside = $this->person($this->organization('outside'), 'Jamie Outside', EmployeeRole::TeamManager);

        $position = $org->positions()->create(['name' => 'Engineer']);
        $colleague->update(['position_id' => $position->id, 'hired_on' => '2025-01-01', 'work_email' => 'jamie.work@example.com']);
        $team = $org->teams()->create(['name' => 'Engineering']);
        $team->members()->attach($colleague->id);
        $team->members()->attach([$manager->id, $outside->id], ['is_manager' => true]);
        $outsideTeam = $outside->organization->teams()->create(['name' => 'Outside team']);
        $outsideTeam->members()->attach($colleague->id);

        $this->actingAs($viewer->user)->withoutVite()
            ->get(route('people.index', ['search' => 'jamie', 'team' => $team->id]))
            ->assertInertia(fn (Assert $page) => $page->component('people/Directory', false)
                ->has('people.data', 1)->where('people.data.0.name', 'Jamie')->missing('people.data.0.work_email')
                ->where('people.data.0.teams', ['Engineering']));
        $this->get(route('people.show', $colleague))->assertInertia(fn (Assert $page) => $page
            ->where('person.work_email', 'jamie.work@example.com')->where('person.position', 'Engineer')
            ->has('person.team_contacts', 1)->has('person.team_contacts.0.managers', 1)
            ->where('person.team_contacts.0.managers.0.name', 'Morgan')
            ->missing('person.user')->missing('person.hired_on')->missing('person.organization_id'));
        $this->get(route('people.show', $inactive))->assertNotFound();
        $this->get(route('people.show', $outside))->assertNotFound();
        $this->get(route('people.index', ['team' => $outsideTeam->id]))->assertNotFound();
        $this->actingAs($inactive->user)->get(route('people.index'))->assertForbidden();
    }

    private function organization(string $name): Organization
    {
        return Organization::query()->create(['name' => $name, 'slug' => $name, 'timezone' => 'Europe/Warsaw']);
    }

    private function person(Organization $organization, string $name, EmployeeRole $role = EmployeeRole::Employee): EmployeeProfile
    {
        return User::factory()->create(['name' => $name])->employeeProfile()->create([
            'organization_id' => $organization->id, 'role' => $role,
        ]);
    }
}
