<?php

namespace App\Leave\Requests;

use App\Enums\LeaveRequestStatus;
use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class PositionCoverage
{
    public function ensureAvailable(
        EmployeeProfile $employee,
        WorkingCalendar $calendar,
        CarbonImmutable $start,
        CarbonImmutable $end,
    ): void {
        $organization = $employee->organization;
        $position = $employee->position_id === null ? null : $organization->positions()->find($employee->position_id);
        if ($position === null || $position->minimum_staffing === 0) {
            return;
        }

        $from = $start->toDateString();
        $through = $end->toDateString();
        $coworkers = $organization->employeeProfiles()->where('position_id', $position->id)
            ->where('is_active', true)->whereKeyNot($employee->id)
            ->where(fn ($query) => $query->whereNull('hired_on')->orWhere('hired_on', '<=', $through))
            ->get(['id', 'hired_on']);
        $absences = LeaveRequest::query()->inOrganization($organization->id)
            ->whereIntegerInRaw('employee_profile_id', $coworkers->modelKeys())
            ->whereIn('status', [LeaveRequestStatus::Pending, LeaveRequestStatus::Approved])
            ->where('starts_on', '<=', $through)->where('ends_on', '>=', $from)
            ->orderBy('starts_on')->get(['employee_profile_id', 'starts_on', 'ends_on'])
            ->groupBy('employee_profile_id');

        $changes = [$from => 0];
        foreach ($coworkers as $coworker) {
            $availableFrom = max($from, $coworker->hired_on ?? $from);
            $changes[$availableFrom] = ($changes[$availableFrom] ?? 0) + 1;

            // Count each employee only once, even if imported absences overlap.
            $uncoveredFrom = $availableFrom;
            foreach ($absences->get($coworker->id, []) as $absence) {
                $awayFrom = max($uncoveredFrom, $absence->starts_on);
                $awayThrough = min($through, $absence->ends_on);
                if ($awayFrom > $awayThrough) {
                    continue;
                }

                $changes[$awayFrom] = ($changes[$awayFrom] ?? 0) - 1;
                if ($awayThrough === $through) {
                    break;
                }

                $uncoveredFrom = CarbonImmutable::parse($awayThrough, 'UTC')->addDay()->toDateString();
                $changes[$uncoveredFrom] = ($changes[$uncoveredFrom] ?? 0) + 1;
            }
        }

        ksort($changes);
        $dates = array_keys($changes);
        $available = 0;
        foreach ($dates as $index => $date) {
            $available += $changes[$date];
            if ($available >= $position->minimum_staffing) {
                continue;
            }

            $firstDay = CarbonImmutable::parse($date, 'UTC');
            $lastDay = isset($dates[$index + 1])
                ? CarbonImmutable::parse($dates[$index + 1], 'UTC')->subDay()
                : $end;
            if ($calendar->count($firstDay, $lastDay) === 0) {
                continue;
            }

            while ($calendar->count($firstDay, $firstDay) === 0) {
                $firstDay = $firstDay->addDay();
            }

            throw ValidationException::withMessages([
                'request_rules' => __('Minimum staffing for :position on :date is :minimum. This request would leave :available available.', [
                    'position' => $position->name,
                    'date' => $firstDay->toDateString(),
                    'minimum' => $position->minimum_staffing,
                    'available' => $available,
                ]),
            ]);
        }
    }
}
