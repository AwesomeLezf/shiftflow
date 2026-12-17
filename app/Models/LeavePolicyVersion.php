<?php

namespace App\Models;

use App\Enums\LeaveAccrualFrequency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property LeaveAccrualFrequency $frequency */
#[Fillable([
    'effective_from', 'priority', 'contract_type_id', 'team_id', 'location_id', 'work_percentage',
    'minimum_tenure_months', 'annual_hundredths', 'frequency', 'prorate_first_year',
    'prorate_work_percentage', 'carryover_limit_hundredths',
])]
class LeavePolicyVersion extends Model
{
    /** @return BelongsTo<LeavePolicy, $this> */
    public function policy(): BelongsTo
    {
        return $this->belongsTo(LeavePolicy::class, 'leave_policy_id');
    }

    protected function casts(): array
    {
        return [
            'frequency' => LeaveAccrualFrequency::class,
            'prorate_first_year' => 'boolean',
            'prorate_work_percentage' => 'boolean',
            'work_percentage' => 'integer',
            'minimum_tenure_months' => 'integer',
            'annual_hundredths' => 'integer',
            'carryover_limit_hundredths' => 'integer',
        ];
    }
}
