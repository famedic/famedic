<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use Illuminate\Http\Response;

/**
 * Sitemap público. Incluye las URLs canónicas indexables (inicio, catálogo
 * público y blog). Excluye borradores, vistas previas, rutas privadas y URLs
 * históricas (las redirecciones 301 nunca se listan).
 */
class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $urls = collect([
            ['loc' => route('welcome'), 'lastmod' => null],
            ['loc' => route('medical-attention'), 'lastmod' => null],
            ['loc' => route('laboratory-brand-selection'), 'lastmod' => null],
        ]);

        $articles = BlogArticle::query()->publiclyVisible()->orderByDesc('published_at')->get(['id', 'slug', 'updated_at', 'published_at', 'blog_category_id', 'blog_author_profile_id']);

        $urls->push(['loc' => route('blog.index'), 'lastmod' => $articles->max('updated_at')]);

        BlogCategory::query()
            ->active()
            ->whereHas('articles', fn ($query) => $query->publiclyVisible())
            ->orderBy('name')
            ->get(['id', 'slug', 'updated_at'])
            ->each(fn (BlogCategory $category) => $urls->push([
                'loc' => route('blog.category', $category->slug),
                'lastmod' => $articles->where('blog_category_id', $category->id)->max('updated_at'),
            ]));

        BlogAuthorProfile::query()
            ->active()
            ->whereHas('articles', fn ($query) => $query->publiclyVisible())
            ->orderBy('slug')
            ->get(['id', 'slug', 'updated_at'])
            ->each(fn (BlogAuthorProfile $author) => $urls->push([
                'loc' => route('blog.author', $author->slug),
                'lastmod' => $articles->where('blog_author_profile_id', $author->id)->max('updated_at'),
            ]));

        $articles->each(fn (BlogArticle $article) => $urls->push([
            'loc' => route('blog.show', $article->slug),
            'lastmod' => $article->updated_at,
        ]));

        return response()
            ->view('blog.sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
