<?php

namespace App\Services\Blog;

use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use Illuminate\Support\Str;

/**
 * Metadatos por página pública del blog. Se envían como props de Inertia y el
 * layout Blade (partials.meta-tags) los imprime en el HTML inicial.
 */
class BlogSeo
{
    public function __construct(
        private readonly BlogPresenter $presenter,
        private readonly BlogMediaService $media,
    ) {}

    public function forArticle(BlogArticle $article, bool $preview = false): array
    {
        $title = $article->seo_title ?: ($article->title ?: 'Sin título');
        $description = $article->seo_description ?: $this->presenter->plainExcerpt($article);
        $canonical = route('blog.show', $article->slug);
        $image = $this->media->url($article->cover, 'og', $preview) ?? $this->defaultImage();
        $author = $article->author;

        $structured = [
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'headline' => Str::limit((string) ($article->title ?: $title), 110, ''),
            'description' => $description,
            'image' => [$image],
            'datePublished' => ($article->published_at ?? $article->created_at)?->toIso8601String(),
            'dateModified' => $article->updated_at?->toIso8601String(),
            'inLanguage' => 'es-MX',
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $canonical],
            'url' => $canonical,
            'author' => $author ? array_filter([
                '@type' => 'Person',
                'name' => $author->display_name,
                'url' => $author->is_active ? route('blog.author', $author->slug) : null,
            ]) : ['@type' => 'Organization', 'name' => 'Famedic'],
            'publisher' => [
                '@type' => 'Organization',
                'name' => 'Famedic',
                'logo' => ['@type' => 'ImageObject', 'url' => asset('images/og/famedic-og.png')],
            ],
        ];

        if ($article->category) {
            $structured['articleSection'] = $article->category->name;
        }

        return $this->meta(
            title: $title.' | Educación en Salud Famedic',
            description: $description,
            canonical: $canonical,
            type: 'article',
            image: $image,
            imageAlt: $article->cover_alt ?: $title,
            structuredData: $structured,
            robots: $preview ? 'noindex, nofollow' : 'index, follow, max-image-preview:large',
        );
    }

    public function forIndex(int $page): array
    {
        return $this->meta(
            title: 'Educación en Salud'.($page > 1 ? " · Página {$page}" : '').' | Famedic',
            description: 'Guías, consejos y contenido confiable de especialistas sobre prevención, nutrición, bienestar y estudios de laboratorio para ti y tu familia.',
            canonical: route('blog.index', $page > 1 ? ['page' => $page] : []),
            structuredData: [
                '@context' => 'https://schema.org',
                '@type' => 'Blog',
                'name' => 'Educación en Salud Famedic',
                'url' => route('blog.index'),
                'inLanguage' => 'es-MX',
            ],
        );
    }

    public function forCategory(BlogCategory $category, int $page): array
    {
        return $this->meta(
            title: $category->name.($page > 1 ? " · Página {$page}" : '').' | Educación en Salud Famedic',
            description: Str::limit($category->description ?: "Artículos y guías de {$category->name} en Educación en Salud de Famedic.", 160, '…'),
            canonical: route('blog.category', array_filter(['slug' => $category->slug, 'page' => $page > 1 ? $page : null])),
        );
    }

    public function forAuthor(BlogAuthorProfile $author, int $page): array
    {
        return $this->meta(
            title: $author->display_name.($page > 1 ? " · Página {$page}" : '').' | Educación en Salud Famedic',
            description: Str::limit($author->bio ?: "Artículos de {$author->display_name} en Educación en Salud de Famedic.", 160, '…'),
            canonical: route('blog.author', array_filter(['slug' => $author->slug, 'page' => $page > 1 ? $page : null])),
            type: 'profile',
            image: $this->media->url($author->photo, 'og') ?? $this->defaultImage(),
            structuredData: [
                '@context' => 'https://schema.org',
                '@type' => 'ProfilePage',
                'mainEntity' => ['@type' => 'Person', 'name' => $author->display_name, 'description' => $author->bio],
            ],
        );
    }

    public function forArticles(int $page, ?string $search = null): array
    {
        $meta = $this->meta(
            title: ($search ? "Resultados para “{$search}”" : 'Todos los artículos').($page > 1 ? " · Página {$page}" : '').' | Educación en Salud Famedic',
            description: 'Artículos y guías de salud de Famedic: prevención, nutrición, bienestar, salud mental y estudios de laboratorio.',
            canonical: route('blog.articles', $page > 1 ? ['page' => $page] : []),
        );

        // Las páginas de búsqueda no se indexan.
        return $search ? [...$meta, 'robots' => 'noindex, follow'] : $meta;
    }

    public function forTopics(): array
    {
        return $this->meta(
            title: 'Temas de salud | Educación en Salud Famedic',
            description: 'Explora por temas: prevención, estudios y laboratorio, nutrición, bienestar, salud general, salud infantil y salud mental.',
            canonical: route('blog.topics'),
        );
    }

    private function meta(
        string $title,
        string $description,
        string $canonical,
        string $type = 'website',
        ?string $image = null,
        ?string $imageAlt = null,
        ?array $structuredData = null,
        string $robots = 'index, follow',
    ): array {
        $image ??= $this->defaultImage();

        return [
            'meta_title' => $title,
            'description' => $description,
            'canonical_url' => $canonical,
            'robots' => $robots,
            'og_type' => $type,
            'og_site_name' => 'Famedic',
            'og_url' => $canonical,
            'og_title' => $title,
            'og_description' => $description,
            'og_image' => $image,
            'og_image_alt' => $imageAlt ?? $title,
            'twitter_card' => 'summary_large_image',
            'twitter_title' => $title,
            'twitter_description' => $description,
            'twitter_image' => $image,
            'structured_data' => $structuredData,
        ];
    }

    private function defaultImage(): string
    {
        return asset('images/og/famedic-og.png');
    }
}
