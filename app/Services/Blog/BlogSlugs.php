<?php

namespace App\Services\Blog;

use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use App\Models\BlogSlugRedirect;
use Illuminate\Support\Str;

/**
 * Slugs y redirecciones 301 de URLs históricas.
 *
 * Una redirección guarda el id del registro (no el slug destino): siempre
 * apunta a la URL vigente y nunca forma cadenas. Un slug no puede reutilizarse
 * si otro registro lo usa o lo conserva como URL histórica.
 */
class BlogSlugs
{
    public const PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public const MAX_LENGTH = 160;

    public function make(?string $value): string
    {
        $slug = Str::slug((string) $value, '-', 'es');

        return trim(Str::limit($slug, self::MAX_LENGTH, ''), '-');
    }

    public function isValid(string $slug): bool
    {
        return $slug !== '' && strlen($slug) <= self::MAX_LENGTH && preg_match(self::PATTERN, $slug) === 1;
    }

    public function articleSlugAvailable(string $slug, ?int $articleId = null): bool
    {
        $usedByArticle = BlogArticle::query()
            ->where('slug', $slug)
            ->when($articleId, fn ($q) => $q->whereKeyNot($articleId))
            ->exists();

        $reservedByRedirect = BlogSlugRedirect::query()
            ->where('subject_type', BlogSlugRedirect::ARTICLE)
            ->where('old_slug', $slug)
            ->when($articleId, fn ($q) => $q->where('subject_id', '!=', $articleId))
            ->exists();

        return ! $usedByArticle && ! $reservedByRedirect;
    }

    public function categorySlugAvailable(string $slug, ?int $categoryId = null): bool
    {
        $used = BlogCategory::query()
            ->where('slug', $slug)
            ->when($categoryId, fn ($q) => $q->whereKeyNot($categoryId))
            ->exists();

        $reserved = BlogSlugRedirect::query()
            ->where('subject_type', BlogSlugRedirect::CATEGORY)
            ->where('old_slug', $slug)
            ->when($categoryId, fn ($q) => $q->where('subject_id', '!=', $categoryId))
            ->exists();

        return ! $used && ! $reserved;
    }

    public function uniqueArticleSlug(string $base, ?int $articleId = null): string
    {
        return $this->unique($base ?: 'articulo', fn (string $slug) => $this->articleSlugAvailable($slug, $articleId));
    }

    public function uniqueCategorySlug(string $base, ?int $categoryId = null): string
    {
        return $this->unique($base ?: 'categoria', fn (string $slug) => $this->categorySlugAvailable($slug, $categoryId));
    }

    public function uniqueAuthorSlug(string $base, ?int $profileId = null): string
    {
        return $this->unique($base ?: 'autor', fn (string $slug) => ! BlogAuthorProfile::query()
            ->where('slug', $slug)
            ->when($profileId, fn ($q) => $q->whereKeyNot($profileId))
            ->exists());
    }

    /**
     * Registra la URL anterior y libera el slug nuevo si era histórico del mismo registro.
     */
    public function recordChange(string $subjectType, int $subjectId, string $oldSlug, string $newSlug): void
    {
        if ($oldSlug === $newSlug) {
            return;
        }

        BlogSlugRedirect::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->where('old_slug', $newSlug)
            ->delete();

        BlogSlugRedirect::query()->updateOrCreate(
            ['subject_type' => $subjectType, 'old_slug' => $oldSlug],
            ['subject_id' => $subjectId],
        );
    }

    public function forgetCurrent(string $subjectType, int $subjectId, string $slug): void
    {
        BlogSlugRedirect::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->where('old_slug', $slug)
            ->delete();
    }

    public function redirectTarget(string $subjectType, string $oldSlug): ?int
    {
        $id = BlogSlugRedirect::query()
            ->where('subject_type', $subjectType)
            ->where('old_slug', $oldSlug)
            ->value('subject_id');

        return $id ? (int) $id : null;
    }

    private function unique(string $base, callable $available): string
    {
        $base = Str::limit($base, self::MAX_LENGTH - 6, '');
        $base = rtrim($base, '-');
        $slug = $base;
        $i = 2;

        while (! $available($slug)) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
