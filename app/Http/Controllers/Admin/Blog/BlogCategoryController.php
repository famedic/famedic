<?php

namespace App\Http\Controllers\Admin\Blog;

use App\Http\Controllers\Controller;
use App\Models\BlogArticle;
use App\Models\BlogCategory;
use App\Models\BlogSlugRedirect;
use App\Services\Blog\BlogSlugs;
use App\Support\Blog\BlogAccess;
use App\Support\Blog\HealthEducationIcons;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class BlogCategoryController extends Controller
{
    public function __construct(private readonly BlogSlugs $slugs) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', BlogCategory::class);

        $categories = BlogCategory::query()
            ->withCount([
                'articles',
                'articles as published_articles_count' => fn ($query) => $query->publiclyVisible(),
            ])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (BlogCategory $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description ?? '',
                'is_active' => $category->is_active,
                'icon' => HealthEducationIcons::icon($category->icon),
                'color' => HealthEducationIcons::color($category->color),
                'sort_order' => (int) $category->sort_order,
                'articles_count' => $category->articles_count,
                'published_articles_count' => $category->published_articles_count,
                'public_url' => $category->is_active ? route('blog.category', $category->slug) : null,
            ]);

        return Inertia::render('Admin/Blog/Categories/Index', [
            'categories' => $categories,
            'iconOptions' => HealthEducationIcons::options(HealthEducationIcons::ICONS),
            'colorOptions' => HealthEducationIcons::options(HealthEducationIcons::COLORS),
            'capabilities' => [
                'create' => $request->user()->can('create', BlogCategory::class),
                'delete' => BlogAccess::canManageAll($request->user()),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', BlogCategory::class);

        $data = $this->validated($request);
        $slug = $data['slug'] !== '' ? $data['slug'] : $this->slugs->uniqueCategorySlug($this->slugs->make($data['name']));

        if (! $this->slugs->categorySlugAvailable($slug)) {
            throw ValidationException::withMessages(['slug' => 'Este slug ya está en uso o reservado por una URL anterior.']);
        }

        BlogCategory::create([...$data, 'slug' => $slug]);

        return back()->flashMessage('Categoría creada.');
    }

    public function update(Request $request, BlogCategory $category)
    {
        $this->authorize('update', $category);

        $data = $this->validated($request);
        $slug = $data['slug'] !== '' ? $data['slug'] : $category->slug;

        if ($slug !== $category->slug && ! $this->slugs->categorySlugAvailable($slug, $category->id)) {
            throw ValidationException::withMessages(['slug' => 'Este slug ya está en uso o reservado por una URL anterior.']);
        }

        DB::transaction(function () use ($category, $data, $slug) {
            $oldSlug = $category->slug;
            $wasActive = $category->is_active;

            $category->update([...$data, 'slug' => $slug]);

            if ($oldSlug !== $slug) {
                $wasActive
                    ? $this->slugs->recordChange(BlogSlugRedirect::CATEGORY, $category->id, $oldSlug, $slug)
                    : $this->slugs->forgetCurrent(BlogSlugRedirect::CATEGORY, $category->id, $slug);
            }
        });

        return back()->flashMessage($category->is_active ? 'Categoría actualizada.' : 'Categoría actualizada (inactiva).');
    }

    /**
     * Sólo se elimina una categoría sin artículos; si tiene, primero se
     * reasignan a otra categoría (que hereda también su URL anterior).
     */
    public function destroy(Request $request, BlogCategory $category)
    {
        $this->authorize('delete', $category);

        $data = $request->validate([
            'reassign_to' => ['nullable', 'integer', 'exists:blog_categories,id'],
        ]);
        $targetId = isset($data['reassign_to']) ? (int) $data['reassign_to'] : null;

        if ($targetId === $category->id) {
            throw ValidationException::withMessages(['reassign_to' => 'Elige una categoría distinta.']);
        }

        $hasArticles = $category->articles()->exists();

        if ($hasArticles && ! $targetId) {
            throw ValidationException::withMessages(['reassign_to' => 'La categoría tiene artículos: desactívala o reasígnalos a otra categoría antes de eliminarla.']);
        }

        $affectedArticles = $category->articles()->pluck('id');

        DB::transaction(function () use ($category, $targetId, $hasArticles) {
            $target = $targetId ? BlogCategory::findOrFail($targetId) : null;

            if ($hasArticles) {
                BlogArticle::query()->where('blog_category_id', $category->id)->update(['blog_category_id' => $target->id]);
            }

            if ($target && $category->is_active && $target->is_active) {
                BlogSlugRedirect::query()
                    ->where('subject_type', BlogSlugRedirect::CATEGORY)
                    ->where('subject_id', $category->id)
                    ->update(['subject_id' => $target->id]);
                $this->slugs->recordChange(BlogSlugRedirect::CATEGORY, $target->id, $category->slug, $target->slug);
            } else {
                BlogSlugRedirect::query()
                    ->where('subject_type', BlogSlugRedirect::CATEGORY)
                    ->where('subject_id', $category->id)
                    ->delete();
            }

            $category->delete();
        });

        return redirect()->route('admin.blog.categories.index')->flashMessage(
            $affectedArticles->isEmpty() ? 'Categoría eliminada.' : 'Artículos reasignados y categoría eliminada.'
        );
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:160', 'regex:'.BlogSlugs::PATTERN],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['required', 'boolean'],
            'icon' => ['nullable', 'string', 'in:'.implode(',', array_keys(HealthEducationIcons::ICONS))],
            'color' => ['nullable', 'string', 'in:'.implode(',', array_keys(HealthEducationIcons::COLORS))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ], [
            'slug.regex' => 'El slug sólo admite minúsculas, números y guiones.',
        ]);

        return [
            'name' => trim($data['name']),
            'slug' => trim((string) ($data['slug'] ?? '')),
            'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
            'is_active' => (bool) $data['is_active'],
            'icon' => $data['icon'] ?? null,
            'color' => $data['color'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }
}
