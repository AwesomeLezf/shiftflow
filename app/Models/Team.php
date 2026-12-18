<?php

namespace App\Models;

use App\Enums\EmployeeRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** @property string $name */
#[Fillable(['name'])]
class Team extends Model
{
    /** @return BelongsToMany<EmployeeProfile, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(EmployeeProfile::class)->withPivot('is_manager');
    }

    /** @return BelongsToMany<EmployeeProfile, $this> */
    public function managers(): BelongsToMany
    {
        return $this->members()->wherePivot('is_manager', true)
            ->where('is_active', true)->where('role', EmployeeRole::TeamManager);
    }
}
