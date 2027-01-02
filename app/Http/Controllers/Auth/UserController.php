<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Gender;
use App\Http\Controllers\Controller;
use App\Services\HomePageContentService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class UserController extends Controller
{
    public function __invoke(Request $request, HomePageContentService $homeContent)
    {
        $user = $request->user();
        $customer = $user->customer;

        $shell = $homeContent->getPublicPayload();

        return Inertia::render('Account', [
            'mustVerifyEmail' => ! $user->hasVerifiedEmail(),
            'mustVerifyPhone' => ! $user->phone_verified_at,
            'genders' => Gender::casesWithLabels(),
            'homeShell' => [
                'header' => $shell['sections']['header']['content'] ?? [],
                'footer' => $shell['sections']['footer']['content'] ?? [],
            ],
            'accountOverview' => [
                'addresses' => (int) ($customer?->addresses()->count() ?? 0),
                'payment_methods' => (int) ($customer
                    ? $customer->efevooTokens()->active()->excludeMockInProduction()->count()
                    : 0),
                'tax_profiles' => (int) ($customer?->taxProfiles()->count() ?? 0),
                'contacts' => (int) ($customer?->contacts()->count() ?? 0),
                'orders' => (int) ($customer
                    ? $customer->laboratoryPurchases()->count() + $customer->onlinePharmacyPurchases()->count()
                    : 0),
            ],
        ]);
    }
}
