<?php

namespace App\Http\Controllers;

use App\Enums\LeaveBalanceEntryKind;
use App\Leave\Balances\LeaveBalanceHistory;
use App\Leave\LeaveAmount;
use App\Models\LeaveBalance;
use App\Models\Organization;
use App\Support\OrganizationAdminWrite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LeaveBalanceController extends Controller
{
    public function index(Request $request): Response
    {
        $profile = $request->user()->employeeProfile;
        abort_unless($profile?->is_active === true, 403);

        return $this->listing($request, $profile->organization, $profile->id, false, $profile->leaveTimezone());
    }

    public function adminIndex(Request $request): Response
    {
        $organization = $request->user()->employeeProfile->organization;
        $employeeId = $request->integer('employee') ?: null;
        if ($employeeId !== null) {
            $organization->employeeProfiles()->findOrFail($employeeId);
        }

        return $this->listing($request, $organization, $employeeId, true, $organization->timezone);
    }

    public function show(Request $request, int $balance, LeaveBalanceHistory $history): Response
    {
        $profile = $request->user()->employeeProfile;
        abort_unless($profile?->is_active === true, 403);

        return $this->detail($this->balances($profile->organization)->where('employee_profile_id', $profile->id)->findOrFail($balance),
            $history, false, $profile->leaveTimezone());
    }

    public function adminShow(Request $request, int $balance, LeaveBalanceHistory $history): Response
    {
        $organization = $request->user()->employeeProfile->organization;

        return $this->detail($this->balances($organization)->findOrFail($balance), $history, true, $organization->timezone);
    }

    public function adjust(Request $request, int $balance): RedirectResponse
    {
        $actor = $request->user();
        OrganizationAdminWrite::run($actor, function (Organization $organization) use ($actor, $request, $balance): void {
            $record = $this->balances($organization)->findOrFail($balance);
            if (is_string($request->input('amount'))) {
                $request->merge(['amount' => str_replace(',', '.', $request->input('amount'))]);
            }

            $data = $request->validate([
                'direction' => ['required', Rule::in(['increase', 'decrease'])],
                'amount' => ['required', LeaveAmount::RULE],
                'reason' => ['required', 'string', 'max:255'],
                'operation_id' => ['required', 'uuid'],
            ], [
                'amount.regex' => __('Enter a non-negative amount with up to six whole digits and two decimal places.'),
            ]);

            $amount = LeaveAmount::hundredths((string) $data['amount']);
            if ($amount === 0) {
                throw ValidationException::withMessages(['amount' => __('Enter an adjustment greater than zero.')]);
            }
            $signedAmount = $data['direction'] === 'decrease' ? -$amount : $amount;
            $eventKey = 'adjustment:'.$data['operation_id'];
            $existing = $record->entries()->where('event_key', $eventKey)->first();

            if ($existing !== null) {
                if ($existing->amount_hundredths !== $signedAmount || $existing->reason !== $data['reason']) {
                    throw ValidationException::withMessages(['amount' => __('This adjustment has already been saved. Reload the balance before starting another adjustment.')]);
                }

                return;
            }

            if ($record->availableHundredths() + $signedAmount < 0) {
                throw ValidationException::withMessages(['amount' => __('The decrease exceeds the available balance.')]);
            }

            $record->entries()->create([
                'kind' => LeaveBalanceEntryKind::Adjustment,
                'event_key' => $eventKey,
                'effective_on' => Date::now($organization->timezone)->toDateString(),
                'actor_user_id' => $actor->id,
                'amount_hundredths' => $signedAmount,
                'reason' => $data['reason'],
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Balance adjustment saved.')]);

        return to_route('administration.balances.show', $balance);
    }

    private function listing(Request $request, Organization $organization, ?int $employee, bool $isAdmin, string $timezone): Response
    {
        $year = $request->integer('year', Date::now($timezone)->year);
        abort_unless($year >= 1900 && $year <= 9999, 404);

        return Inertia::render('leave/Balances', [
            'isAdmin' => $isAdmin,
            'year' => $year,
            'employeeId' => $employee,
            'employees' => $isAdmin ? $organization->employeeProfiles()
                ->with('user:id,name')->orderBy('id')->get(['id', 'user_id']) : [],
            'balances' => $this->balances($organization)->where('year', $year)
                ->when($employee !== null, fn (Builder $query) => $query->where('employee_profile_id', $employee))
                ->with(['employee.user:id,name', 'leaveType:id,name,unit'])
                ->orderByDesc('id')->paginate(20)->withQueryString()
                ->through(fn (LeaveBalance $balance) => $this->summary($balance)),
        ]);
    }

    private function detail(LeaveBalance $balance, LeaveBalanceHistory $history, bool $isAdmin, string $timezone): Response
    {
        $balance->load(['employee.user:id,name', 'leaveType:id,name,unit']);

        return Inertia::render('leave/BalanceHistory', [
            'balance' => $this->summary($balance),
            'history' => $history->forBalance($balance)->through(function (\stdClass $event): array {
                return [
                    'id' => (int) $event->id,
                    'kind' => $event->kind,
                    'occurred_at' => Date::parse($event->occurred_at, 'UTC')->toISOString(),
                    'effective_on' => $event->effective_on,
                    'amount_hundredths' => (int) $event->amount_hundredths,
                    'reason' => $event->reason,
                    'actor' => $event->actor,
                    'request_id' => $event->request_id === null ? null : (int) $event->request_id,
                ];
            }),
            'isAdmin' => $isAdmin,
            'timezone' => $timezone,
            'operationId' => $isAdmin ? (string) Str::uuid() : null,
        ]);
    }

    /** @return Builder<LeaveBalance> */
    private function balances(Organization $organization): Builder
    {
        return LeaveBalance::query()->withAvailability()
            ->whereHas('employee', fn (Builder $query) => $query->where('organization_id', $organization->id))
            ->whereHas('leaveType', fn (Builder $query) => $query->where('organization_id', $organization->id));
    }

    /** @return array{id: int, year: int, employee_id: int, employee_name: string, pool_name: string, unit: string, opening_hundredths: int, movements_hundredths: int, reserved_hundredths: int, used_hundredths: int, available_hundredths: int} */
    private function summary(LeaveBalance $balance): array
    {
        return [
            'id' => $balance->id,
            'year' => $balance->year,
            'employee_id' => $balance->employee_profile_id,
            'employee_name' => $balance->employee->user->name,
            'pool_name' => $balance->leaveType->name,
            'unit' => $balance->leaveType->unit->value,
            'opening_hundredths' => $balance->amount_hundredths,
            'movements_hundredths' => $balance->movementsHundredths(),
            'reserved_hundredths' => $balance->reservedHundredths(),
            'used_hundredths' => $balance->usedHundredths(),
            'available_hundredths' => $balance->availableHundredths(),
        ];
    }
}
