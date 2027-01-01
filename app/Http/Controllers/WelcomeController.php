<?php

namespace App\Http\Controllers;

use App\Services\CityCoverageService;
use App\Services\HomePageContentService;
use App\Services\PackagesCatalogService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class WelcomeController extends Controller
{
    public function __invoke(
        Request $request,
        HomePageContentService $contentService,
        CityCoverageService $cityCoverageService,
        PackagesCatalogService $packagesCatalogService,
    ) {
        $allPackages = array_values(array_filter(
            $packagesCatalogService->getPackages(null),
            fn (array $p) => $p['isFeatured']
        ));

        return Inertia::render('Welcome', [
            'homeContent' => $contentService->getPublicPayload(),
            'cityPackages' => $allPackages,
        ]);
    }
}
