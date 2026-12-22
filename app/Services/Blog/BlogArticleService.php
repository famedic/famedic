<?php

namespace App\Services\Blog;

use App\Enums\BlogArticleStatus;
use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use App\Models\BlogSlugRedirect;
use App\Models\User;
use App\Support\Blog\BlogAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Guardado, publicación y retiro de artículos.
 *
 * - La cuenta que ejecuta la acción (created/updated/published_by) se registra
 *   aparte del perfil público que figura como autor.
 * - Para un Escritor el autor siempre es su propio perfil (lo decide el servidor).
 * - Los borradores pueden estar incompletos; publicar valida lo indispensable.
 */
class BlogArticleService
{
    public const ACTION_SAVE = 'save';

    public const ACTION_PUBLISH = 'publish';

    public function __construct(
        private readonly BlogSlugs $slugs,
        private readonly BlogContentValidator $validator,
        private readonly BlogMediaService $media,
        private readonly BlogAuthorProfiles $profiles,
    ) {}

    public function save(?BlogArticle $article, array $input, User $actor, string $action = self::ACTION_SAVE): BlogArticle
    {
        $article ??= new BlogArticle;
        $creating = ! $article->exists;
        $administrator = $actor->administrator;
        $manageAll = BlogAccess::canManageAll($actor);
        $publishing = $action === self::ACTION_PUBLISH;
        // Un artículo publicado se mantiene completo: guardar cambios aplica las mismas reglas.
        $strict = $publishing || $article->isPublished();

        $previousMediaIds = $creating ? [] : $article->media()->pluck('blog_media.id')->map(fn ($id) => (int) $id)->all();

        $saved = DB::transaction(function () use ($article, $input, $actor, $administrator, $manageAll, $creating, $publishing, $strict, $previousMediaIds) {
            $title = trim((string) ($input['title'] ?? ''));
            $excerpt = trim((string) ($input['excerpt'] ?? ''));

            // Autor: el Escritor no puede elegirlo.
            if ($manageAll) {
                $authorId = $input['blog_author_profile_id'] ?? ($creating ? $this->profiles->forAdministrator($administrator)->id : $article->blog_author_profile_id);
                $author = $authorId ? BlogAuthorProfile::find($authorId) : null;

                if ($authorId && ! $author) {
                    throw ValidationException::withMessages(['blog_author_profile_id' => 'El autor seleccionado no existe.']);
                }
            } else {
                $author = $creating ? $this->profiles->forAdministrator($administrator) : $article->author;
            }

            // Categoría: debe existir; una categoría inactiva sólo se conserva si ya estaba asignada.
            $categoryId = $input['blog_category_id'] ?? null;
            $category = $categoryId ? BlogCategory::find($categoryId) : null;
            if ($categoryId && (! $category || (! $category->is_active && (int) $article->blog_category_id !== (int) $category->id))) {
                throw ValidationException::withMessages(['blog_category_id' => 'Selecciona una categoría activa.']);
            }

            $slug = $this->resolveSlug($article, $creating, (string) ($input['slug'] ?? ''), $title);

            $errors = [];
            $blocks = [];
            $coverId = null;
            $coverAlt = trim((string) ($input['cover_alt'] ?? ''));

            try {
                $blocks = $this->validator->normalize($input['blocks'] ?? [], $actor, $article, $strict);
            } catch (ValidationException $exception) {
                $errors = $exception->errors();
            }

            try {
                $coverId = $this->validator->assertUsableMedia($input['cover_media_id'] ?? null, 'image', $actor, $previousMediaIds, 'cover_media_id');
            } catch (ValidationException $exception) {
                $errors = array_merge($errors, $exception->errors());
            }

            if ($strict) {
                $errors = array_merge($this->publishErrors($title, $slug, $excerpt, $author, $category, $coverId, $coverAlt), $errors);
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $oldSlug = $article->slug;

            $article->fill([
                'title' => $title !== '' ? $title : null,
                'slug' => $slug,
                'excerpt' => $excerpt !== '' ? $excerpt : null,
                'cover_media_id' => $coverId,
                'cover_alt' => $coverAlt !== '' ? $coverAlt : null,
                'blog_author_profile_id' => $author?->id,
                'blog_category_id' => $category?->id,
                'content' => ['version' => 1, 'blocks' => $blocks],
                'seo_title' => $this->nullableTrim($input['seo_title'] ?? null),
                'seo_description' => $this->nullableTrim($input['seo_description'] ?? null),
                'comments_mode' => $input['comments_mode'] ?? ($article->comments_mode ?: BlogArticle::COMMENTS_MODE_INHERIT),
                'reactions_mode' => $input['reactions_mode'] ?? ($article->reactions_mode ?: BlogArticle::REACTIONS_MODE_INHERIT),
                'updated_by_administrator_id' => $administrator->id,
            ]);

            if ($creating) {
                $article->status = BlogArticleStatus::Draft;
                $article->created_by_administrator_id = $administrator->id;
            }

            $publishedAt = $this->parseDate($input['published_at'] ?? null);

            if ($publishedAt && $article->isPublished()) {
                // Fecha de publicación editable (una fecha futura programa el artículo).
                $article->published_at = $publishedAt;
            }

            if ($publishing && ! $article->isPublished()) {
                $article->status = BlogArticleStatus::Published;
                $article->published_at = $publishedAt ?? now();
                $article->first_published_at ??= now();
                $article->published_by_administrator_id = $administrator->id;
            }

            $article->save();

            if (! $creating && $oldSlug !== $slug && $article->hasBeenPublished()) {
                $this->slugs->recordChange(BlogSlugRedirect::ARTICLE, $article->id, $oldSlug, $slug);
            } elseif (! $creating && $oldSlug !== $slug) {
                $this->slugs->forgetCurrent(BlogSlugRedirect::ARTICLE, $article->id, $slug);
            }

            $article->media()->sync(array_values(array_unique(array_filter([
                $coverId,
                ...$this->validator->mediaIds($blocks),
            ]))));

            return $article;
        });

        $currentMediaIds = $saved->media()->pluck('blog_media.id')->map(fn ($id) => (int) $id)->all();
        $this->media->syncMedia(array_merge($previousMediaIds, $currentMediaIds));

        return $saved->refresh();
    }

    public function duplicate(BlogArticle $source, User $actor): BlogArticle
    {
        $copy = DB::transaction(function () use ($source, $actor) {
            $title = trim(($source->title ?: 'Sin título').' (copia)');
            $base = $this->slugs->make(Str::limit($source->slug, 140, '').'-copia') ?: 'borrador-'.Str::lower(Str::random(8));

            $copy = $source->replicate(['published_at', 'first_published_at', 'published_by_administrator_id', 'created_by_administrator_id', 'updated_by_administrator_id']);
            $copy->forceFill([
                'title' => Str::limit($title, 200, ''),
                'slug' => $this->slugs->uniqueArticleSlug($base),
                'status' => BlogArticleStatus::Draft,
                'created_by_administrator_id' => $actor->administrator?->id,
                'updated_by_administrator_id' => $actor->administrator?->id,
            ])->save();

            $copy->media()->sync($source->media()->pluck('blog_media.id')->all());

            return $copy;
        });

        $this->media->syncMedia($copy->media()->pluck('blog_media.id'));

        return $copy;
    }

    private function parseDate(mixed $value): ?\Illuminate\Support\Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return \Illuminate\Support\Carbon::parse($value, config('app.timezone'));
        } catch (\Throwable) {
            throw ValidationException::withMessages(['published_at' => 'La fecha de publicación no es válida.']);
        }
    }

    public function unpublish(BlogArticle $article, User $actor): BlogArticle
    {
        if ($article->isPublished()) {
            $article->forceFill([
                'status' => BlogArticleStatus::Draft,
                'updated_by_administrator_id' => $actor->administrator->id,
            ])->save();
        }

        $this->media->syncMedia($article->media()->pluck('blog_media.id'));

        return $article->refresh();
    }

    public function delete(BlogArticle $article): void
    {
        $mediaIds = $article->media()->pluck('blog_media.id')->all();

        DB::transaction(function () use ($article) {
            BlogSlugRedirect::query()
                ->where('subject_type', BlogSlugRedirect::ARTICLE)
                ->where('subject_id', $article->id)
                ->delete();

            $article->media()->detach();
            $article->delete();
        });

        $this->media->syncMedia($mediaIds);
    }

    private function resolveSlug(BlogArticle $article, bool $creating, string $requested, string $title): string
    {
        $requested = trim($requested);

        if ($requested !== '') {
            if (! $this->slugs->isValid($requested)) {
                throw ValidationException::withMessages(['slug' => 'El slug sólo admite minúsculas, números y guiones (máx. 160).']);
            }

            if ($requested !== $article->slug && ! $this->slugs->articleSlugAvailable($requested, $article->id)) {
                throw ValidationException::withMessages(['slug' => 'Este slug ya está en uso o reservado por una URL anterior.']);
            }

            return $requested;
        }

        if (! $creating) {
            // Cambiar el título no cambia la URL: se conserva el slug vigente.
            return $article->slug;
        }

        $base = $this->slugs->make($title) ?: 'borrador-'.Str::lower(Str::random(8));

        return $this->slugs->uniqueArticleSlug($base);
    }

    private function publishErrors(string $title, string $slug, string $excerpt, ?BlogAuthorProfile $author, ?BlogCategory $category, ?int $coverId, string $coverAlt): array
    {
        $errors = [];

        if ($title === '') {
            $errors['title'] = 'El título es obligatorio para publicar.';
        }

        if (str_starts_with($slug, 'borrador-')) {
            $errors['slug'] = 'Define un slug definitivo antes de publicar.';
        }

        if ($excerpt === '') {
            $errors['excerpt'] = 'El resumen es obligatorio para publicar.';
        }

        if (! $author) {
            $errors['blog_author_profile_id'] = 'Asigna un autor antes de publicar.';
        }

        if (! $category) {
            $errors['blog_category_id'] = 'Selecciona una categoría antes de publicar.';
        }

        if ($coverId && $coverAlt === '') {
            $errors['cover_alt'] = 'Agrega el texto alternativo de la portada.';
        }

        return $errors;
    }

    private function nullableTrim(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }
}
