<?php

namespace App\Http\Controllers;

use App\Services\HomePageContentService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class WelcomeController extends Controller
{
    public function __invoke(Request $request, HomePageContentService $contentService)
    {
        return Inertia::render('Welcome', [
            'homeContent' => $contentService->getPublicPayload(),
        ]);
    }
}
