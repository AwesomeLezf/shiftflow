<?php

namespace App\Leave\Approval;

use App\Enums\LeaveRequestStatus;
use App\Models\EmployeeProfile;
use App\Models\LeaveApprovalWorkflowVersion;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-import-type Routing from LeaveApprovalWorkflowVersion
 *
 * @phpstan-type Plan array{version: LeaveApprovalWorkflowVersion|null, steps: list<Routing>, first: Collection<int, EmployeeProfile>}
 */
class ApprovalRouting
{
    /** @return Plan */
    public function plan(EmployeeProfile $employee, LeaveType $type): array
    {
        $teamIds = $employee->teams()->where('teams.organization_id', $employee->organization_id)
            ->pluck('teams.id');
        $version = $type->approvalWorkflows()->with('latestVersion')
            ->whereHas('latestVersion', fn (Builder $query) => $query->where('enabled', true))
            ->where(fn (Builder $query) => $query->whereNull('team_id')->orWhereIn('team_id', $teamIds))
            ->where(fn (Builder $query) => $query->whereNull('location_id')->orWhere('location_id', $employee->location_id))
            ->orderByRaw('CASE WHEN team_id IS NOT NULL AND location_id IS NOT NULL THEN 0
                WHEN team_id IS NOT NULL THEN 1 WHEN location_id IS NOT NULL THEN 2 ELSE 3 END')
            ->orderBy('id')->first()?->latestVersion;

        if ($version?->automatic === true) {
            return ['version' => $version, 'steps' => [], 'first' => new Collection];
        }

        if ($version === null) {
            $approver = $type->approver;
            if ($approver?->is_active !== true || $approver->organization_id !== $employee->organization_id) {
                throw ValidationException::withMessages(['leave_type_id' => __('This leave type needs an active approver. Contact your administrator.')]);
            }
            if ($approver->is($employee)) {
                throw ValidationException::withMessages(['leave_type_id' => __('This leave type assigns you as your own approver. Contact your administrator.')]);
            }

            return [
                'version' => null,
                'steps' => [['approver_ids' => [$approver->id], 'substitute_id' => null]],
                'first' => new Collection([$approver]),
            ];
        }

        $first = new Collection;
        foreach ($version->steps as $position => $routing) {
            $assignees = $this->assignees($employee, $routing);
            if ($assignees->isEmpty()) {
                throw ValidationException::withMessages(['leave_type_id' => __('Approval step :step has no available approver. Contact your administrator.', ['step' => $position + 1])]);
            }
            if ($position === 0) {
                $first = $assignees;
            }
        }

        return ['version' => $version, 'steps' => $version->steps, 'first' => $first];
    }

    /**
     * @param  Routing  $routing
     * @return Collection<int, EmployeeProfile>
     */
    public function assignees(EmployeeProfile $employee, array $routing): Collection
    {
        $organization = $employee->organization;
        $today = Date::now($organization->timezone)->toDateString();
        $available = $organization->employeeProfiles()->where('is_active', true)->whereKeyNot($employee->id)
            ->whereDoesntHave('leaveRequests', fn (Builder $leave) => $leave
                ->where('status', LeaveRequestStatus::Approved)->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)
                ->where(fn (Builder $hours) => $hours->whereNull('minutes_per_day')->orWhere('minutes_per_day', '>=', $organization->minutes_per_workday)))
            ->with('user:id,name,email')->orderBy('employee_profiles.id');

        $primaries = (clone $available)->whereKey($routing['approver_ids'])->get();

        return $primaries->isNotEmpty() || $routing['substitute_id'] === null
            ? $primaries
            : $available->whereKey($routing['substitute_id'])->get();
    }

    public function finalize(LeaveRequest $leave, LeaveRequestStatus $status): void
    {
        if ($status === LeaveRequestStatus::Approved) {
            foreach ($leave->reservations as $reservation) {
                $reservation->usage()->create(['amount_hundredths' => $reservation->amount_hundredths]);
            }
        }

        $leave->update(['status' => $status]);
    }
}
