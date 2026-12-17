<?php

namespace App\Http\Controllers;

use App\Enums\LeaveRequestStatus;
use App\Http\Requests\LeaveRequestInput;
use App\Leave\LeaveRequestCalculator;
use App\Models\EmployeeProfile;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class LeaveRequestController extends Controller
{
    public function create(Request $request): Response
    {
        $profile = $request->user()->employeeProfile;
        abort_unless($profile?->is_active === true, 403);

        return Inertia::render('leave/NewRequest', [
            'leaveTypes' => $profile->organization->leaveTypes()->orderBy('name')->get(['id', 'name', 'description', 'unit']),
            'minutesPerWorkday' => $profile->organization->minutes_per_workday,
        ]);
    }

    public function preview(LeaveRequestInput $request, LeaveRequestCalculator $calculator): JsonResponse
    {
        $result = $calculator->calculate($request->user()->employeeProfile, ...$request->calculationInputs());

        return response()->json($result['summary']);
    }

    public function store(LeaveRequestInput $request, LeaveRequestCalculator $calculator): RedirectResponse
    {
        $profile = $request->user()->employeeProfile;

        DB::transaction(function () use ($profile, $request, $calculator): void {
            Organization::query()->lockForUpdate()->findOrFail($profile->organization_id);
            $employee = EmployeeProfile::query()->find($profile->id);
            abort_unless($employee?->is_active === true, 403);

            $inputs = $request->calculationInputs();
            [$typeId, $startsOn, $endsOn] = $inputs;
            $result = $calculator->calculate($employee, ...$inputs);
            $summary = $result['summary'];

            $leave = $employee->leaveRequests()->create([
                'leave_type_id' => $typeId,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'timezone' => $employee->leaveTimezone(),
                'unit' => $summary['unit'],
                'working_days' => $summary['working_days'],
                'minutes_per_day' => $summary['minutes_per_day'],
                'amount_hundredths' => $summary['amount_hundredths'],
                'status' => LeaveRequestStatus::Pending,
            ]);
            $leave->reservations()->createMany($result['reservations']);
            $leave->approvalStep()->create([
                'approver_profile_id' => $result['approver_profile_id'],
                'status' => LeaveRequestStatus::Pending,
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Leave request submitted for approval.')]);

        return to_route('dashboard');
    }
}
