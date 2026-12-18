<?php

namespace App\Http\Controllers;

use App\Models\EmployeeProfile;
use App\Models\HrField;
use App\Models\HrFieldChange;
use App\Models\Organization;
use App\People\HrFieldAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HrProfileController
{
    public function show(Request $request, int $employee, HrFieldAccess $access): Response
    {
        [$viewer, $subject, $contexts] = $this->profiles($request, $employee, $access);
        $fields = $this->fields($viewer->organization_id)->with('category:id,name')->orderBy('name')->get()
            ->filter(fn (HrField $field) => $access->permission($field, $contexts) !== 'hidden');
        $fields->load(['values' => fn ($relation) => $relation->where('employee_profile_id', $subject->id)]);

        return Inertia::render('people/HrProfile', [
            'person' => ['id' => $subject->id, 'name' => $subject->user->name],
            'fields' => $fields->map(fn (HrField $field) => [
                'id' => $field->id, 'name' => $field->name, 'kind' => $field->kind, 'category' => $field->category->name,
                'options' => $field->options ?? [], 'value' => $field->values->first()->payload['value'] ?? null,
                'permission' => $access->permission($field, $contexts),
            ])->values(),
        ]);
    }

    public function update(Request $request, int $employee, int $field, HrFieldAccess $access): RedirectResponse
    {
        $actor = $request->user();
        DB::transaction(function () use ($request, $employee, $field, $access, $actor): void {
            $organizationId = $actor->employeeProfile?->organization_id;
            abort_if($organizationId === null, 403);
            Organization::query()->lockForUpdate()->findOrFail($organizationId);
            $actor->unsetRelation('employeeProfile');
            [$viewer, $subject, $contexts] = $this->profiles($request, $employee, $access);
            $definition = $this->fields($viewer->organization_id)->findOrFail($field);
            abort_unless($access->permission($definition, $contexts) === 'edit', 403);

            $options = $definition->options ?? [];
            $data = $request->validate(match ($definition->kind) {
                'text' => ['value' => ['present', 'nullable', 'string', 'max:255']],
                'long_text' => ['value' => ['present', 'nullable', 'string', 'max:4000']],
                'date' => ['value' => ['present', 'nullable', 'date_format:Y-m-d']],
                'single_select' => ['value' => ['present', 'nullable', 'string', Rule::in($options)]],
                'multi_select' => [
                    'value' => ['present', 'nullable', 'array', 'list', 'max:50'],
                    'value.*' => ['required', 'string', 'distinct', Rule::in($options)],
                ],
                default => abort(404),
            });
            $value = $data['value'];
            if (is_array($value)) {
                sort($value, SORT_STRING);
            }
            $payload = $value === null || $value === [] ? null : ['value' => $value];
            $record = $definition->values()->firstOrNew(['employee_profile_id' => $subject->id]);
            $previous = $record->payload;
            if ($previous === $payload) {
                return;
            }

            $record->fill(['payload' => $payload])->save();
            $record->changes()->create(['actor_user_id' => $actor->id, 'previous' => $previous, 'current' => $payload]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('HR field saved.')]);

        return to_route('hr-profile.show', $employee);
    }

    public function history(Request $request, int $employee, int $field, HrFieldAccess $access): Response
    {
        [$viewer, $subject, $contexts] = $this->profiles($request, $employee, $access);
        $definition = $this->fields($viewer->organization_id)->findOrFail($field);
        abort_if($access->permission($definition, $contexts) === 'hidden', 403);
        $value = $definition->values()->where('employee_profile_id', $subject->id)->first();

        return Inertia::render('people/HrFieldHistory', [
            'person' => ['id' => $subject->id, 'name' => $subject->user->name],
            'fieldName' => $definition->name,
            'changes' => $value?->changes()->with('actor:id,name')->latest('id')->paginate(20)
                ->through(fn (HrFieldChange $change) => [
                    'id' => $change->id, 'at' => $change->created_at, 'actor' => $change->actor->name ?? null,
                    'previous' => $change->previous['value'] ?? null, 'current' => $change->current['value'] ?? null,
                ]),
        ]);
    }

    /** @return array{EmployeeProfile, EmployeeProfile, list<string>} */
    private function profiles(Request $request, int $employee, HrFieldAccess $access): array
    {
        $viewer = $request->user()->employeeProfile;
        abort_unless($viewer?->is_active === true, 403);
        $subject = $viewer->organization->employeeProfiles()->whereKey($employee)->firstOrFail();
        $contexts = $access->contexts($viewer, $subject);
        abort_if($contexts === [], 404);

        return [$viewer, $subject, $contexts];
    }

    /** @return Builder<HrField> */
    private function fields(int $organizationId): Builder
    {
        return HrField::query()->whereHas('category', fn (Builder $query) => $query->where('organization_id', $organizationId));
    }
}
