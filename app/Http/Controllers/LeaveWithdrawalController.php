<?php

namespace App\Http\Controllers;

use App\Enums\LeaveRequestStatus;
use App\Leave\LeaveNotifications;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class LeaveWithdrawalController
{
    public function store(Request $request, int $leaveRequest, LeaveNotifications $notifications): RedirectResponse
    {
        $profile = $request->user()->employeeProfile;
        abort_unless($profile?->is_active === true, 403);

        DB::transaction(function () use ($profile, $leaveRequest, $notifications): void {
            $organization = Organization::query()->lockForUpdate()->findOrFail($profile->organization_id);
            $owner = $organization->employeeProfiles()->whereKey($profile->id)->first();
            abort_unless($owner?->is_active === true, 403);

            $leave = $owner->leaveRequests()->with('reservations.usage')->findOrFail($leaveRequest);
            if (! $leave->canWithdraw()) {
                throw ValidationException::withMessages([
                    'withdrawal' => __('Only pending requests and approved leave that has not started can be withdrawn.'),
                ]);
            }

            $approved = $leave->status === LeaveRequestStatus::Approved;
            if ($approved) {
                foreach ($leave->reservations as $reservation) {
                    $reservation->usage?->refund()->firstOrCreate();
                }
            }

            $leave->update([
                'status' => $approved ? LeaveRequestStatus::Cancelled : LeaveRequestStatus::Withdrawn,
                'withdrawn_at' => Date::now(),
                'withdrawn_by_user_id' => $owner->user_id,
            ]);
            $notifications->withdrawn($leave);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Leave request updated.')]);

        return to_route('leave-requests.show', $leaveRequest);
    }
}
