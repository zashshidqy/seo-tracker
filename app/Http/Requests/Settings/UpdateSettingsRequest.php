<?php

namespace App\Http\Requests\Settings;

use App\Models\ApplicationSetting;
use App\Services\Articles\DomainAllowlistService;
use App\Services\Articles\UrlNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', ApplicationSetting::class) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'allowed_hosts' => ['nullable', 'string', 'max:4000'],
            'sitemap_url' => ['nullable', 'string', 'max:2048'],
            'crawl_timeout' => ['required', 'integer', 'min:3', 'max:60'],
            'crawl_max_bytes' => ['required', 'integer', 'min:102400', 'max:20971520'],
            'crawl_max_redirects' => ['required', 'integer', 'min:0', 'max:10'],
            'crawl_concurrency' => ['required', 'integer', 'min:1', 'max:5'],
            'crawl_delay_ms' => ['required', 'integer', 'min:100', 'max:10000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $sitemapUrl = trim((string) $this->input('sitemap_url', ''));

            if ($sitemapUrl === '') {
                return;
            }

            $normalizer = app(UrlNormalizer::class);
            $allowlistService = app(DomainAllowlistService::class);
            $submittedHosts = $allowlistService->sanitizeHostList((string) $this->input('allowed_hosts', ''));

            try {
                $normalized = $normalizer->normalize($sitemapUrl);
            } catch (\InvalidArgumentException $exception) {
                $validator->errors()->add('sitemap_url', $exception->getMessage());

                return;
            }

            if (! $allowlistService->isHostAllowed($normalizer->extractHost($normalized), $submittedHosts)) {
                $validator->errors()->add('sitemap_url', 'URL sitemap harus berada pada salah satu host di domain allowlist.');
            }
        });
    }
}
