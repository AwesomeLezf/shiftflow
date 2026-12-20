<?php

namespace App\Http\Controllers\Administration;

use App\Enums\LeaveBalanceMode;
use App\Enums\LeaveUnit;
use App\Http\Requests\DeleteSelectedRecords;
use App\Models\LeaveRequest;
use App\Models\Organization;
use App\Support\OrganizationAdminWrite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LeaveTypeController
{
    public function index(Request $request): Response
    {
        $organization = $request->user()->employeeProfile->organization;

        return Inertia::render('administration/LeaveTypes', [
            'leaveTypes' => $organization->leaveTypes()
                ->with('balanceSource:id,name')
                ->orderBy('name')
                ->get(['id', 'name', 'description', 'unit', 'balance_mode', 'balance_source_id', 'show_name_in_team_calendar']),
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

            $data = $request->validate([
                'name' => ['required', 'string', 'max:255', Rule::unique('leave_types')->where('organization_id', $organization->id)->ignoreModel($type)],
                'description' => ['nullable', 'string', 'max:1000'],
                'unit' => ['required', Rule::enum(LeaveUnit::class)],
                'balance_mode' => ['required', Rule::enum(LeaveBalanceMode::class)],
                'show_name_in_team_calendar' => ['sometimes', 'required', 'boolean'],
                'balance_source_id' => ['exclude_unless:balance_mode,shared', 'required', 'integer'],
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

            $type->fill([...$data, 'balance_source_id' => $sourceId])->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Leave type saved.')]);

        return to_route('administration.leave-types.index');
    }
}
