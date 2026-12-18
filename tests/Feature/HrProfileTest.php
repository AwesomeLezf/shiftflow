<?php

namespace Tests\Feature;

use App\Enums\EmployeeRole;
use App\Models\EmployeeProfile;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HrProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_field_permissions_and_history_follow_the_current_employee_and_team_scope(): void
    {
        $org = Organization::query()->create(['name' => 'Studio', 'slug' => 'studio', 'timezone' => 'UTC']);
        $admin = $this->person($org, EmployeeRole::Administrator);
        $manager = $this->person($org, EmployeeRole::TeamManager);
        $employee = $this->person($org, EmployeeRole::Employee);
        $other = $this->person($org, EmployeeRole::Employee);
        $team = $org->teams()->create(['name' => 'Product']);
        $team->members()->attach($manager->id, ['is_manager' => true]);
        $team->members()->attach($employee->id);
        $this->actingAs($admin->user)->post(route('administration.hr-fields.categories.store'), ['name' => 'Training'])->assertRedirect();
        $category = $org->hrFieldCategories()->sole();
        $definition = [
            'name' => 'Skills', 'kind' => 'multi_select', 'options' => ['Vue', 'PHP'],
            'permissions' => ['employee' => 'edit', 'team_manager' => 'read', 'administrator' => 'edit'],
        ];
        $this->post(route('administration.hr-fields.fields.store', $category), $definition)->assertRedirect();
        $field = $category->fields()->sole();
        $private = $category->fields()->create([
            'name' => 'Private note', 'kind' => 'text',
            'permissions' => ['employee' => 'hidden', 'team_manager' => 'hidden', 'administrator' => 'edit'],
        ]);
        $edit = route('hr-profile.fields.update', [$employee, $field]);
        $show = route('hr-profile.show', $employee);
        $history = route('hr-profile.fields.history', [$employee, $field]);

        $this->actingAs($employee->user)->patchJson($edit, ['value' => ['Invalid']])
            ->assertUnprocessable()->assertJsonValidationErrors('value.0');
        $this->patch($edit, ['value' => ['Vue', 'PHP']])->assertRedirect();
        $this->patch($edit, ['value' => ['PHP', 'Vue']])->assertRedirect();
        $this->withoutVite()->get($show)->assertInertia(fn (Assert $page) => $page->has('fields', 1)
            ->where('fields.0.value', ['PHP', 'Vue'])->where('fields.0.permission', 'edit'));
        $this->get(route('hr-profile.fields.history', [$employee, $private]))->assertForbidden();

        $this->actingAs($manager->user)->get($history)->assertInertia(fn (Assert $page) => $page->has('changes.data', 1)
            ->where('changes.data.0.actor', $employee->user->name)->where('changes.data.0.previous', null));
        $this->patchJson($edit, ['value' => ['PHP']])->assertForbidden();
        $this->get(route('hr-profile.show', $other))->assertNotFound();
        $this->actingAs($other->user)->get($history)->assertNotFound();
        $this->actingAs($admin->user)->patch($edit, ['value' => []])->assertRedirect();
        $this->get($history)->assertInertia(fn (Assert $page) => $page->has('changes.data', 2)
            ->where('changes.data.0.current', null)->where('changes.data.0.previous', ['PHP', 'Vue']));
        $this->patchJson(route('administration.hr-fields.fields.update', [$category, $field]), [...$definition, 'kind' => 'text'])
            ->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->patchJson(route('administration.hr-fields.fields.update', [$category, $field]), [...$definition, 'options' => ['PHP']])
            ->assertUnprocessable()->assertJsonValidationErrors('options');
    }

    private function person(Organization $org, EmployeeRole $role): EmployeeProfile
    {
        return User::factory()->create()->employeeProfile()->create(['organization_id' => $org->id, 'role' => $role]);
    }
}
