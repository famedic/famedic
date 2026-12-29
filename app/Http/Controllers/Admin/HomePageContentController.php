<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HomePageArticle;
use App\Models\HomePagePackage;
use App\Models\HomePageReview;
use App\Models\HomePageSection;
use App\Models\HomePageSlide;
use App\Models\HomePageStudy;
use App\Services\HomePageContentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomePageContentController extends Controller
{
    public function __construct(
        private readonly HomePageContentService $contentService,
    ) {}

    public function index(): Response
    {
        if (HomePageSection::count() === 0) {
            $this->contentService->seedDefaults(false);
        }

        return Inertia::render('Admin/HomeContent/Index', [
            'homeContent' => $this->contentService->getAdminPayload(),
            'blogCatalog' => app(\App\Services\HomeRecentArticlesService::class)->adminCatalog(),
            'publicUrl' => route('welcome'),
        ]);
    }

    public function updateSection(Request $request, string $key): RedirectResponse
    {
        $defaults = HomePageContentService::defaultSections();
        abort_unless(array_key_exists($key, $defaults), 404);

        $validated = $request->validate([
            'is_active' => ['sometimes', 'boolean'],
            'content' => ['required', 'array'],
        ]);

        HomePageSection::updateOrCreate(
            ['key' => $key],
            [
                'title' => $defaults[$key]['title'],
                'content' => $validated['content'],
                'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
                'updated_by' => $request->user()?->id,
            ]
        );

        return redirect()->route('admin.home-content.index')->flashMessage('Sección "' . $defaults[$key]['title'] . '" actualizada correctamente.');
    }

    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,gif,svg'],
        ]);

        $url = $this->contentService->storeUploadedImage($request->file('image'));

        return response()->json(['url' => $url]);
    }

    public function storeSlide(Request $request): RedirectResponse
    {
        $data = $this->validateSlide($request);
        if ($request->hasFile('image')) {
            $data['image_path'] = $this->contentService->storeUploadedImage($request->file('image'));
        }
        unset($data['image']);
        HomePageSlide::create($data);

        return redirect()->route('admin.home-content.index')->flashMessage('Slide agregado correctamente.');
    }

    public function updateSlide(Request $request, HomePageSlide $slide): RedirectResponse
    {
        $data = $this->validateSlide($request);
        if ($request->hasFile('image')) {
            $data['image_path'] = $this->contentService->storeUploadedImage($request->file('image'));
        }
        unset($data['image']);
        $slide->update($data);

        return redirect()->route('admin.home-content.index')->flashMessage('Slide actualizado correctamente.');
    }

    public function destroySlide(HomePageSlide $slide): RedirectResponse
    {
        $slide->delete();

        return redirect()->route('admin.home-content.index')->flashMessage('Slide eliminado.');
    }

    public function storeStudy(Request $request): RedirectResponse
    {
        $data = $this->validateStudy($request);
        if ($request->hasFile('image')) {
            $data['image_path'] = $this->contentService->storeUploadedImage($request->file('image'));
        }
        unset($data['image']);
        HomePageStudy::create($data);

        return redirect()->route('admin.home-content.index')->flashMessage('Estudio agregado correctamente.');
    }

    public function updateStudy(Request $request, HomePageStudy $study): RedirectResponse
    {
        $data = $this->validateStudy($request);
        if ($request->hasFile('image')) {
            $data['image_path'] = $this->contentService->storeUploadedImage($request->file('image'));
        }
        unset($data['image']);
        $study->update($data);

        return redirect()->route('admin.home-content.index')->flashMessage('Estudio actualizado correctamente.');
    }

    public function destroyStudy(HomePageStudy $study): RedirectResponse
    {
        $study->delete();

        return redirect()->route('admin.home-content.index')->flashMessage('Estudio eliminado.');
    }

    public function storePackage(Request $request): RedirectResponse
    {
        $data = $this->validatePackage($request);
        if ($request->hasFile('image')) {
            $data['image_path'] = $this->contentService->storeUploadedImage($request->file('image'));
        }
        unset($data['image']);
        HomePagePackage::create($data);

        return redirect()->route('admin.home-content.index')->flashMessage('Paquete agregado correctamente.');
    }

    public function updatePackage(Request $request, HomePagePackage $package): RedirectResponse
    {
        $data = $this->validatePackage($request);
        if ($request->hasFile('image')) {
            $data['image_path'] = $this->contentService->storeUploadedImage($request->file('image'));
        }
        unset($data['image']);
        $package->update($data);

        return redirect()->route('admin.home-content.index')->flashMessage('Paquete actualizado correctamente.');
    }

    public function destroyPackage(HomePagePackage $package): RedirectResponse
    {
        $package->delete();

        return redirect()->route('admin.home-content.index')->flashMessage('Paquete eliminado.');
    }

    public function storeReview(Request $request): RedirectResponse
    {
        $data = $this->validateReview($request);
        HomePageReview::create($data);

        return redirect()->route('admin.home-content.index')->flashMessage('Reseña agregada correctamente.');
    }

    public function updateReview(Request $request, HomePageReview $review): RedirectResponse
    {
        $data = $this->validateReview($request);
        $review->update($data);

        return redirect()->route('admin.home-content.index')->flashMessage('Reseña actualizada correctamente.');
    }

    public function destroyReview(HomePageReview $review): RedirectResponse
    {
        $review->delete();

        return redirect()->route('admin.home-content.index')->flashMessage('Reseña eliminada.');
    }

    public function storeArticle(Request $request): RedirectResponse
    {
        $data = $this->validateArticle($request);
        if ($request->hasFile('image')) {
            $data['image_path'] = $this->contentService->storeUploadedImage($request->file('image'));
        }
        unset($data['image']);
        HomePageArticle::create($data);

        return redirect()->route('admin.home-content.index')->flashMessage('Artículo agregado correctamente.');
    }

    public function updateArticle(Request $request, HomePageArticle $article): RedirectResponse
    {
        $data = $this->validateArticle($request);
        if ($request->hasFile('image')) {
            $data['image_path'] = $this->contentService->storeUploadedImage($request->file('image'));
        }
        unset($data['image']);
        $article->update($data);

        return redirect()->route('admin.home-content.index')->flashMessage('Artículo actualizado correctamente.');
    }

    public function destroyArticle(HomePageArticle $article): RedirectResponse
    {
        $article->delete();

        return redirect()->route('admin.home-content.index')->flashMessage('Artículo eliminado.');
    }

    public function resetDefaults(): RedirectResponse
    {
        $this->contentService->seedDefaults(true);

        return redirect()->route('admin.home-content.index')->flashMessage('Contenido del Home restaurado a los valores originales.');
    }

    private function validateSlide(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:1000'],
            'cta_label' => ['nullable', 'string', 'max:120'],
            'cta_url' => ['nullable', 'string', 'max:500'],
            'cart_url' => ['nullable', 'string', 'max:500'],
            'image_path' => ['nullable', 'string', 'max:500'],
            'image' => ['nullable', 'image', 'max:5120'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    private function validateStudy(Request $request): array
    {
        return $request->validate([
            'badge' => ['nullable', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'category' => ['nullable', 'string', 'max:120'],
            'original_price' => ['nullable', 'string', 'max:60'],
            'price' => ['required', 'string', 'max:60'],
            'cta_label' => ['nullable', 'string', 'max:80'],
            'cta_url' => ['nullable', 'string', 'max:500'],
            'image_path' => ['nullable', 'string', 'max:500'],
            'image' => ['nullable', 'image', 'max:5120'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    private function validatePackage(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'image_path' => ['nullable', 'string', 'max:500'],
            'secondary_image_path' => ['nullable', 'string', 'max:500'],
            'image' => ['nullable', 'image', 'max:5120'],
            'items' => ['nullable'],
            'original_price' => ['nullable', 'string', 'max:60'],
            'price' => ['required', 'string', 'max:60'],
            'discount_percent' => ['nullable', 'string', 'max:30'],
            'discount_label' => ['nullable', 'string', 'max:80'],
            'cta_label' => ['nullable', 'string', 'max:80'],
            'cta_url' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['items']) && is_string($data['items'])) {
            $decoded = json_decode($data['items'], true);
            $data['items'] = is_array($decoded) ? $decoded : [];
        }

        return $data;
    }

    private function validateReview(Request $request): array
    {
        return $request->validate([
            'author_name' => ['required', 'string', 'max:120'],
            'author_initial' => ['nullable', 'string', 'max:4'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'quote' => ['required', 'string', 'max:2000'],
            'source_label' => ['nullable', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    private function validateArticle(Request $request): array
    {
        return $request->validate([
            'badge' => ['nullable', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:255'],
            'excerpt' => ['nullable', 'string', 'max:1000'],
            'image_path' => ['nullable', 'string', 'max:500'],
            'image' => ['nullable', 'image', 'max:5120'],
            'url' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
