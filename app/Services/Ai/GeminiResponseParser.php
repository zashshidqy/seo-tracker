<?php

namespace App\Services\Ai;

use App\Enums\AiRequestType;
use JsonException;

class GeminiResponseParser
{
    public const VALID_INTENTS = ['informational', 'navigational', 'commercial', 'transactional'];

    /**
     * Parse Gemini API raw response JSON into normalized structured SEO recommendations
     * and exact provider token usage metadata (never fabricating missing usage numbers).
     *
     * @param  array<string, mixed>  $rawPayload
     * @return array{
     *     result: array<string, mixed>,
     *     usage: array{input_tokens: ?int, output_tokens: ?int, total_tokens: ?int}
     * }
     *
     * @throws AiProviderException
     */
    public function parse(array $rawPayload, AiRequestType $requestType): array
    {
        $usage = $this->extractUsageMetadata($rawPayload);

        $candidates = $rawPayload['candidates'] ?? null;
        if (! is_array($candidates) || $candidates === []) {
            $blockReason = (string) ($rawPayload['promptFeedback']['blockReason'] ?? '');
            if ($blockReason !== '') {
                throw new AiProviderException(
                    'EMPTY_RESPONSE',
                    "Respons Gemini diblokir oleh filter keamanan provider ({$blockReason}).",
                    200,
                    false
                );
            }

            throw new AiProviderException('EMPTY_RESPONSE', 'Gemini mengembalikan respons kosong tanpa kandidat hasil.', 200, false);
        }

        $parts = $candidates[0]['content']['parts'] ?? null;
        if (! is_array($parts) || $parts === []) {
            throw new AiProviderException('EMPTY_RESPONSE', 'Kandidat Gemini tidak berisi teks output.', 200, false);
        }

        $rawText = '';
        foreach ($parts as $part) {
            if (! is_array($part) || ! empty($part['thought'])) {
                continue;
            }
            if (isset($part['text']) && is_string($part['text'])) {
                $rawText .= $part['text'];
            }
        }

        $finishReason = strtoupper((string) ($candidates[0]['finishReason'] ?? ''));

        $trimmed = $this->stripCodeFences(trim($rawText));
        if ($trimmed === '') {
            $message = $finishReason === 'MAX_TOKENS'
                ? 'Output Gemini terpotong karena batas max_output_tokens terlalu kecil.'
                : 'Teks output Gemini kosong.';

            throw new AiProviderException('EMPTY_RESPONSE', $message, 200, false);
        }

        try {
            $decoded = json_decode($trimmed, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $message = $finishReason === 'MAX_TOKENS'
                ? 'Respons JSON Gemini terpotong akibat batas token output (MAX_TOKENS).'
                : 'Respons AI tidak berupa JSON terstruktur yang valid.';

            throw new AiProviderException('MALFORMED_JSON', $message, 200, false);
        }

        if (! is_array($decoded)) {
            throw new AiProviderException('MALFORMED_JSON', 'Struktur JSON dari Gemini tidak sesuai ekspektasi.', 200, false);
        }

        return [
            'result' => $this->normalizeSections($decoded, $requestType),
            'usage' => $usage,
        ];
    }

    /**
     * Extract provider token usage strictly as nullable ints (never fabricating missing counts).
     *
     * @param  array<string, mixed>  $rawPayload
     * @return array{input_tokens: ?int, output_tokens: ?int, total_tokens: ?int}
     */
    public function extractUsageMetadata(array $rawPayload): array
    {
        $meta = $rawPayload['usageMetadata'] ?? null;
        if (! is_array($meta)) {
            return [
                'input_tokens' => null,
                'output_tokens' => null,
                'total_tokens' => null,
            ];
        }

        $input = isset($meta['promptTokenCount']) && is_numeric($meta['promptTokenCount'])
            ? max(0, (int) $meta['promptTokenCount'])
            : null;
        $output = isset($meta['candidatesTokenCount']) && is_numeric($meta['candidatesTokenCount'])
            ? max(0, (int) $meta['candidatesTokenCount'])
            : null;
        $total = isset($meta['totalTokenCount']) && is_numeric($meta['totalTokenCount'])
            ? max(0, (int) $meta['totalTokenCount'])
            : (($input !== null && $output !== null) ? $input + $output : null);

        return [
            'input_tokens' => $input,
            'output_tokens' => $output,
            'total_tokens' => $total,
        ];
    }

    /**
     * @param  array<string, mixed>  $decoded
     * @return array<string, mixed>
     */
    private function normalizeSections(array $decoded, AiRequestType $requestType): array
    {
        $result = [
            'ai_disclaimer' => 'Hasil di bawah merupakan rekomendasi AI berbasis konten artikel dan BUKAN data faktual Google (tanpa estimasi volume pencarian, KD, CPC, atau ranking).',
        ];

        $needs = match ($requestType) {
            AiRequestType::KeywordSuggestions => ['keyword_suggestions'],
            AiRequestType::SearchIntent => ['search_intent'],
            AiRequestType::MetaGenerator => ['meta_generator'],
            AiRequestType::ContentOptimization => ['content_optimization'],
            AiRequestType::FullAnalysis => ['keyword_suggestions', 'search_intent', 'meta_generator', 'content_optimization'],
        };

        if (in_array('keyword_suggestions', $needs, true)) {
            $kw = is_array($decoded['keyword_suggestions'] ?? null) ? $decoded['keyword_suggestions'] : $decoded;
            $result['keyword_suggestions'] = [
                'primary_keyword' => trim((string) ($kw['primary_keyword'] ?? '')),
                'secondary_keywords' => $this->normalizeStringList($kw['secondary_keywords'] ?? [], 8),
                'semantic_keywords' => $this->normalizeStringList($kw['semantic_keywords'] ?? [], 8),
                'relevance_explanation' => trim((string) ($kw['relevance_explanation'] ?? '')),
                'suggested_placement' => $this->normalizeStringList($kw['suggested_placement'] ?? [], 8),
                'supporting_topics' => $this->normalizeStringList($kw['supporting_topics'] ?? [], 8),
            ];
        }

        if (in_array('search_intent', $needs, true)) {
            $intent = is_array($decoded['search_intent'] ?? null) ? $decoded['search_intent'] : $decoded;
            $rawClass = strtolower(trim((string) ($intent['classification'] ?? 'informational')));
            $classification = in_array($rawClass, self::VALID_INTENTS, true) ? $rawClass : 'informational';

            $result['search_intent'] = [
                'classification' => $classification,
                'explanation' => trim((string) ($intent['explanation'] ?? '')),
                'suggested_content_angle' => trim((string) ($intent['suggested_content_angle'] ?? '')),
                'related_recommendations' => $this->normalizeStringList($intent['related_recommendations'] ?? [], 6),
            ];
        }

        if (in_array('meta_generator', $needs, true)) {
            $meta = is_array($decoded['meta_generator'] ?? null) ? $decoded['meta_generator'] : $decoded;
            $titles = $this->normalizeStringList($meta['seo_titles'] ?? [], 3);
            $descriptions = $this->normalizeStringList($meta['meta_descriptions'] ?? [], 3);

            // Character lengths are always calculated deterministically by Laravel (mb_strlen).
            $result['meta_generator'] = [
                'seo_titles' => array_map(static fn (string $text): array => [
                    'text' => $text,
                    'char_length' => mb_strlen($text),
                ], $titles),
                'meta_descriptions' => array_map(static fn (string $text): array => [
                    'text' => $text,
                    'char_length' => mb_strlen($text),
                ], $descriptions),
            ];
        }

        if (in_array('content_optimization', $needs, true)) {
            $content = is_array($decoded['content_optimization'] ?? null) ? $decoded['content_optimization'] : $decoded;
            $result['content_optimization'] = [
                'recommended_headings' => $this->normalizeStringList($content['recommended_headings'] ?? [], 10),
                'topical_gaps' => $this->normalizeStringList($content['topical_gaps'] ?? [], 8),
                'recommended_structure' => $this->normalizeStringList($content['recommended_structure'] ?? [], 10),
                'supporting_topics' => $this->normalizeStringList($content['supporting_topics'] ?? [], 8),
                'improvements' => $this->normalizeStringList($content['improvements'] ?? [], 10),
            ];
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    private function normalizeStringList(mixed $items, int $max): array
    {
        if (! is_array($items)) {
            return [];
        }

        $clean = [];
        foreach ($items as $item) {
            if (! is_scalar($item)) {
                continue;
            }
            $value = trim((string) $item);
            if ($value !== '') {
                $clean[] = $value;
            }
            if (count($clean) >= $max) {
                break;
            }
        }

        return $clean;
    }

    private function stripCodeFences(string $text): string
    {
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $text, $matches) === 1) {
            return trim($matches[1]);
        }

        return $text;
    }
}
