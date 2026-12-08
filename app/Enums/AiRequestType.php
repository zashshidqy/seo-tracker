<?php

namespace App\Enums;

enum AiRequestType: string
{
    case FullAnalysis = 'full_analysis';
    case KeywordSuggestions = 'keyword_suggestions';
    case SearchIntent = 'search_intent';
    case MetaGenerator = 'meta_generator';
    case ContentOptimization = 'content_optimization';

    public function label(): string
    {
        return match ($this) {
            self::FullAnalysis => 'Analisis Lengkap (Keyword, Intent, Meta & Konten)',
            self::KeywordSuggestions => 'AI Keyword Suggestions',
            self::SearchIntent => 'Search Intent Analysis',
            self::MetaGenerator => 'AI Meta & Title Generator',
            self::ContentOptimization => 'Content Optimization Suggestions',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::FullAnalysis => 'Analisis Lengkap',
            self::KeywordSuggestions => 'Keyword Suggestions',
            self::SearchIntent => 'Search Intent',
            self::MetaGenerator => 'Meta & Title',
            self::ContentOptimization => 'Content Optimization',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
