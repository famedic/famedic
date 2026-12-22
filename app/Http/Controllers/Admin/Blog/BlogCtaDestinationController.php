<?php

namespace App\Http\Controllers\Admin\Blog;

use App\Enums\LaboratoryBrand;
use App\Http\Controllers\Controller;
use App\Models\BlogArticle;
use App\Services\Blog\BlogCtaDestinations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Selector de destinos de CTA: reutiliza el catálogo real (estudios,
 * categorías, membresía y landings de campañas) y sus rutas públicas.
 */
class BlogCtaDestinationController extends Controller
{
    public function __construct(private readonly BlogCtaDestinations $destinations) {}

    public function search(Request $request): JsonResponse
    {
        $this->authorize('viewAny', BlogArticle::class);

        $data = $request->validate([
            'q' => ['nullable', 'string', 'min:2', 'max:120'],
            'brand' => ['nullable', Rule::enum(LaboratoryBrand::class)],
        ]);

        return response()->json($this->destinations->search($data['q'] ?? null, $data['brand'] ?? null));
    }

    public function resolve(Request $request): JsonResponse
    {
        $this->authorize('viewAny', BlogArticle::class);

        $target = $request->input('target');

        try {
            $normalized = $this->destinations->normalize($target);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'errors' => ['target' => [$exception->getMessage()]]], 422);
        }

        return response()->json(['target' => $normalized, 'destination' => $this->destinations->resolve($normalized)]);
    }
}
