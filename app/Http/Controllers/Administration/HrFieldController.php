<?php

namespace App\Http\Controllers\Administration;

use App\Enums\EmployeeRole;
use App\Models\HrField;
use App\Models\Organization;
use App\Support\OrganizationAdminWrite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class HrFieldController
{
    public function index(Request $request): Response
    {
        $organization = $request->user()->employeeProfile->organization;

        return Inertia::render('administration/HrFields', [
            'categories' => $organization->hrFieldCategories()->orderBy('name')->with('fields')->get(),
            'kinds' => HrField::KINDS,
        ]);
    }

    public function category(Request $request, ?int $category = null): RedirectResponse
    {
        OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($request, $category): void {
            $record = $category === null ? $organization->hrFieldCategories()->make() : $organization->hrFieldCategories()->findOrFail($category);
            $record->fill($request->validate([
                'name' => ['required', 'string', 'max:120', Rule::unique('hr_field_categories')->where('organization_id', $organization->id)->ignoreModel($record)],
            ]))->save();
        });

        return $this->saved();
    }

    public function field(Request $request, int $category, ?int $field = null): RedirectResponse
    {
        OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($request, $category, $field): void {
            $group = $organization->hrFieldCategories()->findOrFail($category);
            $record = $field === null ? $group->fields()->make() : $group->fields()->findOrFail($field);
            $roles = array_column(EmployeeRole::cases(), 'value');
            $rules = [
                'name' => ['required', 'string', 'max:120', Rule::unique('hr_fields')->where('hr_field_category_id', $group->id)->ignoreModel($record)],
                'kind' => ['required', Rule::in(HrField::KINDS)],
                'options' => ['nullable', 'array', 'list', 'max:50'],
                'options.*' => ['required', 'string', 'max:120', 'distinct'],
                'permissions' => ['required', 'array:'.implode(',', $roles)],
            ];
            foreach ($roles as $role) {
                $rules['permissions.'.$role] = ['required', Rule::in(['hidden', 'read', 'edit'])];
            }

            $data = $request->validate($rules);
            $options = in_array($data['kind'], ['single_select', 'multi_select'], true) ? ($data['options'] ?? []) : null;
            if ($options === []) {
                throw ValidationException::withMessages(['options' => __('Add at least one choice.')]);
            }
            if ($record->exists && $record->values()->exists()) {
                if ($record->kind !== $data['kind']) {
                    throw ValidationException::withMessages(['kind' => __('Keep the field type once values have been saved.')]);
                }
                if (array_diff($record->options ?? [], $options ?? []) !== []) {
                    throw ValidationException::withMessages(['options' => __('Keep existing choices once values have been saved.')]);
                }
            }

            $record->fill([...$data, 'options' => $options])->save();
        });

        return $this->saved();
    }

    private function saved(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('HR configuration saved.')]);

        return to_route('administration.hr-fields.index');
    }
}
