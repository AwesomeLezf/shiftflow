<?php

namespace App\Http\Controllers\Administration;

use App\Models\Organization;
use App\Support\OrganizationAdminWrite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ApprovalWorkflowController
{
    public function store(Request $request, int $leaveType): RedirectResponse
    {
        OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($request, $leaveType): void {
            $type = $organization->leaveTypes()->findOrFail($leaveType);
            $employee = fn () => Rule::exists('employee_profiles', 'id')->where('organization_id', $organization->id)->where('is_active', true);
            $data = $request->validate([
                'team_id' => ['nullable', 'integer', Rule::exists('teams', 'id')->where('organization_id', $organization->id)],
                'location_id' => ['nullable', 'integer', Rule::exists('locations', 'id')->where('organization_id', $organization->id)],
                'automatic' => ['required', 'boolean'],
                'enabled' => ['required', 'boolean'],
                'steps' => ['exclude_if:enabled,false', 'exclude_if:automatic,true', 'required', 'array', 'list', 'min:1', 'max:8'],
                'steps.*' => ['array:approver_ids,substitute_id'],
                'steps.*.approver_ids' => ['required_with:steps', 'array', 'list', 'min:1', 'max:15'],
                'steps.*.approver_ids.*' => ['required', 'integer', $employee()],
                'steps.*.substitute_id' => ['nullable', 'integer', $employee()],
            ]);

            $steps = [];
            foreach ($data['steps'] ?? [] as $index => $step) {
                $approverIds = array_values(array_unique(array_map('intval', $step['approver_ids'])));
                $substitute = isset($step['substitute_id']) ? (int) $step['substitute_id'] : null;
                if (in_array($substitute, $approverIds, true)) {
                    throw ValidationException::withMessages([
                        "steps.$index.substitute_id" => __('Choose a substitute outside the primary approver group.'),
                    ]);
                }
                $steps[] = ['approver_ids' => $approverIds, 'substitute_id' => $substitute];
            }

            $team = isset($data['team_id']) ? (int) $data['team_id'] : null;
            $location = isset($data['location_id']) ? (int) $data['location_id'] : null;
            $workflow = $type->approvalWorkflows()->firstOrCreate(
                ['scope_key' => ($team ?? 0).':'.($location ?? 0)],
                ['team_id' => $team, 'location_id' => $location],
            );
            $previous = $workflow->latestVersion;
            if (! $data['enabled'] && $previous === null) {
                throw ValidationException::withMessages(['enabled' => __('Save the workflow before disabling it.')]);
            }

            $workflow->versions()->create([
                'number' => ((int) $workflow->versions()->max('number')) + 1,
                'automatic' => $data['enabled'] ? (bool) $data['automatic'] : $previous->automatic,
                'enabled' => (bool) $data['enabled'],
                'steps' => $data['enabled'] ? $steps : $previous->steps,
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Approval workflow version saved.')]);

        return to_route('administration.approval-workflows.index');
    }
}
