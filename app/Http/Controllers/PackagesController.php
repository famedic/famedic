<?php

namespace App\Http\Controllers;

use App\Services\CityCoverageService;
use App\Services\HomePageContentService;
use App\Services\PackagesCatalogService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PackagesController extends Controller
{
    public function index(
        Request $request,
        CityCoverageService $cityService,
        PackagesCatalogService $packagesService,
        HomePageContentService $homeContentService,
    ) {
        $queryCity = $request->query('ciudad');
        $uncoveredCity = null;
        $activeCitySlug = null;

        if (is_string($queryCity) && trim($queryCity) !== '') {
            $lower = strtolower(trim($queryCity));
            if (in_array($lower, ['todas', 'todos', 'all', 'mexico', 'none'], true)) {
                $activeCitySlug = null;
            } else {
                $matched = $cityService->findCity($queryCity);
                if ($matched) {
                    $activeCitySlug = $matched['slug'];
                } else {
                    $uncoveredCity = trim($queryCity);
                }
            }
        } else {
            $activeCitySlug = $cityService->resolveSelectedCitySlug($request);
        }

        $activeCity = $activeCitySlug ? $cityService->findCity($activeCitySlug) : null;
        $coords = $cityService->resolveCoords($request);
        $packages = $uncoveredCity ? [] : $packagesService->getPackages($activeCitySlug, $coords['lat'], $coords['lng']);
        $packageGroups = $uncoveredCity ? [] : $packagesService->getPackageGroups($packages);
        $nearestCities = $cityService->getNearestCities(null, null, 2);

        $shell = $homeContentService->getPublicPayload();

        return Inertia::render('Packages/Index', [
            'homeShell' => [
                'header' => $shell['sections']['header']['content'] ?? ($shell['sections']['header'] ?? []),
                'footer' => $shell['sections']['footer']['content'] ?? ($shell['sections']['footer'] ?? []),
            ],
            'activeCity' => $activeCity,
            'uncoveredCity' => $uncoveredCity,
            'nearestCities' => $nearestCities,
            'packages' => $packages,
            'packageGroups' => $packageGroups,
            'subcategories' => PackagesCatalogService::SUBCATEGORIES,
            'initialView' => in_array($request->query('vista'), ['catalogo', 'mismo', 'comparar'], true)
                ? $request->query('vista')
                : 'catalogo',
            'initialSubcategory' => (string) $request->query('categoria', 'todos'),
            'initialSearch' => (string) $request->query('q', ''),
        ]);
    }
}
