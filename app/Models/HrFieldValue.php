<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property array{value: string|list<string>}|null $payload */
#[Fillable(['employee_profile_id', 'payload'])]
class HrFieldValue extends Model
{
    /** @return HasMany<HrFieldChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(HrFieldChange::class);
    }

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
