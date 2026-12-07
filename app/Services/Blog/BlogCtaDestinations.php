<?php

namespace App\Services\Blog;

use App\Enums\LaboratoryBrand;
use App\Enums\MarketingCampaignLinkStatus;
use App\Models\LaboratoryTest;
use App\Models\LaboratoryTestCategory;
use App\Models\MarketingCampaignLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Destinos internos de los llamados a la acción del blog.
 *
 * Los CTA guardan una referencia tipada (no una URL libre) y la URL se genera
 * con las rutas reales del catálogo en cada render. Así un CTA sólo lleva al
 * destino y el usuario sigue el flujo normal de compra (carrito/checkout).
 */
class BlogCtaDestinations
{
    public const TYPES = [
        'laboratory_test' => 'Estudio de laboratorio',
        'laboratory_category' => 'Categoría de laboratorio',
        'laboratory_brand' => 'Catálogo de un laboratorio',
        'membership' => 'Membresía médica',
        'landing' => 'Landing de campaña',
        'path' => 'Otra página de Famedic',
    ];

    /** Rutas públicas a las que puede apuntar un CTA de tipo "path". */
    private const ALLOWED_PATH_ROUTES = [
        'welcome',
        'medical-attention',
        'laboratory-brand-selection',
        'laboratory-tests',
        'laboratory-tests.test',
        'laboratory-stores.index',
        'campaign-links.show',
        'blog.index',
        'blog.category',
        'blog.author',
        'blog.show',
    ];

    /**
     * Valida y normaliza el destino. Lanza InvalidArgumentException con un
     * mensaje para el editor si el destino no es válido.
     */
    public function normalize(mixed $target): array
    {
        if (! is_array($target) || ! is_string($target['type'] ?? null) || ! array_key_exists($target['type'], self::TYPES)) {
            throw new InvalidArgumentException('Selecciona un tipo de destino válido.');
        }

        return match ($target['type']) {
            'laboratory_test' => $this->normalizeLaboratoryTest($target),
            'laboratory_category' => $this->normalizeLaboratoryCategory($target),
            'laboratory_brand' => ['type' => 'laboratory_brand', 'brand' => $this->brand($target['brand'] ?? null)->value],
            'membership' => ['type' => 'membership'],
            'landing' => $this->normalizeLanding($target),
            'path' => ['type' => 'path', 'path' => $this->normalizePath($target['path'] ?? null)],
        };
    }

    /**
     * Genera la URL interna (relativa) del destino o null si ya no existe.
     *
     * @return array{href:string,type:string,type_label:string,description:string}|null
     */
    public function resolve(mixed $target): ?array
    {
        try {
            $normalized = $this->normalize($target);
        } catch (InvalidArgumentException) {
            return null;
        }

        [$href, $description] = match ($normalized['type']) {
            'laboratory_test' => $this->resolveLaboratoryTest($normalized),
            'laboratory_category' => $this->resolveLaboratoryCategory($normalized),
            'laboratory_brand' => [
                route('laboratory-tests', ['laboratory_brand' => $normalized['brand']], false),
                LaboratoryBrand::from($normalized['brand'])->label(),
            ],
            'membership' => [route('medical-attention', [], false), 'Membresía médica Famedic'],
            'landing' => $this->resolveLanding($normalized),
            'path' => [$normalized['path'], $normalized['path']],
        };

        if (! $href) {
            return null;
        }

        return [
            'href' => $href,
            'type' => $normalized['type'],
            'type_label' => self::TYPES[$normalized['type']],
            'description' => $description,
        ];
    }

    /**
     * Opciones estáticas para el selector del editor.
     */
    public function editorOptions(): array
    {
        return [
            'types' => collect(self::TYPES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'brands' => collect(LaboratoryBrand::cases())->map(fn (LaboratoryBrand $brand) => [
                'value' => $brand->value,
                'label' => $brand->label(),
            ])->values()->all(),
            'categories' => LaboratoryTestCategory::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn ($category) => ['value' => $category->id, 'label' => $category->name])->all(),
        ];
    }

