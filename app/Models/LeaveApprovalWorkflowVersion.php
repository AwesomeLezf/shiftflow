<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @phpstan-type Routing array{approver_ids: list<int>, substitute_id: int|null}
 *
 * @property list<Routing> $steps
 * @property bool $automatic
 * @property bool $enabled
 */
#[Fillable(['number', 'automatic', 'enabled', 'steps'])]
class LeaveApprovalWorkflowVersion extends Model
{
    protected function casts(): array
    {
        return ['automatic' => 'boolean', 'enabled' => 'boolean', 'steps' => 'array'];
    }
}
