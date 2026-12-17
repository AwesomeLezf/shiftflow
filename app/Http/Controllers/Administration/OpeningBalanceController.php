<?php

namespace App\Http\Controllers\Administration;

use App\Enums\LeaveBalanceMode;
use App\Models\LeaveBalance;
use App\Models\Organization;
use App\Support\OrganizationAdminWrite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OpeningBalanceController
{
    public function index(Request $request): Response
    {
        $organization = $request->user()->employeeProfile->organization;
        $year = $request->integer('year', Date::now($organization->timezone)->year);
        abort_unless($year >= 1900 && $year <= 9999, 404);

        return Inertia::render('administration/OpeningBalances', [
            'year' => $year,
            'balances' => $this->balances($organization)
                ->where('year', $year)
                ->with(['employee.user:id,name', 'leaveType:id,name,unit'])
                ->latest('id')->paginate(20)->withQueryString(),
            'employees' => $organization->employeeProfiles()
                ->with('user:id,name,email')->get(['id', 'user_id']),
            'pools' => $organization->leaveTypes()->where('balance_mode', LeaveBalanceMode::Own)
                ->orderBy('name')->get(['id', 'name', 'unit']),
        ]);
    }

    public function show(Request $request, int $balance): Response
    {
        $organization = $request->user()->employeeProfile->organization;
        $record = $this->balances($organization)->with(['employee.user:id,name', 'leaveType:id,name,unit'])->findOrFail($balance);

        return Inertia::render('administration/OpeningBalanceHistory', [
            'balance' => $record,
            'history' => $record->openingChanges()->with('actor:id,name')->latest('id')->paginate(20),
            'timezone' => $organization->timezone,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $year = OrganizationAdminWrite::run($actor, function (Organization $organization) use ($actor, $request): int {
            if (is_string($request->input('amount'))) {
                $request->merge(['amount' => str_replace(',', '.', $request->input('amount'))]);
            }

            $data = $request->validate([
                'employee_profile_id' => ['required', 'integer', Rule::exists('employee_profiles', 'id')->where('organization_id', $organization->id)],
                'leave_type_id' => ['required', 'integer', Rule::exists('leave_types', 'id')
                    ->where('organization_id', $organization->id)->where('balance_mode', LeaveBalanceMode::Own->value)],
                'year' => ['required', 'integer', 'between:1900,9999'],
                'amount' => ['required', 'regex:/\A[0-9]{1,6}(?:\.[0-9]{1,2})?\z/'],
                'reason' => ['required', 'string', 'max:255'],
            ], [
                'amount.regex' => __('Enter a non-negative amount with up to six whole digits and two decimal places.'),
            ]);

            [$whole, $fraction] = array_pad(explode('.', (string) $data['amount']), 2, '');
            $amount = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
            $pool = $organization->leaveTypes()->findOrFail((int) $data['leave_type_id']);

            $record = $pool->balances()->withAvailability()->firstOrNew([
                'employee_profile_id' => $data['employee_profile_id'],
                'year' => $data['year'],
            ]);
            $previous = $record->exists ? $record->amount_hundredths : null;

            if ($previous !== $amount) {
                if ($record->exists && $amount < $record->reservedHundredths() + $record->usedHundredths()) {
                    throw ValidationException::withMessages([
                        'amount' => __('The opening balance cannot be lower than the total reserved and used.'),
                    ]);
                }

                $record->fill(['amount_hundredths' => $amount])->save();
                $record->openingChanges()->create([
                    'actor_user_id' => $actor->id,
                    'previous_hundredths' => $previous,
                    'amount_hundredths' => $amount,
                    'reason' => $data['reason'],
                ]);
            }

            return (int) $data['year'];
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Opening balance saved.')]);

        return to_route('administration.opening-balances.index', ['year' => $year]);
    }

    /** @return Builder<LeaveBalance> */
    private function balances(Organization $organization): Builder
    {
        return LeaveBalance::query()
            ->whereHas('employee', fn (Builder $query) => $query->where('organization_id', $organization->id))
            ->whereHas('leaveType', fn (Builder $query) => $query->where('organization_id', $organization->id));
    }
}
