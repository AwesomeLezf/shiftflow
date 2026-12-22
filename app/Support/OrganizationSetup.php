<?php

namespace App\Support;

use App\Enums\EmployeeRole;
use App\Enums\LeaveBalanceMode;
use App\Enums\LeaveRequestStatus;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;

/**
 * @phpstan-type Progress array{team: bool, people: bool, assignments: bool, holidays: bool, leaveType: bool, approvals: bool, balances: bool, trial: bool}
 * @phpstan-type Checklist array{progress: Progress, balanceRequired: bool, year: int}
 */
class OrganizationSetup
{
    /** @return Checklist */
    public function checklist(Organization $organization, ?bool $trial = null): array
    {
        $profiles = $organization->employeeProfiles();
        $employees = (clone $profiles)->where('is_active', true)->where('role', EmployeeRole::Employee);
        $types = $organization->leaveTypes();
        $holidayCalendar = $organization->holidayCalendar;
        $year = Date::now($organization->timezone)->year;

        return [
            'progress' => [
                'team' => $organization->teams()->exists(),
                'people' => $employees->exists() && (clone $profiles)->where('is_active', true)
                    ->where('role', EmployeeRole::TeamManager)->exists(),
                'assignments' => $organization->teams()
                    ->whereHas('managers', fn (Builder $query) => $query->where('employee_profiles.organization_id', $organization->id))
                    ->whereHas('members', fn (Builder $query) => $query
                        ->where('employee_profiles.organization_id', $organization->id)
                        ->where('employee_profiles.is_active', true)->where('employee_profiles.role', EmployeeRole::Employee))
                    ->exists(),
                'holidays' => ($holidayCalendar->polish_holidays_imported ?? false)
                    || ($holidayCalendar?->holidays()->exists() ?? false)
                    || ($holidayCalendar?->recurringHolidays()->exists() ?? false),
                'leaveType' => $types->exists(),
                'approvals' => (clone $types)->where(fn (Builder $query) => $query
                    ->whereHas('approver', fn (Builder $approver) => $approver
                        ->where('organization_id', $organization->id)->where('is_active', true))
                    ->orWhereHas('approvalWorkflows.latestVersion', fn (Builder $version) => $version->where('enabled', true)))
                    ->exists(),
                'balances' => LeaveBalance::query()->where('year', '>=', $year)
                    ->whereIn('employee_profile_id', (clone $employees)->select('employee_profiles.id')->getQuery())
                    ->whereIn('leave_type_id', (clone $types)->select('leave_types.id')->getQuery())->exists(),
                'trial' => $trial ?? $this->hasTrial($organization),
            ],
            'balanceRequired' => (clone $types)->where('balance_mode', LeaveBalanceMode::Own)->exists(),
            'year' => $year,
        ];
    }

    /** @param Checklist $checklist */
    public function complete(array $checklist): bool
    {
        $required = $checklist['progress'];
        unset($required['holidays']);
        if (! $checklist['balanceRequired']) {
            unset($required['balances']);
        }

        return ! in_array(false, $required, true);
    }

    public function needsGuide(Organization $organization): bool
    {
        return ! $this->hasTrial($organization) || ! $this->complete($this->checklist($organization, trial: true));
    }

    private function hasTrial(Organization $organization): bool
    {
        return LeaveRequest::query()->inOrganization($organization->id)
            ->whereHas('employee', fn (Builder $employee) => $employee->where('is_active', true)->where('role', EmployeeRole::Employee))
            ->whereIn('status', [LeaveRequestStatus::Approved, LeaveRequestStatus::Rejected])->exists();
    }
}
