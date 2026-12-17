<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['leave_balance_id', 'amount_hundredths'])]
class LeaveReservation extends Model
{
    /** @return BelongsTo<LeaveRequest, $this> */
    public function leaveRequest(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class);
    }

    /** @return BelongsTo<LeaveBalance, $this> */
    public function balance(): BelongsTo
    {
        return $this->belongsTo(LeaveBalance::class, 'leave_balance_id');
    }

    /** @return HasOne<LeaveUsage, $this> */
    public function usage(): HasOne
    {
        return $this->hasOne(LeaveUsage::class);
    }
}
