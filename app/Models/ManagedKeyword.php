<?php

namespace App\Models;

use App\Enums\SerpDevice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ManagedKeyword extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'keyword',
        'keyword_hash',
        'active_uniqueness_key',
        'target_url',
        'target_url_hash',
        'article_id',
        'country_code',
        'location_name',
        'language_code',
        'search_depth',
        'is_active',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'search_depth' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function trackingConfigurations(): HasMany
    {
        return $this->hasMany(KeywordTrackingConfiguration::class);
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(SerpRankSnapshot::class);
    }

    public function configurationFor(SerpDevice $device): ?KeywordTrackingConfiguration
    {
        if ($this->relationLoaded('trackingConfigurations')) {
            return $this->trackingConfigurations
                ->first(static fn (KeywordTrackingConfiguration $config): bool => $config->device === $device);
        }

        return $this->trackingConfigurations()
            ->where('device', $device->value)
            ->first();
    }

    public static function hashKeyword(string $keyword): string
    {
        $normalized = preg_replace('/\s+/', ' ', mb_strtolower(trim($keyword))) ?? mb_strtolower(trim($keyword));

        return hash('sha256', $normalized);
    }

    public static function buildActiveUniquenessKey(string $keywordHash, string $countryCode = 'ID', string $languageCode = 'id'): string
    {
        return sprintf('%s|%s|%s', $keywordHash, strtoupper(trim($countryCode)), strtolower(trim($languageCode)));
    }
}
