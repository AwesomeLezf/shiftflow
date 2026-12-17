<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['leave_policy_version_id', 'employee_profile_id', 'recorded_by_user_id', 'as_of', 'fingerprint', 'inputs', 'result'])]
class LeavePolicyCalculation extends Model
{
    /** @return BelongsTo<LeavePolicyVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(LeavePolicyVersion::class, 'leave_policy_version_id');
    }

    /** @return BelongsTo<EmployeeProfile, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeProfile::class, 'employee_profile_id');
    }

    protected function casts(): array
    {
        return ['inputs' => 'array', 'result' => 'array'];
    }
}
