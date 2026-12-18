<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['team_id', 'location_id', 'scope_key'])]
class LeaveApprovalWorkflow extends Model
{
    /** @return HasMany<LeaveApprovalWorkflowVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(LeaveApprovalWorkflowVersion::class);
    }

    /** @return HasOne<LeaveApprovalWorkflowVersion, $this> */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(LeaveApprovalWorkflowVersion::class)->ofMany('number', 'max');
    }
}
