<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array{value: string|list<string>}|null $previous
 * @property array{value: string|list<string>}|null $current
 */
#[Fillable(['actor_user_id', 'previous', 'current'])]
class HrFieldChange extends Model
{
    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    protected function casts(): array
    {
        return ['previous' => 'array', 'current' => 'array'];
    }
}
