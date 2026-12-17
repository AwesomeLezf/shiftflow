<?php

namespace App\Http\Controllers\Administration;

use App\Enums\LeaveBalanceMode;
use App\Leave\Policies\LeavePolicyCalculator;
use App\Models\EmployeeProfile;
use App\Models\LeavePolicyCalculation;
use App\Models\LeaveType;
use App\Models\Organization;
use App\Support\OrganizationAdminWrite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LeavePolicyPreviewController
{
    public function show(Request $request): Response
    {
        $organization = $request->user()->employeeProfile->organization;
        $calculationId = $request->integer('calculation');
        $calculations = LeavePolicyCalculation::query()
            ->whereHas('employee', fn (Builder $query) => $query->where('organization_id', $organization->id))
            ->whereHas('version.policy', fn (Builder $query) => $query->where('organization_id', $organization->id));

        return Inertia::render('administration/LeavePolicyPreview', [
            'employees' => $organization->employeeProfiles()->where('is_active', true)
                ->with('user:id,name')->orderBy('id')->get(['id', 'user_id']),
            'pools' => $organization->leaveTypes()->where('balance_mode', LeaveBalanceMode::Own)
                ->whereHas('policies')->orderBy('name')->get(['id', 'name', 'unit']),
            'today' => Date::now($organization->timezone)->toDateString(),
            'recorded' => $calculationId > 0
                ? (clone $calculations)->with(['employee:id,user_id', 'employee.user:id,name'])->findOrFail($calculationId)
                : null,
            'recent' => $calculations->with(['employee:id,user_id', 'employee.user:id,name', 'version:id,leave_policy_id', 'version.policy:id,name'])
                ->latest('id')->limit(10)->get(['id', 'as_of', 'employee_profile_id', 'leave_policy_version_id']),
        ]);
    }

    public function preview(Request $request, LeavePolicyCalculator $calculator): JsonResponse
    {
        $organization = $request->user()->employeeProfile->organization;

        return response()->json($calculator->preview(...$this->input($request, $organization)));
    }

    public function record(Request $request, LeavePolicyCalculator $calculator): RedirectResponse
    {
        $actor = $request->user();
        $record = OrganizationAdminWrite::run($actor, function (Organization $organization) use ($request, $calculator, $actor): LeavePolicyCalculation {
            $validated = $request->validate(['fingerprint' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/']]);
            [$employee, $pool, $date] = $this->input($request, $organization);
            $calculation = $calculator->preview($employee, $pool, $date);

            if (! hash_equals($calculation['fingerprint'], $validated['fingerprint'])) {
                throw ValidationException::withMessages([
                    'fingerprint' => __('The inputs or result changed. Run the preview again before saving.'),
                ]);
            }

            return LeavePolicyCalculation::query()->firstOrCreate(
                ['fingerprint' => $calculation['fingerprint']],
                [
                    'leave_policy_version_id' => $calculation['result']['version_id'],
                    'employee_profile_id' => $employee->id,
                    'recorded_by_user_id' => $actor->id,
                    'as_of' => $date,
                    'inputs' => $calculation['inputs'],
                    'result' => $calculation['result'],
                ],
            );
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Accrual calculation recorded.')]);

        return to_route('administration.leave-policies.preview.show', ['calculation' => $record->id]);
    }

    /** @return array{EmployeeProfile, LeaveType, string} */
    private function input(Request $request, Organization $organization): array
    {
        $data = $request->validate([
            'employee_profile_id' => ['required', 'integer', Rule::exists('employee_profiles', 'id')
                ->where('organization_id', $organization->id)->where('is_active', true)],
            'leave_type_id' => ['required', 'integer', Rule::exists('leave_types', 'id')
                ->where('organization_id', $organization->id)->where('balance_mode', LeaveBalanceMode::Own->value)],
            'as_of' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01'],
        ]);

        return [
            $organization->employeeProfiles()->findOrFail((int) $data['employee_profile_id']),
            $organization->leaveTypes()->findOrFail((int) $data['leave_type_id']),
            $data['as_of'],
        ];
    }
}
