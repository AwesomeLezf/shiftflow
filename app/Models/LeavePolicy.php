<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['leave_type_id', 'name'])]
class LeavePolicy extends Model
{
    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    /** @return BelongsTo<LeaveType, $this> */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    /** @return HasMany<LeavePolicyVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(LeavePolicyVersion::class);
    }

    /** @return HasOne<LeavePolicyVersion, $this> */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(LeavePolicyVersion::class)->ofMany('effective_from', 'max');
    }
}
