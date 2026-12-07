<?php

namespace App\Services\Seo\Rules;

use App\Enums\CheckStatus;
use App\Services\Articles\UrlNormalizer;
use App\Services\Seo\Rules\Content\ContentH1Rule;
use App\Services\Seo\Rules\Content\ContentHeadingHierarchyRule;
use App\Services\Seo\Rules\Content\ContentMainRule;
use App\Services\Seo\Rules\Image\ImageAltRule;
use App\Services\Seo\Rules\Image\ImageDimensionsRule;
use App\Services\Seo\Rules\Keyword\KeywordBodyRule;
use App\Services\Seo\Rules\Keyword\KeywordDescriptionRule;
use App\Services\Seo\Rules\Keyword\KeywordH1Rule;
use App\Services\Seo\Rules\Keyword\KeywordSlugRule;
use App\Services\Seo\Rules\Keyword\KeywordTitleRule;
use App\Services\Seo\Rules\Link\LinkInternalRule;
use App\Services\Seo\Rules\Link\LinkValidityRule;
use App\Services\Seo\Rules\Metadata\MetaCanonicalRule;
use App\Services\Seo\Rules\Metadata\MetaDescriptionRule;
use App\Services\Seo\Rules\Metadata\MetaOpenGraphRule;
use App\Services\Seo\Rules\Metadata\MetaTitleRule;
use App\Services\Seo\Rules\Technical\TechHttpRule;
use App\Services\Seo\Rules\Technical\TechIndexabilityRule;
use App\Services\Seo\Rules\Technical\TechRobotsRule;
use App\Services\Seo\Rules\Technical\TechSitemapRule;
use App\Services\Seo\Rules\Technical\TechUrlRule;
use Throwable;

class RuleRegistry
{
    /** @var list<SeoRuleInterface> */
    private array $rules;

    /**
     * @param  list<SeoRuleInterface>|null  $rules
     */
    public function __construct(?UrlNormalizer $normalizer = null, ?array $rules = null)
    {
        $urlNormalizer = $normalizer ?? new UrlNormalizer;

        $this->rules = $rules ?? [
            // Metadata (25)
            new MetaTitleRule,
            new MetaDescriptionRule,
            new MetaCanonicalRule($urlNormalizer),
            new MetaOpenGraphRule,
            // Content Structure (20)
            new ContentH1Rule,
            new ContentHeadingHierarchyRule,
            new ContentMainRule,
            // Keyword Optimization (15)
            new KeywordTitleRule,
            new KeywordH1Rule,
            new KeywordDescriptionRule,
            new KeywordBodyRule,
            new KeywordSlugRule,
            // Image Optimization (10)
            new ImageAltRule,
            new ImageDimensionsRule,
            // Link Optimization (10)
            new LinkInternalRule,
            new LinkValidityRule,
            // Technical SEO (20)
            new TechHttpRule,
            new TechRobotsRule,
            new TechIndexabilityRule($urlNormalizer),
            new TechSitemapRule,
            new TechUrlRule,
        ];
    }

    /**
     * @return list<SeoRuleInterface>
     */
    public function rules(): array
    {
        return $this->rules;
    }

    public function totalBaselineWeight(): float
    {
        return array_sum(array_map(
            static fn (SeoRuleInterface $rule): float => $rule->weight(),
            $this->rules
        ));
    }

    /**
     * Run every registered rule safely; rule exceptions become CheckStatus::Error (never FAIL).
     *
     * @return list<RuleEvaluation>
     */
    public function evaluateAll(RuleContext $context): array
    {
        $evaluations = [];

        foreach ($this->rules as $rule) {
            try {
                $evaluations[] = $rule->evaluate($context);
            } catch (Throwable) {
                $evaluations[] = new RuleEvaluation(
                    checkKey: $rule->key(),
                    category: $rule->category(),
                    status: CheckStatus::Error,
                    scoreAwarded: 0.0,
                    scorePossible: 0.0,
                    message: 'Terjadi kesalahan internal saat menjalankan rule pemeriksaan ini.',
                    recommendation: 'Periksa log aplikasi dan jalankan audit ulang.',
                    details: ['rule_error' => true],
                );
            }
        }

        return $evaluations;
    }
}
