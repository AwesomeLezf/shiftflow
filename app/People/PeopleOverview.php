<?php

namespace App\People;

use App\Enums\LeaveRequestStatus;
use App\Models\EmployeeProfile;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;

class PeopleOverview
{
    /**
     * @return array{employees: int, pending: int, year: int, balances: array<string, int>, reminders: list<array{id: int, name: string, kind: string, date: string}>}
     */
    public function forOrganization(Organization $organization): array
    {
        $today = Date::now($organization->timezone)->startOfDay();
        $employees = $organization->employeeProfiles()->where('is_active', true);
        $balances = LeaveBalance::query()
            ->where('year', $today->year)
            ->whereHas('employee', fn (Builder $query) => $query->where('organization_id', $organization->id)->where('is_active', true))
            ->whereHas('leaveType', fn (Builder $query) => $query->where('organization_id', $organization->id))
            ->with('leaveType:id,unit')->withAvailability()->get()
            ->groupBy(fn (LeaveBalance $balance) => $balance->leaveType->unit->value)
            ->map(fn ($pool) => $pool->sum(fn (LeaveBalance $balance) => $balance->availableHundredths()))->all();

        $reminders = [];
        (clone $employees)->where(fn (Builder $query) => $query->whereNotNull('birthday_month_day')->orWhereNotNull('hired_on'))
            ->with('user:id,name')->eachById(function (EmployeeProfile $profile) use ($today, &$reminders): void {
                $dates = ['birthday' => $profile->birthday_month_day, 'anniversary' => $profile->hired_on === null ? null : substr($profile->hired_on, 5)];
                foreach ($dates as $kind => $monthDay) {
                    if ($monthDay === null) {
                        continue;
                    }
                    $next = $this->nextDate($today, $monthDay);
                    if ($next > $today->addDays(14) || ($kind === 'anniversary' && $next->year <= (int) substr($profile->hired_on ?? '', 0, 4))) {
                        continue;
                    }
                    $reminders[] = ['id' => $profile->id, 'name' => $profile->user->name, 'kind' => $kind, 'date' => $next->toDateString()];
                }
            });
        usort($reminders, fn (array $a, array $b) => [$a['date'], $a['name'], $a['kind']] <=> [$b['date'], $b['name'], $b['kind']]);

        return [
            'employees' => $employees->count(),
            'pending' => LeaveRequest::query()->inOrganization($organization->id)->where('status', LeaveRequestStatus::Pending)->count(),
            'year' => $today->year,
            'balances' => $balances,
            'reminders' => $reminders,
        ];
    }

    private function nextDate(CarbonImmutable $today, string $monthDay): CarbonImmutable
    {
        [$month, $day] = array_map('intval', explode('-', $monthDay));
        $monthStart = $today->startOfYear()->addMonths($month - 1);
        $date = $monthStart->addDays(min($day, $monthStart->daysInMonth) - 1);
        if ($date < $today) {
            $monthStart = $monthStart->addYear();
            $date = $monthStart->addDays(min($day, $monthStart->daysInMonth) - 1);
        }

        return $date;
    }
}
