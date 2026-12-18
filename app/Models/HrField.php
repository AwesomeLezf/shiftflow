<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property list<string>|null $options
 * @property array<string, string> $permissions
 */
#[Fillable(['name', 'kind', 'options', 'permissions'])]
class HrField extends Model
{
    public const KINDS = ['text', 'long_text', 'date', 'single_select', 'multi_select'];

    /** @return BelongsTo<HrFieldCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(HrFieldCategory::class, 'hr_field_category_id');
    }

    /** @return HasMany<HrFieldValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(HrFieldValue::class);
    }

    protected function casts(): array
    {
        return ['options' => 'array', 'permissions' => 'array'];
    }
}
