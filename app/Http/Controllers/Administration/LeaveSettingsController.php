<?php

namespace App\Http\Controllers\Administration;

use App\Models\Organization;
use App\Support\OrganizationAdminWrite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LeaveSettingsController
{
    public function workflows(Request $request): Response
    {
        $organization = $request->user()->employeeProfile->organization;

        return Inertia::render('administration/ApprovalWorkflows', [
            'leaveTypes' => $organization->leaveTypes()->orderBy('name')
                ->with('approver:id,user_id,is_active', 'approver.user:id,name', 'approvalWorkflows.latestVersion')
                ->get(['id', 'name', 'approver_profile_id']),
            'teams' => $organization->teams()->orderBy('name')->get(['id', 'name']),
            'locations' => $organization->locations()->orderBy('name')->get(['id', 'name']),
            'employees' => $organization->employeeProfiles()->where('is_active', true)
                ->with('user:id,name,email')->get(['id', 'user_id']),
        ]);
    }

    public function updateWorkflow(Request $request, int $leaveType): RedirectResponse
    {
        OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($request, $leaveType): void {
            $type = $organization->leaveTypes()->findOrFail($leaveType);
            $type->update($request->validate([
                'approver_profile_id' => ['present', 'nullable', 'integer', Rule::exists('employee_profiles', 'id')
                    ->where('organization_id', $organization->id)->where('is_active', true)],
            ]));
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Approval workflow saved.')]);

        return to_route('administration.approval-workflows.index');
    }

    public function calendar(Request $request): Response
    {
        $organization = $request->user()->employeeProfile->organization;

        return Inertia::render('administration/WorkingCalendar', [
            'calendar' => $organization->only(['working_days', 'minutes_per_workday']),
        ]);
    }

    public function updateCalendar(Request $request): RedirectResponse
    {
        OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($request): void {
            $calendar = $request->validate([
                'working_days' => ['required', 'array', 'min:1', 'max:7'],
                'working_days.*' => ['required', 'integer', 'between:1,7', 'distinct'],
                'minutes_per_workday' => ['required', 'integer', 'between:1,1440'],
            ]);

            $workingDays = array_map('intval', $calendar['working_days']);
            sort($workingDays);
            $organization->update([...$calendar, 'working_days' => $workingDays]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Working calendar saved.')]);

        return to_route('administration.working-calendar.show');
    }
}
