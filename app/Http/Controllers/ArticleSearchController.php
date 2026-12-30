<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Services\Tenancy\TenantContextService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ArticleSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Article::class);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:20'],
            'has_audits' => ['nullable', 'boolean'],
        ]);

        $search = trim((string) ($validated['q'] ?? ''));
        $perPage = (int) ($validated['per_page'] ?? 10);
        $hasAuditsOnly = $request->boolean('has_audits', false);

        $activeCompany = app(TenantContextService::class)->resolveActiveCompany($request->user(), $request);

        $query = Article::query()
            ->publishedPosts()
            ->when($activeCompany !== null, static fn ($q) => $q->where('company_id', $activeCompany->id))
            ->when($hasAuditsOnly, static fn ($q) => $q->whereHas('audits'))
            ->when($search !== '', static function ($q) use ($search): void {
                $like = '%'.$search.'%';
                $q->where(static function ($nested) use ($like): void {
                    $nested->where('title', 'like', $like)
                        ->orWhere('normalized_url', 'like', $like)
                        ->orWhere('url', 'like', $like)
                        ->orWhere('focus_keyword', 'like', $like);
                });
            })
            ->orderByDesc('updated_at')
            ->orderBy('title')
            ->select([
                'id',
                'title',
                'url',
                'normalized_url',
                'focus_keyword',
                'focus_keyword_source',
            ]);

        $paginator = $query->paginate($perPage);

        $items = $paginator->getCollection()->map(static function (Article $article): array {
            $resolvedUrl = (string) ($article->normalized_url ?: $article->url);
            $path = trim((string) parse_url($resolvedUrl, PHP_URL_PATH), '/');
            $slug = $path !== '' ? basename($path) : '/';

            return [
                'id' => $article->id,
                'title' => $article->title ?: '(Tanpa Judul)',
                'url' => $resolvedUrl,
                'slug' => $slug,
                'focus_keyword' => $article->focus_keyword ? trim((string) $article->focus_keyword) : null,
                'focus_keyword_source' => $article->focus_keyword_source?->value,
                'focus_keyword_source_label' => $article->focus_keyword_source?->label(),
            ];
        })->values();

        return response()->json([
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }
}
