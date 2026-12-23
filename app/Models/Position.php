<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $name
 * @property int $minimum_staffing
 */
#[Fillable(['name', 'minimum_staffing'])]
class Position extends Model
{
    protected function casts(): array
    {
        return ['minimum_staffing' => 'integer'];
    }
}
