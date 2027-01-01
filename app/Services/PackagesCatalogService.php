<?php

namespace App\Services;

use App\Models\LaboratoryTest;
use App\Models\LaboratoryTestCategory;
use Illuminate\Support\Collection;

class PackagesCatalogService
{
    public const SUBCATEGORIES = [
        ['key' => 'todos', 'label' => 'Todos'],
        ['key' => 'checkups', 'label' => 'Check-ups'],
        ['key' => 'diabetico', 'label' => 'Diabético'],
        ['key' => 'mujer', 'label' => 'Mujer'],
        ['key' => 'hombre', 'label' => 'Hombre'],
        ['key' => 'tiroides', 'label' => 'Tiroides'],
        ['key' => 'lipidos', 'label' => 'Lípidos'],
        ['key' => 'prenatal', 'label' => 'Prenatal'],
    ];

    public const GROUP_LABELS = [
        'perfil-diabetico' => 'Paquete Perfil Diabético',
        'checkup-general' => 'Check-up General Preventivo',
        'checkup-mujer' => 'Check-up Mujer Completo',
        'checkup-hombre' => 'Check-up Hombre 40+',
        'perfil-tiroideo' => 'Perfil Tiroideo Completo',
        'perfil-lipidos' => 'Perfil de Lípidos y Cardiovascular',
        'perfil-prenatal' => 'Perfil Prenatal Integral',
        'checkup-ejecutivo' => 'Check-up Ejecutivo 24+',
    ];

    public function __construct(
        private readonly CityCoverageService $cityCoverageService,
    ) {}

    /**
     * Returns all formatted packages, optionally filtered to brands present in $citySlug.
     */
    public function getPackages(?string $citySlug = null, ?float $userLat = null, ?float $userLng = null): array
    {
        $city = $citySlug ? $this->cityCoverageService->findCity($citySlug) : null;
        $cities = $this->cityCoverageService->getCities();

        $categoryId = LaboratoryTestCategory::query()
            ->where('name', 'Chequeos y Paquetes')
            ->value('id');

        $query = LaboratoryTest::query()
            ->where(function ($q) use ($categoryId) {
                $q->where('is_featured_package', true);
                if ($categoryId) {
                    $q->orWhere('laboratory_test_category_id', $categoryId);
                }
            })
            ->whereNotNull('famedic_price_cents')
            ->where('famedic_price_cents', '>', 0);

        if ($city) {
            $query->whereIn('brand', $city['brands']);
        }

        $tests = $query
            ->orderByDesc('is_featured_package')
            ->orderBy('famedic_price_cents')
            ->get();

        // Map brand -> cities where brand operates
        $brandCities = [];
        foreach ($cities as $c) {
            foreach ($c['brands'] as $b) {
                $brandCities[$b][] = [
                    'slug' => $c['slug'],
                    'shortName' => $c['shortName'],
                    'storeCount' => $c['brandStoreCounts'][$b] ?? 0,
                ];
            }
        }

        return $tests->map(function (LaboratoryTest $test) use ($city, $brandCities, $userLat, $userLng) {
            $brandVal = $test->brand instanceof \BackedEnum ? $test->brand->value : (string) $test->brand;
            $brandMetaMap = CityCoverageService::brandMetaMap();
            $brandMeta = $brandMetaMap[$brandVal] ?? [
                'value' => $brandVal,
                'label' => ucfirst($brandVal),
                'fullName' => ucfirst($brandVal),
                'color' => '#2A9BD8',
            ];

            $publicCents = (int) ($test->public_price_cents ?: $test->famedic_price_cents);
            $famedicCents = (int) $test->famedic_price_cents;
            $discountPct = $publicCents > $famedicCents && $publicCents > 0
                ? (int) round((($publicCents - $famedicCents) / $publicCents) * 100)
                : 0;

            $studies = is_array($test->feature_list)
                ? array_values(array_filter(array_map('trim', $test->feature_list)))
                : [];

            $storeCount = $city
                ? (int) ($city['brandStoreCounts'][$brandVal] ?? 0)
                : array_sum(array_column($brandCities[$brandVal] ?? [], 'storeCount'));

            $sampleBranch = $city
                ? ($this->cityCoverageService->nearestBranchForBrand($city['slug'], $brandVal, $userLat, $userLng))
                : (($brandCities[$brandVal][0]['shortName'] ?? 'México'));

            $deliveryHours = $test->results_delivery_hours ?? 24;
            $deliveryLabel = $test->results_delivery_label ?: ($deliveryHours <= 12 ? 'Mismo día' : ($deliveryHours <= 24 ? '24 horas' : '48 horas'));

            $subcat = $test->package_subcategory ?: 'checkups';

            return [
                'id' => $test->id,
                'gdaId' => $test->gda_id,
                'brand' => $brandVal,
                'brandLabel' => $brandMeta['label'],
                'brandFullName' => $brandMeta['fullName'],
                'brandColor' => $brandMeta['color'],
                'brandLogoUrl' => $brandMeta['logoUrl'] ?? null,
                'name' => $test->name,
                'description' => $test->description,
                'studies' => $studies,
                'indications' => $test->indications,
                'publicPriceCents' => $publicCents,
                'famedicPriceCents' => $famedicCents,
                'publicPrice' => (int) round($publicCents / 100),
                'famedicPrice' => (int) round($famedicCents / 100),
                'discountPercent' => $discountPct,
                'packageGroupKey' => $test->package_group_key,
                'packageGroupLabel' => $test->package_group_key ? (self::GROUP_LABELS[$test->package_group_key] ?? $test->name) : null,
                'subcategory' => $subcat,
                'fastingHours' => $test->fasting_hours,
                'resultsDeliveryHours' => $deliveryHours,
                'resultsDeliveryLabel' => $deliveryLabel,
                'homeSamplingAvailable' => (bool) $test->home_sampling_available,
                'homeSamplingPriceCents' => $test->home_sampling_price_cents,
                'requiresAppointment' => (bool) $test->requires_appointment,
                'isFeatured' => (bool) $test->is_featured_package,
                'storeCount' => $storeCount,
                'sampleBranch' => $sampleBranch,
                'availableCities' => $brandCities[$brandVal] ?? [],
                'detailUrl' => "/laboratory-tests/{$test->id}",
            ];
        })->values()->all();
    }

