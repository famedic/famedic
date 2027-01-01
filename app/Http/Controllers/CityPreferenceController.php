<?php

namespace App\Http\Controllers;

use App\Models\CityCoverageWaitlist;
use App\Services\CityCoverageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

class CityPreferenceController extends Controller
{
    public function update(Request $request, CityCoverageService $cityService)
    {
        $validated = $request->validate([
            'city' => ['nullable', 'string', 'max:60'],
        ]);

        $cityInput = $validated['city'] ?? null;
        $matchedCity = $cityInput ? $cityService->findCity($cityInput) : null;
        $cookieValue = $matchedCity ? $matchedCity['slug'] : 'none';

        // Persist in user profile state column when logged in & matched
        $user = $request->user();
        if ($user && $matchedCity) {
            $stateCode = $cityService->stateCodeForCity($matchedCity['slug']);
            if ($stateCode && $user->state !== $stateCode) {
                $user->forceFill(['state' => $stateCode])->save();
            }
        }

        $cookie = Cookie::make(
            name: CityCoverageService::COOKIE_NAME,
            value: $cookieValue,
            minutes: 60 * 24 * 180,
            path: '/',
            domain: null,
            secure: $request->isSecure(),
            httpOnly: false,
            raw: false,
            sameSite: 'lax',
        );

        if ($request->expectsJson()) {
            return response()->json([
                'selectedCity' => $matchedCity['slug'] ?? null,
                'city' => $matchedCity,
            ])->withCookie($cookie);
        }

        return back()->withCookie($cookie);
    }

    public function waitlist(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'city_name' => ['required', 'string', 'min:2', 'max:120'],
            'state_name' => ['nullable', 'string', 'max:120'],
        ]);

        CityCoverageWaitlist::firstOrCreate(
            [
                'email' => strtolower(trim($validated['email'])),
                'city_name' => trim($validated['city_name']),
            ],
            [
                'state_name' => $validated['state_name'] ?? null,
                'ip_address' => $request->ip(),
            ]
        );

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Te avisaremos en cuanto lleguemos a ' . trim($validated['city_name']) . '.',
            ]);
        }

        return back()->with('success', 'Te avisaremos en cuanto lleguemos a ' . trim($validated['city_name']) . '.');
    }
}
