<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property array{search?: string|null, team?: int|null, position?: int|null, status?: string|null} $filters
 * @property list<string> $columns
 */
#[Fillable(['user_id', 'name', 'filters', 'columns'])]
class EmployeeSavedView extends Model
{
    public const COLUMNS = ['position', 'teams', 'role', 'status', 'location'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'columns' => 'array'];
    }
}
