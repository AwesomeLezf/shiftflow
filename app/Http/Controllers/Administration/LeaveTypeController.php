<?php

namespace App\Http\Controllers\Administration;

use App\Enums\LeaveAccrualFrequency;
use App\Enums\LeaveBalanceMode;
use App\Enums\LeaveUnit;
use App\Http\Requests\DeleteSelectedRecords;
use App\Leave\Balances\PostLeaveAccruals;
use App\Leave\LeaveAmount;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Organization;
use App\Support\OrganizationAdminWrite;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LeaveTypeController
{
    public function __construct(private PostLeaveAccruals $accruals) {}

    public function index(Request $request): Response
    {
        $organization = $request->user()->employeeProfile->organization;

        return Inertia::render('administration/LeaveTypes', [
            'contractTypes' => $organization->contractTypes()->orderBy('name')->get(['id', 'name']),
            'leaveTypes' => $organization->leaveTypes()
                ->with('balanceSource:id,name', 'defaultPolicy.latestVersion', 'eligibleContractTypes:id,name')
                ->orderBy('name')
                ->get(['id', 'name', 'description', 'unit', 'balance_mode', 'balance_source_id', 'show_name_in_team_calendar', 'availability'])
                ->map(fn (LeaveType $type) => [
                    ...$type->makeHidden('defaultPolicy')->toArray(),
                    'annual_allowance_hundredths' => $type->defaultPolicy?->latestVersion?->annual_hundredths,
                    'prorate_first_year' => $type->defaultPolicy->latestVersion->prorate_first_year ?? true,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request);
    }

    public function update(Request $request, int $leaveType): RedirectResponse
    {
        return $this->save($request, $leaveType);
    }

    public function destroy(Request $request, int $leaveType): RedirectResponse
    {
        $this->deleteTypes($request, [$leaveType]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Leave type deleted.')]);

        return to_route('administration.leave-types.index');
    }

    public function destroySelected(DeleteSelectedRecords $request): RedirectResponse
    {
        $this->deleteTypes($request, $request->ids());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Selected leave types deleted.')]);

        return to_route('administration.leave-types.index');
    }

    /** @param list<int> $ids */
    private function deleteTypes(Request $request, array $ids): void
    {
        OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($ids): void {
            $types = $organization->leaveTypes()
                ->orderByRaw('CASE WHEN balance_source_id IS NULL THEN 1 ELSE 0 END')
                ->findOrFail($ids);

            foreach ($types as $type) {
                if (LeaveRequest::query()->where('leave_type_id', $type->id)->exists()
                    || $type->balances()->exists()
                    || $type->policies()->exists()
                    || $type->approvalWorkflows()->exists()
                    || $organization->leaveTypes()->where('balance_source_id', $type->id)->exists()) {
                    throw ValidationException::withMessages([
                        'deletion' => __('The leave type “:name” is used by requests, balances, policies, workflows, or other leave types.', ['name' => $type->name]),
                    ]);
                }

                $type->delete();
            }
        });
    }

    private function save(Request $request, ?int $leaveTypeId = null): RedirectResponse
    {
        OrganizationAdminWrite::run($request->user(), function (Organization $organization) use ($request, $leaveTypeId): void {
            $type = $leaveTypeId === null
                ? $organization->leaveTypes()->make()
                : $organization->leaveTypes()->findOrFail($leaveTypeId);

            if (is_string($request->input('annual_amount'))) {
                $request->merge(['annual_amount' => str_replace(',', '.', $request->input('annual_amount'))]);
            }
            $data = $request->validate([
                'name' => ['required', 'string', 'max:255', Rule::unique('leave_types')->where('organization_id', $organization->id)->ignoreModel($type)],
                'description' => ['nullable', 'string', 'max:1000'],
                'unit' => ['required', Rule::enum(LeaveUnit::class)],
                'balance_mode' => ['required', Rule::enum(LeaveBalanceMode::class)],
                'show_name_in_team_calendar' => ['sometimes', 'required', 'boolean'],
                'balance_source_id' => ['exclude_unless:balance_mode,shared', 'required', 'integer'],
                'annual_amount' => ['exclude_unless:balance_mode,own', 'nullable', LeaveAmount::RULE],
                'prorate_first_year' => ['exclude_unless:balance_mode,own', 'sometimes', 'required', 'boolean'],
                'availability' => ['sometimes', 'required', Rule::in(['everyone', 'contract_types'])],
                'contract_type_ids' => ['exclude_unless:availability,contract_types', 'required', 'array', 'list', 'min:1'],
                'contract_type_ids.*' => ['required', 'integer', 'distinct', Rule::exists('contract_types', 'id')->where('organization_id', $organization->id)],
            ], [
                'annual_amount.regex' => __('Enter a non-negative amount with up to six whole digits and two decimal places.'),
                'contract_type_ids.required' => __('Choose at least one contract type.'),
                'contract_type_ids.min' => __('Choose at least one contract type.'),
            ]);

            $mode = LeaveBalanceMode::from($data['balance_mode']);
            $unit = LeaveUnit::from($data['unit']);
            $sourceId = null;

            if ($mode === LeaveBalanceMode::Shared) {
                $source = $organization->leaveTypes()
                    ->whereKey($data['balance_source_id'])
                    ->where('balance_mode', LeaveBalanceMode::Own)
                    ->where('unit', $unit)
                    ->first();

                if ($source === null || $source->is($type)) {
                    throw ValidationException::withMessages([
                        'balance_source_id' => __('Choose a different type with its own balance and the same unit.'),
                    ]);
                }

                $sourceId = $source->id;
            }

            $changedPoolFields = array_filter([
                'balance_mode' => $mode !== $type->balance_mode,
                'unit' => $unit !== $type->unit,
            ]);
            if ($type->exists && $type->balance_mode === LeaveBalanceMode::Own && $changedPoolFields !== []
                && ($type->balances()->exists() || $type->policies()->exists() || $organization->leaveTypes()->where('balance_source_id', $type->id)->exists())) {
                throw ValidationException::withMessages(array_fill_keys(
                    array_keys($changedPoolFields),
                    __('This balance is already in use. Keep its unit and balance mode.'),
                ));
            }

            $amount = $data['annual_amount'] ?? null;
            $prorate = isset($data['prorate_first_year']) ? (bool) $data['prorate_first_year'] : null;
            $contractIds = $data['contract_type_ids'] ?? [];
            unset($data['annual_amount'], $data['prorate_first_year'], $data['contract_type_ids']);
            $type->fill([...$data, 'balance_source_id' => $sourceId])->save();
            $eligibilityChanged = $type->wasRecentlyCreated || $type->wasChanged(['availability', 'balance_source_id']);
            if (isset($data['availability'])) {
                $changes = $type->eligibleContractTypes()->sync($contractIds);
                $eligibilityChanged = $eligibilityChanged || $changes['attached'] !== [] || $changes['detached'] !== [];
            }

            $date = Date::today($organization->timezone)->toDateString();
            $allowanceChanged = false;
            if ($amount !== null) {
                $allowanceChanged = $this->saveDefaultAllowance($organization, $type, $date, LeaveAmount::hundredths((string) $amount), $prorate);
            }
            if ($allowanceChanged || $eligibilityChanged) {
                $pool = $type->balancePool();
                if ($pool !== null && $pool->defaultPolicy()->exists()) {
                    $this->accruals->run($organization, CarbonImmutable::parse($date, 'UTC'), poolId: $pool->id);
                }
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Leave type saved.')]);

        return to_route('administration.leave-types.index');
    }

    private function saveDefaultAllowance(Organization $organization, LeaveType $type, string $date, int $amount, ?bool $prorate): bool
    {
        $policy = $type->defaultPolicy()->first();
        $latest = $policy?->latestVersion;
        $prorate ??= $latest->prorate_first_year ?? true;
        if ($latest?->annual_hundredths === $amount && $latest->prorate_first_year === $prorate) {
            return false;
        }

        if ($policy === null) {
            $names = $type->policies()->pluck('name');
            $name = 'Default annual allowance';
            for ($suffix = 2; $names->contains($name); $suffix++) {
                $name = "Default annual allowance ($suffix)";
            }
            $policy = $organization->leavePolicies()->make(['leave_type_id' => $type->id, 'name' => $name]);
            $policy->forceFill(['is_default' => true])->save();
        }

        $policy->versions()->updateOrCreate(['effective_from' => $date], [
            'annual_hundredths' => $amount,
            'frequency' => LeaveAccrualFrequency::Annual,
            'prorate_first_year' => $prorate,
        ]);

        return true;
    }
}