    /**
     * Búsqueda para el selector (estudios y landings).
     */
    public function search(?string $query, ?string $brand = null): array
    {
        $query = $query !== null ? trim($query) : null;

        $tests = LaboratoryTest::query()
            ->when($brand, fn ($builder) => $builder->where('brand', $brand))
            ->when($query, function ($builder) use ($query) {
                $builder->where(function ($inner) use ($query) {
                    $inner->where('name', 'like', '%'.$query.'%')
                        ->orWhere('other_name', 'like', '%'.$query.'%')
                        ->orWhere('gda_id', 'like', '%'.$query.'%');
                });
            })
            ->orderBy('name')
            ->limit(15)
            ->get(['id', 'name', 'brand', 'gda_id', 'famedic_price_cents'])
            ->map(fn (LaboratoryTest $test) => [
                'target' => ['type' => 'laboratory_test', 'id' => $test->id],
                'label' => $test->name,
                'meta' => trim(($test->brand?->label() ?? '').' · '.($test->gda_id ?? ''), ' ·'),
                'href' => route('laboratory-tests.test', $test, false),
            ])->values()->all();

        $landings = MarketingCampaignLink::query()
            ->where('status', MarketingCampaignLinkStatus::Active->value)
            ->when($query, function ($builder) use ($query) {
                $builder->where(function ($inner) use ($query) {
                    $inner->where('name', 'like', '%'.$query.'%')
                        ->orWhere('slug', 'like', '%'.$query.'%')
                        ->orWhere('public_title', 'like', '%'.$query.'%');
                });
            })
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'slug', 'public_title'])
            ->map(fn (MarketingCampaignLink $link) => [
                'target' => ['type' => 'landing', 'link_id' => $link->id],
                'label' => $link->public_title ?: $link->name,
                'meta' => '/c/'.$link->slug,
                'href' => route('campaign-links.show', ['slug' => $link->slug], false),
            ])->values()->all();

        return ['tests' => $tests, 'landings' => $landings];
    }

    private function normalizeLaboratoryTest(array $target): array
    {
        $id = filter_var($target['id'] ?? null, FILTER_VALIDATE_INT);

        if (! $id || ! LaboratoryTest::whereKey($id)->exists()) {
            throw new InvalidArgumentException('El estudio seleccionado no existe en el catálogo.');
        }

        return ['type' => 'laboratory_test', 'id' => $id];
    }

    private function normalizeLaboratoryCategory(array $target): array
    {
        $brand = $this->brand($target['brand'] ?? null);
        $categoryId = filter_var($target['category_id'] ?? null, FILTER_VALIDATE_INT);

        if (! $categoryId || ! LaboratoryTestCategory::whereKey($categoryId)->exists()) {
            throw new InvalidArgumentException('La categoría de laboratorio seleccionada no existe.');
        }

        return ['type' => 'laboratory_category', 'brand' => $brand->value, 'category_id' => $categoryId];
    }

    private function normalizeLanding(array $target): array
    {
        $id = filter_var($target['link_id'] ?? null, FILTER_VALIDATE_INT);

        $link = $id ? MarketingCampaignLink::find($id) : null;

        if (! $link || $link->status === MarketingCampaignLinkStatus::Archived) {
            throw new InvalidArgumentException('La landing seleccionada no existe o está archivada.');
        }

        return ['type' => 'landing', 'link_id' => $link->id];
    }

    private function brand(mixed $value): LaboratoryBrand
    {
        $brand = is_string($value) ? LaboratoryBrand::tryFrom($value) : null;

        if (! $brand) {
            throw new InvalidArgumentException('Selecciona un laboratorio válido.');
        }

        return $brand;
    }

    public function normalizePath(mixed $value): string
    {
        $value = is_string($value) ? trim($value) : '';

        if ($value === '' || strlen($value) > 255 || preg_match('/[\s\x00-\x1F\x7F\\\\]/', $value)) {
            throw new InvalidArgumentException('Escribe una ruta interna de Famedic, por ejemplo /medical-attention.');
        }

        if (preg_match('#^https?://#i', $value)) {
            $host = strtolower((string) parse_url($value, PHP_URL_HOST));

            $port = parse_url($value, PHP_URL_PORT);
            $appPort = parse_url((string) config('app.url'), PHP_URL_PORT);

            if (! in_array($host, BlogInternalHosts::all(), true)
                || parse_url($value, PHP_URL_USER) !== null
                || ($port !== null && $port !== $appPort)) {
                throw new InvalidArgumentException('Sólo se permiten destinos dentro de Famedic.');
            }

            $path = parse_url($value, PHP_URL_PATH) ?: '/';
            $queryString = parse_url($value, PHP_URL_QUERY);
            $value = $path.($queryString ? '?'.$queryString : '');
        }

        if (! str_starts_with($value, '/') || str_starts_with($value, '//')) {
            throw new InvalidArgumentException('La ruta interna debe comenzar con "/".');
        }

        $path = (string) parse_url($value, PHP_URL_PATH);

        try {
            $route = Route::getRoutes()->match(Request::create($path, 'GET'));
        } catch (HttpException) {
            throw new InvalidArgumentException('La ruta no corresponde a una página pública de Famedic.');
        }

        if (! in_array($route->getName(), self::ALLOWED_PATH_ROUTES, true)) {
            throw new InvalidArgumentException('La ruta no corresponde a una página pública permitida (catálogo, membresías, landings o blog).');
        }

        return $value;
    }

    private function resolveLaboratoryTest(array $target): array
    {
        $test = LaboratoryTest::find($target['id']);

        return $test
            ? [route('laboratory-tests.test', $test, false), $test->name]
            : [null, null];
    }

    private function resolveLaboratoryCategory(array $target): array
    {
        $category = LaboratoryTestCategory::find($target['category_id']);

        if (! $category) {
            return [null, null];
        }

        $brand = LaboratoryBrand::from($target['brand']);

        return [
            route('laboratory-tests', ['laboratory_brand' => $brand->value, 'category' => $category->name], false),
            $category->name.' · '.$brand->label(),
        ];
    }

    private function resolveLanding(array $target): array
    {
        $link = MarketingCampaignLink::find($target['link_id']);

        if (! $link || $link->status === MarketingCampaignLinkStatus::Archived) {
            return [null, null];
        }

        return [route('campaign-links.show', ['slug' => $link->slug], false), $link->public_title ?: $link->name];
    }
}
