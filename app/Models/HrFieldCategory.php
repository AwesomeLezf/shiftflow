<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name'])]
class HrFieldCategory extends Model
{
    /** @return HasMany<HrField, $this> */
    public function fields(): HasMany
    {
        return $this->hasMany(HrField::class);
    }
}
