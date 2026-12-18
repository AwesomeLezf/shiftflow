<?php

namespace App\Leave\Requests;

use App\Enums\LeaveRequestRule;
use App\Enums\LeaveRequestStatus;
use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;

class RequestRuleEvaluator
{
    /** @return list<string> */
    public function warnings(
        EmployeeProfile $employee,
        LeaveType $type,
        WorkingCalendar $calendar,
        CarbonImmutable $start,
        CarbonImmutable $end,
        int $length,
        ?EmployeeProfile $substitute,
    ): array {
        $rules = $type->request_rules ?? [];
        if ($rules === []) {
            return [];
        }

        $today = CarbonImmutable::parse(Date::now($employee->leaveTimezone())->toDateString(), 'UTC');
        $notice = (int) $today->diffInDays($start, false);
        $warnings = [];
        $blocks = [];

        foreach ($rules as $name => $rule) {
            $value = $rule['value'] ?? 0;
            $message = match (LeaveRequestRule::from($name)) {
                LeaveRequestRule::MinimumLength => $length < $value
                    ? trans_choice('Request at least :count working day.|Request at least :count working days.', $value) : null,
                LeaveRequestRule::MaximumLength => $length > $value
                    ? trans_choice('Request no more than :count working day.|Request no more than :count working days.', $value) : null,
                LeaveRequestRule::AdvanceNotice => $notice >= 0 && $notice < $value
                    ? trans_choice('Submit at least :count calendar day before the start date.|Submit at least :count calendar days before the start date.', $value) : null,
                LeaveRequestRule::RetroactiveLimit => $notice < -$value
                    ? trans_choice('The start date is more than :count calendar day in the past.|The start date is more than :count calendar days in the past.', $value) : null,
                LeaveRequestRule::HireDate => $this->hireDateMessage($employee, $start),
                LeaveRequestRule::WeeklyLimit => $this->weeklyLimit($employee, $type, $calendar, $start, $end, $value),
                LeaveRequestRule::RequireSubstitute => $substitute === null
                    ? Lang::string('Choose a substitute for this request.') : null,
                LeaveRequestRule::SubstituteConflict => $substitute !== null && $this->substituteHasConflict($substitute, $calendar, $start, $end)
                    ? Lang::string('The substitute is unavailable on at least one requested working day. Choose another substitute or change the dates.') : null,
            };

            if ($message !== null) {
                if ($rule['mode'] === 'block') {
                    $blocks[] = $message;
                } else {
                    $warnings[] = $message;
                }
            }
        }

        if ($blocks !== []) {
            throw ValidationException::withMessages(['request_rules' => implode(' ', $blocks)]);
        }

        return $warnings;
    }

    private function hireDateMessage(EmployeeProfile $employee, CarbonImmutable $start): ?string
    {
        if ($employee->hired_on === null) {
            return Lang::string('Ask your administrator to add your hire date so this rule can be checked.');
        }

        return $start->toDateString() < $employee->hired_on
            ? Lang::string('Choose a start date on or after your hire date (:date).', ['date' => $employee->hired_on])
            : null;
    }

    private function weeklyLimit(
        EmployeeProfile $employee,
        LeaveType $type,
        WorkingCalendar $calendar,
        CarbonImmutable $start,
        CarbonImmutable $end,
        int $limit,
    ): ?string {
        if ($limit >= count($employee->organization->working_days)) {
            return null;
        }

        $monday = $start->startOfWeek(CarbonInterface::MONDAY);
        $lastSunday = $end->startOfWeek(CarbonInterface::MONDAY)->addDays(6);
        $existing = $employee->leaveRequests()->where('leave_type_id', $type->id)
            ->whereIn('status', [LeaveRequestStatus::Pending, LeaveRequestStatus::Approved])
            ->where('starts_on', '<=', $lastSunday->toDateString())->where('ends_on', '>=', $monday->toDateString())
            ->get(['starts_on', 'ends_on'])
            ->map(fn (LeaveRequest $request) => [
                CarbonImmutable::parse($request->starts_on, 'UTC'),
                CarbonImmutable::parse($request->ends_on, 'UTC'),
            ]);

        for ($week = $monday; $week <= $end; $week = $week->addWeek()) {
            $sunday = $week->addDays(6);
            $count = $calendar->count($week->max($start), $sunday->min($end));
            if ($count === 0) {
                continue;
            }

            foreach ($existing as [$from, $through]) {
                $count += $calendar->count($week->max($from), $sunday->min($through));
            }

            if ($count > $limit) {
                return Lang::string('This request exceeds the :days-working-day limit in the week starting :date.', [
                    'days' => $limit, 'date' => $week->toDateString(),
                ]);
            }
        }

        return null;
    }

    private function substituteHasConflict(
        EmployeeProfile $substitute,
        WorkingCalendar $calendar,
        CarbonImmutable $start,
        CarbonImmutable $end,
    ): bool {
        $substituteCalendar = WorkingCalendar::forEmployee($substitute, $start, $end);
        foreach ($substituteCalendar->holidays() as $date) {
            $holiday = CarbonImmutable::parse($date, 'UTC');
            if ($calendar->count($holiday, $holiday) > 0) {
                return true;
            }
        }

        $conflicts = LeaveRequest::query()->inOrganization($substitute->organization_id)
            ->where(fn (Builder $query) => $query->where('employee_profile_id', $substitute->id)
                ->orWhere('substitute_profile_id', $substitute->id))
            ->whereIn('status', [LeaveRequestStatus::Pending, LeaveRequestStatus::Approved])
            ->where('starts_on', '<=', $end->toDateString())->where('ends_on', '>=', $start->toDateString())
            ->get(['starts_on', 'ends_on']);

        return $conflicts->contains(fn (LeaveRequest $request) => $calendar->count(
            $start->max(CarbonImmutable::parse($request->starts_on, 'UTC')),
            $end->min(CarbonImmutable::parse($request->ends_on, 'UTC')),
        ) > 0);
    }
}
