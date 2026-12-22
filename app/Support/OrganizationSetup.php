<?php

namespace App\Support;

use App\Enums\EmployeeRole;
use App\Enums\LeaveBalanceMode;
use App\Models\LeaveBalance;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;

/**
 * @phpstan-type Progress array{locations: bool, holidays: bool, contractTypes: bool, leaveType: bool, positions: bool, team: bool, people: bool, assignments: bool, approvals: bool}
 * @phpstan-type Checklist array{progress: Progress}
 */
class OrganizationSetup
{
    /** @return Checklist */
    public function checklist(Organization $organization): array
    {
        $profiles = $organization->employeeProfiles();
        $employees = (clone $profiles)->where('is_active', true)->where('role', EmployeeRole::Employee);
        $pools = $organization->leaveTypes()->where('balance_mode', LeaveBalanceMode::Own);
        $holidayCalendar = $organization->holidayCalendar;
        $year = Date::now($organization->timezone)->year;
        $openingBalances = LeaveBalance::query()->where('year', '>=', $year)
            ->whereIn('employee_profile_id', (clone $profiles)->where('is_active', true)->select('employee_profiles.id')->getQuery())
            ->whereIn('leave_type_id', (clone $pools)->select('leave_types.id')->getQuery())
            ->whereHas('openingChanges');
        $configuredPools = (clone $pools)->where(fn (Builder $query) => $query
            ->whereHas('policies.latestVersion', fn (Builder $version) => $version->where('annual_hundredths', '>', 0))
            ->orWhereIn('leave_types.id', $openingBalances->select('leave_type_id')->getQuery()));

        return [
            'progress' => [
                'locations' => $organization->locations()->exists(),
                'holidays' => ($holidayCalendar->polish_holidays_imported ?? false)
                    || ($holidayCalendar?->holidays()->exists() ?? false)
                    || ($holidayCalendar?->recurringHolidays()->exists() ?? false),
                'contractTypes' => $organization->contractTypes()->exists(),
                'leaveType' => (clone $configuredPools)->exists(),
                'positions' => $organization->positions()->exists(),
                'team' => $organization->teams()->exists(),
                'people' => $employees->exists() && (clone $profiles)->where('is_active', true)
                    ->where('role', EmployeeRole::TeamManager)->exists(),
                'assignments' => $organization->teams()
                    ->whereHas('managers', fn (Builder $query) => $query->where('employee_profiles.organization_id', $organization->id))
                    ->whereHas('members', fn (Builder $query) => $query
                        ->where('employee_profiles.organization_id', $organization->id)
                        ->where('employee_profiles.is_active', true)->where('employee_profiles.role', EmployeeRole::Employee))
                    ->exists(),
                'approvals' => (clone $configuredPools)
                    ->where(fn (Builder $query) => $query
                        ->whereHas('approver', fn (Builder $approver) => $approver
                            ->where('organization_id', $organization->id)->where('is_active', true))
                        ->orWhereHas('approvalWorkflows.latestVersion', fn (Builder $version) => $version
                            ->where('enabled', true)->where('automatic', false)))
                    ->exists(),
            ],
        ];
    }

    /** @param Checklist $checklist */
    public function complete(array $checklist): bool
    {
        $required = $checklist['progress'];
        unset($required['team'], $required['assignments']);

        return ! in_array(false, $required, true);
    }

    public function needsGuide(Organization $organization): bool
    {
        return ! $this->complete($this->checklist($organization));
    }
}
