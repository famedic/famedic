<?php

namespace App\Http\Controllers\Admin\Blog;

use App\Http\Controllers\Controller;
use App\Models\BlogArticle;
use App\Models\BlogCategory;
use App\Services\Blog\BlogContentValidator;
use App\Services\Blog\BlogCtaDestinations;
use App\Services\Blog\BlogMediaService;
use App\Services\Blog\BlogPresenter;
use App\Services\Blog\HealthEducationHome;
use App\Support\Blog\BlogAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Admin: Home / Banners de Educación en Salud.
 */
class HealthEducationHomeController extends Controller
{
    public function __construct(
        private readonly HealthEducationHome $home,
        private readonly BlogMediaService $media,
        private readonly BlogCtaDestinations $destinations,
    ) {}

    public function edit(Request $request, BlogPresenter $presenter)
    {
        abort_unless(BlogAccess::canManageAll($request->user()), 403);

        return Inertia::render('Admin/Blog/Home/Edit', [
            'home' => $this->home->editorData(),
            'defaults' => HealthEducationHome::defaults(),
            'articles' => BlogArticle::query()->publiclyVisible()->with('category')
                ->orderByDesc('published_at')->limit(200)->get()
                ->map(fn (BlogArticle $article) => [
                    'value' => $article->id,
                    'label' => $article->title,
                    'category' => $article->category?->name,
                ])->all(),
            'maxRecommended' => HealthEducationHome::MAX_RECOMMENDED,
            'ctaOptions' => $this->destinations->editorOptions(),
            'mediaConfig' => $this->media->editorConfig(),
            'publicUrl' => route('blog.index'),
            'capabilities' => ['manageAll' => true],
            // Datos reales para las vistas previas en vivo del editor (solo lectura).
            'previewTopics' => BlogCategory::query()
                ->active()
                ->withCount(['articles as public_articles_count' => fn ($query) => $query->publiclyVisible()])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->limit(7)
                ->get()
                ->map(fn (BlogCategory $category) => [
                    ...$presenter->categoryLink($category),
                    'articles_count' => (int) $category->public_articles_count,
                ])->all(),
            'previewArticles' => BlogArticle::query()->publiclyVisible()
                ->with(['category', 'author', 'cover'])
                ->orderByDesc('published_at')->orderByDesc('id')
                ->limit(200)->get()
                ->map(fn (BlogArticle $article) => $presenter->card($article))->values()->all(),
        ]);
    }

    public function update(Request $request, BlogContentValidator $validator)
    {
        abort_unless(BlogAccess::canManageAll($request->user()), 403);

        $rules = collect(HealthEducationHome::TEXT_FIELDS)
            ->map(fn (int $max) => ['nullable', 'string', 'max:'.$max])
            ->all();

        $data = $request->validate([
            ...$rules,
            'hero_media_id' => ['nullable', 'integer'],
            'recommended_article_ids' => ['nullable', 'array', 'max:'.HealthEducationHome::MAX_RECOMMENDED],
            'recommended_article_ids.*' => ['integer'],
            'article_cta_target' => ['nullable', 'array'],
        ]);

        $this->home->save($data, $request->user(), $validator);

        return redirect()->route('admin.blog.home.edit')->flashMessage('Home de Educación en Salud actualizado.');
    }
}
