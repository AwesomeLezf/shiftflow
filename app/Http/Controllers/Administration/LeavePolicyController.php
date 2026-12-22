<?php

namespace App\Http\Controllers\Administration;

use App\Enums\LeaveAccrualFrequency;
use App\Enums\LeaveBalanceMode;
use App\Leave\LeaveAmount;
use App\Models\LeavePolicy;
use App\Models\Organization;
use App\Support\OrganizationAdminWrite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LeavePolicyController
{
    public function index(Request $request): Response
    {
        $organization = $request->user()->employeeProfile->organization;

        return Inertia::render('administration/LeavePolicies', [
            'policies' => $organization->leavePolicies()->where('is_default', false)->with(['leaveType:id,name,unit', 'latestVersion'])
                ->withCount('versions')->orderBy('name')->orderBy('id')->paginate(20),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request->user()->employeeProfile->organization);
    }

    public function show(Request $request, int $policy): Response
    {
        $organization = $request->user()->employeeProfile->organization;

        return $this->form($organization, $organization->leavePolicies()->where('is_default', false)->findOrFail($policy));
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request);
    }

    public function storeVersion(Request $request, int $policy): RedirectResponse
    {
        return $this->save($request, $policy);
    }

    private function form(Organization $organization, ?LeavePolicy $policy = null): Response
    {
        return Inertia::render('administration/LeavePolicyForm', [
            'policy' => $policy?->load('leaveType:id,name,unit', 'latestVersion'),
            'versions' => $policy?->versions()->latest('effective_from')->paginate(10),
            'pools' => $organization->leaveTypes()->where('balance_mode', LeaveBalanceMode::Own)
                ->orderBy('name')->get(['id', 'name', 'unit']),
            'contractTypes' => $organization->contractTypes()->orderBy('name')->get(['id', 'name']),
            'locations' => $organization->locations()->orderBy('name')->get(['id', 'name']),
            'teams' => $organization->teams()->orderBy('name')->get(['id', 'name']),
            'today' => Date::now($organization->timezone)->toDateString(),
        ]);
    }

    private function save(Request $request, ?int $policyId = null): RedirectResponse
    {
        $policy = OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($request, $policyId): LeavePolicy {
            $policy = $policyId === null ? null : $organization->leavePolicies()->where('is_default', false)->findOrFail($policyId);
            $sameOrganization = fn (string $table) => Rule::exists($table, 'id')->where('organization_id', $organization->id);

            foreach (['annual_amount', 'carryover_limit'] as $field) {
                if (is_string($request->input($field))) {
                    $request->merge([$field => str_replace(',', '.', $request->input($field))]);
                }
            }

            $effectiveRules = ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01'];
            if ($policy !== null) {
                $effectiveRules[] = Rule::unique('leave_policy_versions', 'effective_from')->where('leave_policy_id', $policy->id);
            }

            $data = $request->validate([
                ...($policy === null ? [
                    'name' => ['required', 'string', 'max:255', Rule::unique('leave_policies')
                        ->where('organization_id', $organization->id)->where('leave_type_id', $request->integer('leave_type_id'))],
                    'leave_type_id' => ['required', 'integer', $sameOrganization('leave_types')->where('balance_mode', LeaveBalanceMode::Own->value)],
                ] : []),
                'effective_from' => $effectiveRules,
                'priority' => ['required', 'integer', 'between:0,1000'],
                'contract_type_id' => ['nullable', 'integer', $sameOrganization('contract_types')],
                'team_id' => ['nullable', 'integer', $sameOrganization('teams')],
                'location_id' => ['nullable', 'integer', $sameOrganization('locations')],
                'work_percentage' => ['nullable', 'integer', 'between:1,100'],
                'minimum_tenure_months' => ['required', 'integer', 'between:0,1200'],
                'annual_amount' => ['required', LeaveAmount::RULE],
                'frequency' => ['required', Rule::enum(LeaveAccrualFrequency::class)],
                'prorate_first_year' => ['required', 'boolean'],
                'prorate_work_percentage' => ['required', 'boolean'],
                'carryover_limit' => ['required', LeaveAmount::RULE],
            ], [
                'annual_amount.regex' => __('Enter a non-negative amount with up to six whole digits and two decimal places.'),
                'carryover_limit.regex' => __('Enter a non-negative amount with up to six whole digits and two decimal places.'),
                'effective_from.unique' => __('This policy already has a version starting on that date.'),
            ]);

            $policy ??= $organization->leavePolicies()->create(Arr::only($data, ['name', 'leave_type_id']));
            $policy->versions()->create([
                ...Arr::except($data, ['name', 'leave_type_id', 'annual_amount', 'carryover_limit']),
                'annual_hundredths' => LeaveAmount::hundredths((string) $data['annual_amount']),
                'carryover_limit_hundredths' => LeaveAmount::hundredths((string) $data['carryover_limit']),
            ]);

            return $policy;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Leave policy version saved.')]);

        return to_route('administration.leave-policies.show', $policy);
    }
}
