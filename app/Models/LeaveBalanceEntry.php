<?php

namespace App\Models;

use App\Enums\LeaveBalanceEntryKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'related_balance_id', 'leave_policy_version_id', 'actor_user_id', 'kind',
    'event_key', 'amount_hundredths', 'effective_on', 'reason',
])]
class LeaveBalanceEntry extends Model
{
    /** @return BelongsTo<LeavePolicyVersion, $this> */
    public function policyVersion(): BelongsTo
    {
        return $this->belongsTo(LeavePolicyVersion::class, 'leave_policy_version_id');
    }

    protected function casts(): array
    {
        return ['kind' => LeaveBalanceEntryKind::class, 'amount_hundredths' => 'integer'];
    }
}
