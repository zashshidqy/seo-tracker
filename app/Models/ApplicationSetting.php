<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'key',
    'value',
    'type',
    'description',
    'updated_by',
])]
class ApplicationSetting extends Model
{
    public function typedValue(): mixed
    {
        return match ($this->type) {
            'integer', 'int' => (int) $this->value,
            'float' => (float) $this->value,
            'boolean', 'bool' => filter_var($this->value, FILTER_VALIDATE_BOOLEAN),
            'json', 'array' => $this->value !== null ? json_decode($this->value, true) : [],
            default => $this->value,
        };
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
