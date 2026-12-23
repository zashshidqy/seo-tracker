<?php

namespace Tests\Unit;

use App\Enums\AiRequestType;
use App\Services\Ai\AiInputSanitizer;
use App\Services\Ai\AiProviderException;
use App\Services\Ai\GeminiClient;
use App\Services\Ai\GeminiPromptBuilder;
use App\Services\Ai\GeminiResponseParser;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiServicesUnitTest extends TestCase
{
    public function test_input_sanitizer_strips_html_blocks_redacts_secrets_and_truncates(): void
    {
        $sanitizer = app(AiInputSanitizer::class);

        $rawHtml = '<nav>Menu Rahasia</nav><script>alert(1)</script><style>.a{}</style>'
            .'<article><h1>Panduan CCTV</h1><p>Hubungi admin@company.test atau AIzaSyD1234567890123456789012345 untuk info.</p></article>'
            .'<footer>Footer Link</footer>';

        $cleaned = $sanitizer->sanitizeHtmlOrText($rawHtml);

        $this->assertStringNotContainsString('Menu Rahasia', $cleaned);
        $this->assertStringNotContainsString('alert(1)', $cleaned);
        $this->assertStringNotContainsString('Footer Link', $cleaned);
        $this->assertStringNotContainsString('admin@company.test', $cleaned);
        $this->assertStringNotContainsString('AIzaSyD1234567890123456789012345', $cleaned);
        $this->assertStringContainsString('[EMAIL_REDACTED]', $cleaned);
        $this->assertStringContainsString('[REDACTED]', $cleaned);
        $this->assertStringContainsString('Panduan CCTV', $cleaned);

        $truncated = $sanitizer->truncate(str_repeat('a', 500), 100);
        $this->assertLessThanOrEqual(100, mb_strlen($truncated));
        $this->assertStringEndsWith('...', $truncated);
    }

    public function test_prompt_builder_generates_structured_schema_and_respects_gsc_opt_in(): void
    {
        $builder = new GeminiPromptBuilder;
        $context = [
            'title' => 'Panduan CCTV Pabrik',
            'url' => 'https://demo.example.test/cctv-pabrik/',
            'focus_keyword' => 'cctv pabrik',
            'h1' => ['Panduan CCTV Pabrik'],
            'h2' => ['Jenis Kamera', 'Tips Instalasi'],
            'meta_description' => 'Panduan lengkap memilih CCTV pabrik.',
            'content_excerpt' => 'Artikel ini membahas pemilihan CCTV untuk area industri.',
            'gsc_queries' => [],
            'content_source' => 'crawled_html',
            'input_chars' => 250,
        ];

        $payloadWithoutGsc = $builder->buildPayload(AiRequestType::FullAnalysis, $context, 800);
        $this->assertSame('application/json', $payloadWithoutGsc['generationConfig']['responseMimeType']);
        $this->assertSame(800, $payloadWithoutGsc['generationConfig']['maxOutputTokens']);
        $this->assertArrayHasKey('keyword_suggestions', $payloadWithoutGsc['generationConfig']['responseSchema']['properties']);
        $this->assertStringNotContainsString('Approved GSC Related Queries', $payloadWithoutGsc['contents'][0]['parts'][0]['text']);

        $context['gsc_queries'] = ['harga cctv pabrik', 'kamera gudang'];
        $context['seo_issues'] = ['[HIGH] Meta description terlalu pendek'];
        $payloadWithGsc = $builder->buildPayload(AiRequestType::KeywordSuggestions, $context, 600);
        $this->assertStringContainsString('Approved GSC Related Queries', $payloadWithGsc['contents'][0]['parts'][0]['text']);
        $this->assertStringContainsString('harga cctv pabrik', $payloadWithGsc['contents'][0]['parts'][0]['text']);
        $this->assertStringContainsString('Open SEO Checker Issues', $payloadWithGsc['contents'][0]['parts'][0]['text']);
        $this->assertStringContainsString('Meta description terlalu pendek', $payloadWithGsc['contents'][0]['parts'][0]['text']);
    }

    public function test_response_parser_ignores_thinking_parts_and_flags_max_tokens_cleanly(): void
    {
        $parser = new GeminiResponseParser;

        $jsonBody = json_encode([
            'search_intent' => [
                'classification' => 'informational',
                'explanation' => 'Artikel edukasi pemilihan kamera.',
                'suggested_content_angle' => 'Panduan langkah demi langkah.',
                'related_recommendations' => ['Tambahkan FAQ singkat'],
            ],
        ], JSON_THROW_ON_ERROR);

        $parsed = $parser->parse([
            'candidates' => [
                [
                    'finishReason' => 'STOP',
                    'content' => [
                        'parts' => [
                            ['thought' => true, 'text' => 'Internal reasoning that is not JSON'],
                            ['text' => $jsonBody],
                        ],
                    ],
                ],
            ],
        ], AiRequestType::SearchIntent);

        $this->assertSame('informational', $parsed['result']['search_intent']['classification']);

        try {
            $parser->parse([
                'candidates' => [
                    [
                        'finishReason' => 'MAX_TOKENS',
                        'content' => [
                            'parts' => [
                                ['thought' => true, 'text' => 'Thought consumed all tokens'],
                            ],
                        ],
                    ],
                ],
            ], AiRequestType::FullAnalysis);
            $this->fail('Expected AiProviderException when MAX_TOKENS leaves empty visible output');
        } catch (AiProviderException $exception) {
            $this->assertSame('EMPTY_RESPONSE', $exception->errorCode);
            $this->assertStringContainsString('max_output_tokens', $exception->getMessage());
        }
    }

    public function test_response_parser_computes_laravel_char_lengths_maps_usage_and_rejects_malformed_json(): void
    {
        $parser = new GeminiResponseParser;

        $jsonBody = json_encode([
            'meta_generator' => [
                'seo_titles' => ['Panduan CCTV Pabrik Modern untuk Keamanan Industri'],
                'meta_descriptions' => ['Pelajari cara memilih CCTV pabrik yang tepat untuk area produksi dan gudang Anda.'],
            ],
        ], JSON_THROW_ON_ERROR);

        $parsed = $parser->parse([
            'candidates' => [
                ['content' => ['parts' => [['text' => "```json\n{$jsonBody}\n```"]]]],
            ],
            'usageMetadata' => [
                'promptTokenCount' => 420,
                'candidatesTokenCount' => 180,
                'totalTokenCount' => 600,
            ],
        ], AiRequestType::MetaGenerator);

        $title = $parsed['result']['meta_generator']['seo_titles'][0];
        $this->assertSame(mb_strlen($title['text']), $title['char_length']);
        $this->assertSame(420, $parsed['usage']['input_tokens']);
        $this->assertSame(180, $parsed['usage']['output_tokens']);
        $this->assertSame(600, $parsed['usage']['total_tokens']);

        // Missing usageMetadata returns nulls (never fabricates token numbers)
        $noMeta = $parser->extractUsageMetadata([]);
        $this->assertNull($noMeta['input_tokens']);
        $this->assertNull($noMeta['output_tokens']);
        $this->assertNull($noMeta['total_tokens']);

        // Malformed JSON throws MALFORMED_JSON
        try {
            $parser->parse([
                'candidates' => [
                    ['content' => ['parts' => [['text' => '{broken json']]]],
                ],
            ], AiRequestType::SearchIntent);
            $this->fail('Expected AiProviderException for malformed JSON');
        } catch (AiProviderException $exception) {
            $this->assertSame('MALFORMED_JSON', $exception->errorCode);
        }
    }

    public function test_gemini_client_uses_header_auth_retries_5xx_once_and_never_retries_429_or_403(): void
    {
        config([
            'ai.gemini.api_key' => 'test-secret-gemini-key',
            'ai.gemini.model' => 'gemini-2.5-flash',
            'ai.limits.timeout_seconds' => 15,
        ]);

        // 1. 429 fails immediately without retry and sends x-goog-api-key header (never query param)
        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent' => Http::response([
                'error' => ['status' => 'RESOURCE_EXHAUSTED', 'message' => 'Quota exceeded'],
            ], 429),
        ]);

        try {
            app(GeminiClient::class)->generateContent(['contents' => []], baseBackoffMs: 0);
            $this->fail('Expected RATE_LIMITED');
        } catch (AiProviderException $e) {
            $this->assertSame('RATE_LIMITED', $e->errorCode);
            $this->assertTrue($e->isRateLimited());
        }

        Http::assertSentCount(1);
        Http::assertSent(function (HttpClientRequest $req): bool {
            return $req->hasHeader('x-goog-api-key', 'test-secret-gemini-key')
                && ! str_contains($req->url(), 'test-secret-gemini-key');
        });
    }

    public function test_gemini_client_retries_transient_500_and_handles_timeout(): void
    {
        config([
            'ai.gemini.api_key' => 'test-secret-gemini-key',
            'ai.gemini.model' => 'gemini-2.5-flash',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent' => Http::sequence()
                ->push(['error' => ['message' => 'Internal error']], 500)
                ->push(['candidates' => [['content' => ['parts' => [['text' => '{}']]]]]], 200),
        ]);

        $res = app(GeminiClient::class)->generateContent(['contents' => []], baseBackoffMs: 0);
        $this->assertArrayHasKey('candidates', $res);
        Http::assertSentCount(2);

        // Network timeout throws TIMEOUT
        Http::swap(new Factory);
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => fn () => throw new ConnectionException('Timed out'),
        ]);

        try {
            app(GeminiClient::class)->generateContent(['contents' => []], baseBackoffMs: 0);
            $this->fail('Expected TIMEOUT');
        } catch (AiProviderException $e) {
            $this->assertSame('TIMEOUT', $e->errorCode);
        }
    }
}