    /**
     * Build groups for "Mismo paquete en distintos laboratorios".
     */
    public function getPackageGroups(array $packages): array
    {
        $grouped = [];
        foreach ($packages as $pkg) {
            $key = $pkg['packageGroupKey'];
            if (! $key) {
                continue;
            }
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'key' => $key,
                    'label' => self::GROUP_LABELS[$key] ?? $pkg['name'],
                    'items' => [],
                ];
            }
            // Keep one best (featured/cheapest) representative per brand inside a group
            $brand = $pkg['brand'];
            if (! isset($grouped[$key]['items'][$brand]) || $pkg['isFeatured']) {
                $grouped[$key]['items'][$brand] = $pkg;
            }
        }

        $result = [];
        foreach ($grouped as $key => $g) {
            $items = array_values($g['items']);
            usort($items, fn ($a, $b) => $a['famedicPriceCents'] <=> $b['famedicPriceCents']);
            $result[] = [
                'key' => $key,
                'label' => $g['label'],
                'items' => $items,
            ];
        }

        return $result;
    }

    /**
     * Curated highlights for the Home page ("Los más buscados" / "Conoce nuestros paquetes").
     */
    public function getHomeCityHighlights(?string $citySlug = null): array
    {
        $packages = array_values(array_filter(
            $this->getPackages($citySlug),
            fn (array $p) => $p['isFeatured']
        ));

        if (empty($packages)) {
            $packages = $this->getPackages($citySlug);
        }

        // Pick diverse packages across brands/groups (up to 6)
        $picked = [];
        $seenGroups = [];
        foreach ($packages as $p) {
            $g = $p['packageGroupKey'] ?: ('id-' . $p['id']);
            if (isset($seenGroups[$g]) && count($packages) > 6) {
                continue;
            }
            $seenGroups[$g] = true;
            $picked[] = $p;
            if (count($picked) >= 6) {
                break;
            }
        }

        return $picked;
    }
}
