<?php

namespace App\Models;

use App\Enums\AiAnalysisStatus;
use App\Enums\AiRequestType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'article_id',
    'user_id',
    'provider',
    'model',
    'request_type',
    'prompt_version',
    'input_hash',
    'included_gsc_queries',
    'from_cache',
    'credit_consumed',
    'result_json',
    'input_tokens',
    'output_tokens',
    'total_tokens',
    'status',
    'error_code',
    'error_message',
    'duration_ms',
])]
class AiSeoAnalysis extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'request_type' => AiRequestType::class,
            'status' => AiAnalysisStatus::class,
            'included_gsc_queries' => 'boolean',
            'from_cache' => 'boolean',
            'credit_consumed' => 'boolean',
            'result_json' => 'array',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'total_tokens' => 'integer',
            'duration_ms' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Article, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
