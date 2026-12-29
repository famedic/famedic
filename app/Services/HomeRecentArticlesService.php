<?php

namespace App\Services;

use App\Models\BlogArticle;
use App\Models\BlogCategory;
use App\Services\Blog\BlogMediaService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Artículos que se muestran en la sección "Artículos recientes" del home.
 *
 * Por defecto toma los últimos artículos publicados de Educación en Salud
 * (tabla blog_articles). Si el admin elige el modo manual, o si todavía no
 * hay artículos publicados, se usa la lista manual del editor del home.
 */
class HomeRecentArticlesService
{
    public const CACHE_VERSION_KEY = 'home_recent_articles_version';

    private const CACHE_TTL_SECONDS = 300;

    public const FALLBACK_IMAGE = '/images/home-redesign/stack-3.webp';

    public const DEFAULT_BADGE = 'ARTÍCULO DE SALUD';

    public function __construct(private readonly BlogMediaService $media) {}

    /**
     * @param  array  $settings  contenido de la sección articles_header
     * @param  array  $manualArticles  lista manual (home_page_articles) ya filtrada a visibles
     */
    public function resolve(array $settings, array $manualArticles): array
    {
        $source = ($settings['source'] ?? 'auto') === 'manual' ? 'manual' : 'auto';

        if ($source === 'manual') {
            return $manualArticles;
        }

        try {
            $auto = $this->latestPublished($settings);
        } catch (Throwable $e) {
            report($e);
            $auto = [];
        }

        return $auto !== [] ? $auto : $manualArticles;
    }

    public function latestPublished(array $settings): array
    {
        if (! Schema::hasTable('blog_articles')) {
            return [];
        }

        $limit = max(1, min(6, (int) ($settings['limit'] ?? 2)));
        $categoryId = ! empty($settings['category_id']) ? (int) $settings['category_id'] : null;
        $pinned = array_values(array_unique(array_filter(array_map('intval', (array) ($settings['pinned_ids'] ?? [])))));

        $version = (int) Cache::get(self::CACHE_VERSION_KEY, 1);
        $cacheKey = 'home_recent_articles:'.$version.':'.md5(json_encode([$limit, $categoryId, $pinned]));

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($limit, $categoryId, $pinned) {
            $columns = ['id', 'title', 'slug', 'cover_media_id', 'cover_alt', 'blog_category_id', 'published_at', 'status'];

            $selected = collect();
            if ($pinned !== []) {
                $found = BlogArticle::query()
                    ->publiclyVisible()
                    ->whereIn('id', $pinned)
                    ->select($columns)
                    ->with(['category:id,name', 'cover'])
                    ->get()
                    ->keyBy('id');
                foreach ($pinned as $id) {
                    if ($found->has($id)) {
                        $selected->push($found->get($id));
                    }
                }
            }

            if ($selected->count() < $limit) {
                $fill = BlogArticle::query()
                    ->publiclyVisible()
                    ->when($categoryId, fn ($q) => $q->where('blog_category_id', $categoryId))
                    ->when($selected->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $selected->pluck('id')->all()))
                    ->select($columns)
                    ->with(['category:id,name', 'cover'])
                    ->orderByDesc('published_at')
                    ->orderByDesc('id')
                    ->limit($limit - $selected->count())
                    ->get();
                $selected = $selected->concat($fill);
            }

            return $selected->take($limit)->values()->map(fn (BlogArticle $a) => $this->toCard($a))->all();
        });
    }

    private function toCard(BlogArticle $article): array
    {
        $image = null;
        try {
            $image = $this->media->url($article->cover, 'card', true);
        } catch (Throwable $e) {
            $image = null;
        }

        $category = $article->category?->name;

        return [
            'id' => 'blog-'.$article->id,
            'blog_article_id' => $article->id,
            'badge' => $category ? mb_strtoupper($category, 'UTF-8') : self::DEFAULT_BADGE,
            'title' => (string) $article->title,
            'excerpt' => null,
            'image_path' => $image ?: self::FALLBACK_IMAGE,
            'image_alt' => (string) ($article->cover_alt ?: $article->title),
            'url' => route('blog.show', $article->slug),
            'published_at' => $article->published_at?->toIso8601String(),
            'is_active' => true,
        ];
    }

    /** Datos para el editor del home: categorías y artículos publicados para elegir. */
    public function adminCatalog(): array
    {
        try {
            if (! Schema::hasTable('blog_articles')) {
                return ['categories' => [], 'articles' => [], 'published_count' => 0];
            }

            $articles = BlogArticle::query()
                ->publiclyVisible()
                ->select(['id', 'title', 'slug', 'cover_media_id', 'blog_category_id', 'published_at', 'status'])
                ->with(['category:id,name', 'cover'])
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->limit(300)
                ->get()
                ->map(function (BlogArticle $a) {
                    $image = null;
                    try {
                        $image = $this->media->url($a->cover, 'thumb', true);
                    } catch (Throwable $e) {
                        $image = null;
                    }

                    return [
                        'id' => $a->id,
                        'title' => (string) $a->title,
                        'category_id' => $a->blog_category_id,
                        'category' => $a->category?->name,
                        'published_label' => $a->published_at?->copy()->timezone(config('app.timezone'))->locale('es')->isoFormat('D MMM YYYY'),
                        'image' => $image,
                        'url' => route('blog.show', $a->slug),
                    ];
                })
                ->values()
                ->all();

            $categories = BlogCategory::query()
                ->orderBy('name')
                ->get(['id', 'name', 'is_active'])
                ->map(fn (BlogCategory $c) => ['id' => $c->id, 'name' => $c->name, 'is_active' => (bool) $c->is_active])
                ->values()
                ->all();

            return [
                'categories' => $categories,
                'articles' => $articles,
                'published_count' => BlogArticle::query()->publiclyVisible()->count(),
            ];
        } catch (Throwable $e) {
            report($e);

            return ['categories' => [], 'articles' => [], 'published_count' => 0];
        }
    }

    public static function bumpCacheVersion(): void
    {
        try {
            if (! Cache::has(self::CACHE_VERSION_KEY)) {
                Cache::forever(self::CACHE_VERSION_KEY, 2);

                return;
            }
            Cache::increment(self::CACHE_VERSION_KEY);
        } catch (Throwable $e) {
            // La caché expira sola en pocos minutos.
        }
    }
}
