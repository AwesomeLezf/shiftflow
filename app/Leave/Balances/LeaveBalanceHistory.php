<?php

namespace App\Leave\Balances;

use App\Enums\LeaveRequestStatus;
use App\Models\LeaveBalance;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

class LeaveBalanceHistory
{
    /** @return LengthAwarePaginator<int, stdClass> */
    public function forBalance(LeaveBalance $balance): LengthAwarePaginator
    {
        $entries = DB::table('leave_balance_entries as entry')
            ->leftJoin('users as actor', 'actor.id', '=', 'entry.actor_user_id')
            ->where('entry.leave_balance_id', $balance->id)
            ->selectRaw('entry.id, entry.kind, entry.created_at as occurred_at, entry.effective_on,
                entry.amount_hundredths, entry.reason, actor.name as actor, CAST(NULL AS BIGINT) as request_id, 2 as sequence');

        $opening = DB::table('opening_balance_changes as change')
            ->leftJoin('users as actor', 'actor.id', '=', 'change.actor_user_id')
            ->where('change.leave_balance_id', $balance->id)
            ->selectRaw("change.id, 'opening' as kind, change.created_at as occurred_at, CAST(NULL AS DATE) as effective_on,
                change.amount_hundredths - COALESCE(change.previous_hundredths, 0) as amount_hundredths,
                change.reason, actor.name as actor, CAST(NULL AS BIGINT) as request_id, 1 as sequence");

        // Imported balances can predate the opening history.
        if ($balance->amount_hundredths > 0) {
            $entries->unionAll(DB::table('leave_balances as balance')->where('balance.id', $balance->id)
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('opening_balance_changes as opening')
                    ->whereColumn('opening.leave_balance_id', 'balance.id'))
                ->selectRaw("balance.id, 'opening' as kind, balance.created_at as occurred_at, CAST(NULL AS DATE) as effective_on,
                    balance.amount_hundredths, NULL as reason, NULL as actor, CAST(NULL AS BIGINT) as request_id, 1 as sequence"));
        }

        $reservations = DB::table('leave_reservations as reservation')
            ->join('leave_requests as request', 'request.id', '=', 'reservation.leave_request_id')
            ->where('reservation.leave_balance_id', $balance->id);

        $held = (clone $reservations)->selectRaw("reservation.id, 'reservation' as kind, reservation.created_at as occurred_at,
            CAST(NULL AS DATE) as effective_on, -reservation.amount_hundredths as amount_hundredths,
            NULL as reason, NULL as actor, request.id as request_id, 3 as sequence");

        $released = (clone $reservations)
            ->leftJoin('leave_approval_steps as step', fn ($join) => $join
                ->on('step.leave_request_id', '=', 'request.id')->where('step.is_current', true))
            ->leftJoin('users as actor', 'actor.id', '=', 'step.decided_by_user_id')
            ->leftJoin('leave_usages as usage_on_approval', 'usage_on_approval.leave_reservation_id', '=', 'reservation.id')
            ->leftJoin('users as withdrawer', 'withdrawer.id', '=', 'request.withdrawn_by_user_id')
            ->whereIn('request.status', [LeaveRequestStatus::Approved, LeaveRequestStatus::Rejected, LeaveRequestStatus::Withdrawn, LeaveRequestStatus::Cancelled])
            ->selectRaw("reservation.id, 'release' as kind, CASE WHEN request.status = 'withdrawn' THEN request.withdrawn_at
                    ELSE COALESCE(step.decided_at, usage_on_approval.created_at, request.updated_at) END as occurred_at,
                CAST(NULL AS DATE) as effective_on, reservation.amount_hundredths, NULL as reason,
                CASE WHEN request.status = 'withdrawn' THEN withdrawer.name ELSE actor.name END as actor,
                request.id as request_id, 4 as sequence");

        $used = (clone $reservations)
            ->join('leave_usages as usage', 'usage.leave_reservation_id', '=', 'reservation.id')
            ->leftJoin('leave_approval_steps as step', fn ($join) => $join
                ->on('step.leave_request_id', '=', 'request.id')->where('step.is_current', true))
            ->leftJoin('users as actor', 'actor.id', '=', 'step.decided_by_user_id')
            ->selectRaw("usage.id, 'usage' as kind, usage.created_at as occurred_at, CAST(NULL AS DATE) as effective_on,
                -usage.amount_hundredths as amount_hundredths, NULL as reason, actor.name as actor,
                request.id as request_id, 5 as sequence");

        $refunded = (clone $reservations)
            ->join('leave_usages as usage', 'usage.leave_reservation_id', '=', 'reservation.id')
            ->join('leave_refunds as refund', 'refund.leave_usage_id', '=', 'usage.id')
            ->leftJoin('users as actor', 'actor.id', '=', 'request.withdrawn_by_user_id')
            ->selectRaw("refund.id, 'refund' as kind, refund.created_at as occurred_at, CAST(NULL AS DATE) as effective_on,
                usage.amount_hundredths, NULL as reason, actor.name as actor, request.id as request_id, 6 as sequence");

        return DB::query()->fromSub($entries->unionAll($opening)->unionAll($held)->unionAll($released)->unionAll($used)->unionAll($refunded), 'history')
            ->orderByDesc('occurred_at')->orderByDesc('sequence')->orderByDesc('id')->paginate(20);
    }
}
