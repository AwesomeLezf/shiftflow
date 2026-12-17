<?php

namespace App\Http\Controllers;

use App\Enums\LeaveRequestStatus;
use App\Models\EmployeeProfile;
use App\Models\LeaveRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function personal(Request $request): Response
    {
        return $this->render($request, 'personal');
    }

    public function team(Request $request): Response
    {
        return $this->render($request, 'team');
    }

    public function administration(Request $request): Response
    {
        return $this->render($request, 'administration');
    }

    private function render(Request $request, string $workspace): Response
    {
        $profile = $request->user()->employeeProfile;
        abort_if($profile?->is_active === false, 403);

        return Inertia::render('Dashboard', [
            'workspace' => $workspace,
            'leaveOverview' => $workspace === 'personal' && $profile !== null ? $this->leaveOverview($profile) : null,
            'teamPendingApprovals' => $workspace === 'team' && $profile !== null
                ? LeaveRequest::query()->assignedTo($profile)->awaitingDecision()->count()
                : null,
            'managedTeams' => $workspace === 'team'
                ? $profile?->teams()->where('teams.organization_id', $profile->organization_id)
                    ->wherePivot('is_manager', true)->withCount('members')->orderBy('name')->get()
                : [],
            'profile' => $profile === null ? null : [
                'role' => $profile->role->value,
                'organization' => [
                    'name' => $profile->organization->name,
                    'timezone' => $profile->organization->timezone,
                ],
            ],
        ]);
    }

    /**
     * @return array{year: int, pending_count: int, balances: list<array{id: int, name: string, unit: string, reserved_hundredths: int, used_hundredths: int, available_hundredths: int}>}
     */
    private function leaveOverview(EmployeeProfile $profile): array
    {
        $year = Date::now($profile->leaveTimezone())->year;
        $balances = $profile->leaveBalances()->where('year', $year)
            ->whereHas('leaveType', fn (Builder $query) => $query->where('organization_id', $profile->organization_id))
            ->with('leaveType:id,name,unit')
            ->withAvailability()->get()
            ->sortBy('leaveType.name')->map(fn ($balance) => [
                'id' => $balance->id,
                'name' => $balance->leaveType->name,
                'unit' => $balance->leaveType->unit->value,
                'reserved_hundredths' => $balance->reservedHundredths(),
                'used_hundredths' => $balance->usedHundredths(),
                'available_hundredths' => $balance->availableHundredths(),
            ])->all();

        return [
            'year' => $year,
            'pending_count' => $profile->leaveRequests()->where('status', LeaveRequestStatus::Pending)->count(),
            'balances' => array_values($balances),
        ];
    }
}
