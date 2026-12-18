<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['amount_hundredths'])]
class LeaveUsage extends Model
{
    /** @return BelongsTo<LeaveReservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(LeaveReservation::class, 'leave_reservation_id');
    }

    /** @return HasOne<LeaveRefund, $this> */
    public function refund(): HasOne
    {
        return $this->hasOne(LeaveRefund::class);
    }
}
