<?php

namespace App\Services\Blog;

use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use App\Support\Blog\HealthEducationIcons;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Datos públicos del blog (tarjetas, detalle, categorías y perfiles).
 * Nunca incluye datos de la cuenta administradora (correo, teléfono, ids internos de usuario).
 */
class BlogPresenter
{
    public function __construct(
        private readonly BlogContentRenderer $renderer,
        private readonly BlogMediaService $media,
        private readonly BlogRichText $richText,
    ) {}

    public function card(BlogArticle $article): array
    {
        $article->loadMissing(['category', 'author', 'cover']);

        return [
            'id' => $article->id,
            'title' => $article->title,
            'slug' => $article->slug,
            'url' => route('blog.show', $article->slug),
            'excerpt' => $article->excerpt,
            'published_at' => $article->published_at?->toIso8601String(),
            'published_label' => $this->dateLabel($article->published_at),
            'published_short' => $article->published_at?->copy()->timezone(config('app.timezone'))->locale('es')->isoFormat('D MMM YYYY'),
            'reading_minutes' => $this->renderer->readingMinutes($article->blocks()),
            'category' => $this->categoryLink($article->category),
            'author' => $article->author ? ['name' => $article->author->display_name] : null,
            'cover' => $this->cover($article, 'card', true),
        ];
    }

    /**
     * @param  bool  $allowPrivateMedia  true en vista previa autorizada y en artículos visibles
     */
    public function detail(BlogArticle $article, bool $allowPrivateMedia): array
    {
        $article->loadMissing(['category', 'author.photo', 'cover']);
        $url = route('blog.show', $article->slug);
        $title = (string) ($article->title ?: 'Sin título');

        return [
            ...$this->card($article),
            'title' => $title,
            'url' => $url,
            'updated_at' => $article->updated_at?->toIso8601String(),
            'cover' => $this->cover($article, 'content', $allowPrivateMedia),
            'author' => $this->authorSummary($article->author, $allowPrivateMedia),
            'blocks' => $this->renderer->render($article->blocks(), $allowPrivateMedia),
            'share' => [
                'url' => $url,
                'title' => $title,
                'whatsapp_url' => 'https://wa.me/?text='.rawurlencode($title.' '.$url),
                'facebook_url' => 'https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($url),
                'x_url' => 'https://twitter.com/intent/tweet?url='.rawurlencode($url).'&text='.rawurlencode($title),
            ],
        ];
    }

    public function categoryLink(?BlogCategory $category): ?array
    {
        if (! $category) {
            return null;
        }

        return [
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
            'icon' => HealthEducationIcons::icon($category->icon),
            'color' => HealthEducationIcons::color($category->color),
            'url' => $category->is_active ? route('blog.category', $category->slug) : null,
        ];
    }

    public function category(BlogCategory $category): array
    {
        return [
            ...$this->categoryLink($category),
            'description' => $category->description,
        ];
    }

    public function authorSummary(?BlogAuthorProfile $author, bool $allowPrivateMedia = false): ?array
    {
        if (! $author) {
            return null;
        }

        return [
            'name' => $author->display_name,
            'headline' => $author->headline,
            'bio' => $author->bio,
            'photo' => $this->authorPhoto($author, $allowPrivateMedia),
            // Sólo se enlaza un perfil activo.
            'url' => $author->is_active ? route('blog.author', $author->slug) : null,
        ];
    }

    public function author(BlogAuthorProfile $author): array
    {
        return [
            'name' => $author->display_name,
            'slug' => $author->slug,
            'headline' => $author->headline,
            'bio' => $author->bio,
            'photo' => $this->authorPhoto($author, false),
            'url' => route('blog.author', $author->slug),
        ];
    }

    public function plainExcerpt(BlogArticle $article, int $limit = 160): string
    {
        $text = $article->excerpt ?: $this->renderer->plainText($article->blocks());

        return Str::limit(trim(preg_replace('/\s+/u', ' ', (string) $text)), $limit, '…');
    }

    private function cover(BlogArticle $article, string $variant, bool $allowPrivate): ?array
    {
        $url = $this->media->url($article->cover, $variant, $allowPrivate);

        return $url ? [
            'url' => $url,
            'alt' => (string) ($article->cover_alt ?? ''),
            'width' => $variant === 'card' ? 800 : $article->cover?->width,
            'height' => $variant === 'card' ? 450 : $article->cover?->height,
        ] : null;
    }

    private function authorPhoto(BlogAuthorProfile $author, bool $allowPrivate): ?array
    {
        $url = $this->media->url($author->photo, 'avatar', $allowPrivate);

        return $url ? ['url' => $url, 'alt' => $author->photo_alt ?: 'Foto de '.$author->display_name] : null;
    }

    public function dateLabel(?CarbonInterface $date): ?string
    {
        return $date?->copy()->timezone(config('app.timezone'))->locale('es')->isoFormat('D [de] MMMM [de] YYYY');
    }
}
