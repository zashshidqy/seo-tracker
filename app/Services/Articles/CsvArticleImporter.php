<?php

namespace App\Services\Articles;

use App\Enums\ArticleSource;
use App\Enums\FocusKeywordSource;
use App\Models\Article;
use App\Models\User;
use App\Services\ActivityLogger;
use SplFileObject;

class CsvArticleImporter
{
    public const MAX_ROWS = 500;

    public function __construct(
        private readonly UrlNormalizer $normalizer,
        private readonly DomainAllowlistService $allowlistService,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Import articles from a CSV file path with allowlist enforcement and duplicate detection.
     *
     * @return array{
     *     imported: int,
     *     skipped_duplicate: int,
     *     invalid: int,
     *     errors: list<array{line: int, url: string, reason: string}>
     * }
     */
    public function importFromPath(string $filePath, User $actor, ?string $ipAddress = null): array
    {
        $summary = [
            'imported' => 0,
            'skipped_duplicate' => 0,
            'invalid' => 0,
            'errors' => [],
        ];

        $file = new SplFileObject($filePath, 'r');
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::DROP_NEW_LINE);

        $headerMap = null;
        $lineNumber = 0;
        $processedDataRows = 0;
        $seenHashesInBatch = [];

        foreach ($file as $row) {
            $lineNumber++;

            if (! is_array($row) || (count($row) === 1 && trim((string) ($row[0] ?? '')) === '')) {
                continue;
            }

            if ($headerMap === null) {
                $normalizedHeaders = array_map(
                    static fn (mixed $col): string => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $col))),
                    $row
                );

                if (in_array('url', $normalizedHeaders, true)) {
                    $headerMap = array_flip($normalizedHeaders);

                    continue;
                }

                // Headerless CSV fallback: col 0 = url, col 1 = title, col 2 = focus_keyword.
                $headerMap = ['url' => 0, 'title' => 1, 'focus_keyword' => 2];
            }

            if ($processedDataRows >= self::MAX_ROWS) {
                $summary['invalid']++;
                $summary['errors'][] = [
                    'line' => $lineNumber,
                    'url' => '',
                    'reason' => 'Batas maksimal '.self::MAX_ROWS.' baris per import CSV tercapai.',
                ];

                break;
            }

            $processedDataRows++;
            $rawUrl = trim((string) ($row[$headerMap['url'] ?? 0] ?? ''));
            $title = isset($headerMap['title']) ? trim((string) ($row[$headerMap['title']] ?? '')) : '';
            $focusKeyword = isset($headerMap['focus_keyword']) ? trim((string) ($row[$headerMap['focus_keyword']] ?? '')) : '';

            if ($rawUrl === '') {
                $summary['invalid']++;
                $summary['errors'][] = [
                    'line' => $lineNumber,
                    'url' => '',
                    'reason' => 'Kolom URL kosong.',
                ];

                continue;
            }

            try {
                $normalizedUrl = $this->normalizer->normalize($rawUrl);
            } catch (\InvalidArgumentException $exception) {
                $summary['invalid']++;
                $summary['errors'][] = [
                    'line' => $lineNumber,
                    'url' => mb_substr($rawUrl, 0, 200),
                    'reason' => $exception->getMessage(),
                ];

                continue;
            }

            $host = $this->normalizer->extractHost($normalizedUrl);
            if (! $this->allowlistService->isHostAllowed($host)) {
                $summary['invalid']++;
                $summary['errors'][] = [
                    'line' => $lineNumber,
                    'url' => mb_substr($normalizedUrl, 0, 200),
                    'reason' => 'Host URL di luar domain allowlist yang disetujui.',
                ];

                continue;
            }

            $hash = Article::hashNormalizedUrl($normalizedUrl);

            if (isset($seenHashesInBatch[$hash]) || Article::withTrashed()->where('normalized_url_hash', $hash)->exists()) {
                $summary['skipped_duplicate']++;

                continue;
            }

            $cleanKeyword = $focusKeyword !== '' ? mb_substr($focusKeyword, 0, 255) : null;

            Article::query()->create([
                'created_by' => $actor->id,
                'title' => $title !== '' ? mb_substr($title, 0, 500) : null,
                'url' => $rawUrl,
                'normalized_url' => $normalizedUrl,
                'normalized_url_hash' => $hash,
                'focus_keyword' => $cleanKeyword,
                'focus_keyword_source' => $cleanKeyword !== null ? FocusKeywordSource::Manual : FocusKeywordSource::None,
                'manual_focus_keyword' => $cleanKeyword,
                'source' => ArticleSource::Csv,
                'is_active' => true,
            ]);

            $seenHashesInBatch[$hash] = true;
            $summary['imported']++;
        }

        $this->activityLogger->log(
            action: 'articles.imported.csv',
            actor: $actor,
            metadata: [
                'imported' => $summary['imported'],
                'skipped_duplicate' => $summary['skipped_duplicate'],
                'invalid' => $summary['invalid'],
            ],
            ipAddress: $ipAddress
        );

        return $summary;
    }
}
