<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\CityCoverageService;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Schema;

/**
 * Al iniciar sesión combina la ciudad elegida como invitado con la preferencia del usuario.
 * - Si el usuario ya tiene ciudad preferida, gana la preferencia y actualiza la cookie.
 * - Si no tiene preferencia y la cookie de invitado trae una ciudad, se guarda como preferencia.
 * No modifica users.state (estado de residencia).
 */
class SyncPreferredCityOnLogin
{
    public function handle(Login $event): void
    {
        $user = $event->user;

        if (! $user instanceof User || ! Schema::hasColumn('users', 'preferred_city')) {
            return;
        }

        $service = app(CityCoverageService::class);
        $cookieValue = request()->cookie(CityCoverageService::COOKIE_NAME);
        $cookieCity = null;
        if (is_string($cookieValue) && $cookieValue !== '' && $cookieValue !== 'none') {
            $cookieCity = $service->findCity($cookieValue)['slug'] ?? null;
        }

        $preference = $user->preferred_city ? ($service->findCity($user->preferred_city)['slug'] ?? null) : null;

        if ($preference) {
            if ($cookieValue !== $preference) {
                Cookie::queue(self::cityCookie($preference));
            }

            return;
        }

        if ($cookieCity) {
            $user->forceFill(['preferred_city' => $cookieCity])->save();
        }
    }

    public static function cityCookie(string $slug)
    {
        return Cookie::make(
            name: CityCoverageService::COOKIE_NAME,
            value: $slug,
            minutes: 60 * 24 * 180,
            path: '/',
            domain: null,
            secure: null,
            httpOnly: false,
            raw: false,
            sameSite: 'lax',
        );
    }
}
