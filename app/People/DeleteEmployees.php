<?php

namespace App\People;

use App\Models\EmployeeProfile;
use App\Models\HrFieldChange;
use App\Models\HrFieldValue;
use App\Models\LeaveApprovalStep;
use App\Models\LeaveApprovalWorkflowVersion;
use App\Models\LeaveBalanceEntry;
use App\Models\LeavePolicyCalculation;
use App\Models\LeaveRequest;
use App\Models\OpeningBalanceChange;
use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationAdminWrite;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class DeleteEmployees
{
    /** @param list<int> $ids */
    public function handle(User $actor, array $ids): void
    {
        OrganizationAdminWrite::run($actor, function (Organization $organization) use ($actor, $ids): void {
            $employees = $organization->employeeProfiles()->whereKey($ids)->with('user')->get();
            abort_unless($employees->count() === count($ids), 404);

            if ($employees->contains('user_id', $actor->id)) {
                throw ValidationException::withMessages([
                    'deletion' => __('You cannot delete your own account from the employee list.'),
                ]);
            }

            $workflowApprovers = $this->workflowApprovers($organization);
            $blocked = $employees->filter(fn (EmployeeProfile $employee) => isset($workflowApprovers[$employee->id])
                || $this->hasProtectedRecords($employee));

            if ($blocked->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'deletion' => __('These employees have records or approval assignments. Set them to inactive instead: :names.', [
                        'names' => $blocked->map(fn (EmployeeProfile $employee) => $employee->user->name)->sort()->implode(', '),
                    ]),
                ]);
            }

            foreach ($employees as $employee) {
                Password::deleteToken($employee->user);
                $employee->user->notifications()->delete();
                $employee->user->delete();
            }
        });
    }

    /** @return array<int, true> */
    private function workflowApprovers(Organization $organization): array
    {
        $versions = LeaveApprovalWorkflowVersion::query()
            ->whereIn('leave_approval_workflow_id', function ($query) use ($organization): void {
                $query->select('id')->from('leave_approval_workflows')->whereIn(
                    'leave_type_id', $organization->leaveTypes()->select('leave_types.id')->getQuery(),
                );
            })->cursor();

        $approvers = [];
        foreach ($versions as $version) {
            foreach ($version->steps as $step) {
                foreach ($step['approver_ids'] as $id) {
                    $approvers[$id] = true;
                }
                if ($step['substitute_id'] !== null) {
                    $approvers[$step['substitute_id']] = true;
                }
            }
        }

        return $approvers;
    }

    private function hasProtectedRecords(EmployeeProfile $employee): bool
    {
        $id = $employee->id;
        $userId = $employee->user_id;

        return $employee->leaveRequests()->exists()
            || $employee->leaveBalances()->exists()
            || $employee->organization->leaveTypes()->where('approver_profile_id', $id)->exists()
            || LeaveRequest::query()->where('substitute_profile_id', $id)->orWhere('withdrawn_by_user_id', $userId)->exists()
            || LeaveApprovalStep::query()->assignedTo($id)->orWhere('decided_by_user_id', $userId)
                ->orWhereJsonContains('routing->approver_ids', $id)->orWhereJsonContains('routing->substitute_id', $id)->exists()
            || LeavePolicyCalculation::query()->where('employee_profile_id', $id)->orWhere('recorded_by_user_id', $userId)->exists()
            || HrFieldValue::query()->where('employee_profile_id', $id)->exists()
            || HrFieldChange::query()->where('actor_user_id', $userId)->exists()
            || LeaveBalanceEntry::query()->where('actor_user_id', $userId)->exists()
            || OpeningBalanceChange::query()->where('actor_user_id', $userId)->exists();
    }
}
