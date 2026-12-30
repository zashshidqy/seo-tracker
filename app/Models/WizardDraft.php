<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WizardDraft extends Model
{
    protected $fillable = [
        'user_id',
        'company_id',
        'wizard_key',
        'current_step',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'current_step' => 'integer',
            'payload' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public static function forUser(?User $user, string $wizardKey): ?self
    {
        if (! $user) {
            return null;
        }

        return static::query()
            ->where('user_id', $user->id)
            ->where('wizard_key', $wizardKey)
            ->first();
    }

    public static function clearFor(?User $user, string $wizardKey): void
    {
        if (! $user) {
            return;
        }

        static::query()
            ->where('user_id', $user->id)
            ->where('wizard_key', $wizardKey)
            ->delete();
    }
}
