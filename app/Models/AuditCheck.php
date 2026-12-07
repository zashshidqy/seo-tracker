<?php

namespace App\Models;

use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use Database\Factories\AuditCheckFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'audit_id',
    'category',
    'check_key',
    'status',
    'score_awarded',
    'score_possible',
    'details',
    'message',
    'recommendation',
])]
class AuditCheck extends Model
{
    /** @use HasFactory<AuditCheckFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => CheckCategory::class,
            'status' => CheckStatus::class,
            'score_awarded' => 'float',
            'score_possible' => 'float',
            'details' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Audit, $this>
     */
    public function audit(): BelongsTo
    {
        return $this->belongsTo(Audit::class);
    }
}
