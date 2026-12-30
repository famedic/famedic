<?php

namespace App\Http\Middleware;

use App\Enums\LaboratoryBrand;
use App\Models\BlogComment;
use App\Services\NotificationService;
use App\Services\Tracking\Tracking;
use App\Services\UserPurchases\PendingPurchasesQuery;
use App\Support\AppEnvironmentLabel;
use App\Support\Blog\BlogAccess;
use App\Support\FamedicPublicContactConfig;
use App\Support\MockEfevooPaymentSupport;
use App\Support\PaymentGatewayAvailability;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        if ($request->is('shared/laboratory-orders/*')) {
            return [
                ...parent::share($request),
                'ziggy' => fn () => [
                    ...(new Ziggy)->toArray(),
                    'location' => $request->url(),
                ],
                'appEnv' => app()->environment(),
                'appEnvLabel' => AppEnvironmentLabel::current(),
                'showAppEnvBadge' => AppEnvironmentLabel::shouldShowBadge(),
                'laboratoryBrands' => LaboratoryBrand::brandsData(),
            ];
        }

        return [
            ...parent::share($request),
            'blogPendingCommentsCount' => fn () => $request->is('admin/blog*') && BlogAccess::canManageAll($request->user())
                ? BlogComment::query()->where('status', BlogComment::STATUS_PENDING)->count()
                : 0,
            'auth' => [
                'user' => $request->user()
                    ? [
                        ...$request->user()->toArray(),
                        'masked_phone' => mask_phone($request->user()->phone),
                        'masked_email' => mask_email($request->user()->email),
                    ]
                    : null,
            ],
            'activeCampaignSiteTracking' => fn () => [
                'enabled' => app()->environment(['production', 'testing']),
                'email' => app()->environment(['production', 'testing']) &&
                    $request->user() &&
                    ! $request->user()->administrator
                    ? $request->user()->email
                    : null,
            ],
            ...($request->user() ? [
                'medicalAttentionSubscriptionIsActive' => $request->user()->customer?->medical_attention_subscription_is_active,
                'formattedMedicalAttentionSubscriptionExpiresAt' => $request->user()->customer?->formatted_medical_attention_subscription_expires_at,
                'medicalAttentionIdentifier' => $request->user()->customer?->medical_attention_identifier,
                'hasOdessaAfiliateAccount' => $request->user()->customer?->has_odessa_afiliate_account,
            ] : []),
            'ziggy' => fn () => [
                ...(new Ziggy)->toArray(),
                'location' => $request->url(),
            ],
            'mainNavigation' => [
                [
                    'label' => 'Atención médica',
                    'url' => route('medical-attention'),
                    'current' => Route::currentRouteName() === 'medical-attention',
                ],
                [
                    'label' => 'Laboratorios',
                    'url' => route('laboratory-brand-selection'),
                    'current' => Route::currentRouteName() === 'laboratory-brand-selection' || Route::currentRouteName() === 'laboratory-stores.index' || Route::currentRouteName() === 'laboratory-tests' || Route::currentRouteName() === 'laboratory.shopping-cart',
                ],
                [
                    'label' => 'Educación en Salud',
                    'url' => route('blog.index'),
                    'current' => str_starts_with((string) Route::currentRouteName(), 'blog.'),
                ],
                /*[
                    'label' => 'Farmacía en línea',
                    'url' => route('online-pharmacy'),
                    'current' => Route::currentRouteName() === 'online-pharmacy' || Route::currentRouteName() === 'online-pharmacy-search' || Route::currentRouteName() === 'online-pharmacy.shopping-cart',
                ],*/
            ],
            'userNavigation' => $request->user() ? $this->getUserNavigation((bool) $request->user()->administrator, (bool) $request->user()?->customer?->medical_attention_subscription_is_active) : [],
            'pendingPurchasesSummary' => fn () => $request->user()?->customer
                ? app(PendingPurchasesQuery::class)->forCustomer($request->user()->customer)['summary']
                : ['total' => 0, 'carts' => 0, 'checkouts' => 0, 'items' => 0],
            'famedicConcierge' => fn () => FamedicPublicContactConfig::conciergeForFrontend(),
            'flashMessage' => session('flashMessage'),
            'newsletterFlash' => fn () => session('newsletter'),
            'appEnv' => app()->environment(),
            'appEnvLabel' => AppEnvironmentLabel::current(),
            'showAppEnvBadge' => AppEnvironmentLabel::shouldShowBadge(),
            'medicalAttentionTrialEnabled' => (bool) config('famedic.medical_attention_trial_enabled'),
            'paymentUsesMock' => MockEfevooPaymentSupport::isMockMode(),
            'efevooPayEnabled' => fn () => PaymentGatewayAvailability::efevooPayEnabled(),
            'efevooPayMaintenanceMessage' => fn () => PaymentGatewayAvailability::efevooPayMaintenanceMessage(),
            'labResultsOtpRequired' => (bool) config('laboratory-results.otp_required', false),
            'trackingEvents' => function () {
                if (! app()->environment('production')) {
                    return [];
                }

                $trackingEvents = session()->pull('trackingEvents', []);

                if (
                    ! empty($trackingEvents) &&
                    config('services.facebook.pixel_id') &&
                    config('services.facebook.capi_token')
                ) {
                    $queueConnection = config('queue.default') === 'sync'
                        ? 'database'
                        : config('queue.default');

                    dispatch(function () use ($trackingEvents) {
                        try {
                            app(Tracking::class)->propagateEvents($trackingEvents);
                        } catch (\Throwable $e) {
                            Log::warning('Facebook CAPI request failed', [
                                'message' => $e->getMessage(),
                            ]);
                        }
                    })->onConnection($queueConnection)->afterResponse();

                    return collect($trackingEvents)
                        ->filter(fn ($e) => $e->sendToBrowser)
                        ->map(fn ($e) => $e->toBrowserPayload())
                        ->values()
                        ->all();
                }

                return [];
            },
            ...($request->user() ? ['laboratoryCarts' => $this->getLaboratoryCarts()] : []),
            'laboratoryBrands' => LaboratoryBrand::brandsData(),
            'taxRegimes' => fn () => config('taxregimes.regimes'),
            ...($request->user() ? ['onlinePharmacyCart' => $this->getOnlinePharmacyCart()] : []),
            'inAppNotificationFeed' => fn () => $this->getInAppNotificationFeed($request),
        ];
    }

    protected function getInAppNotificationFeed(Request $request): ?array
    {
        if (! $request->user()) {
            return null;
        }

        $service = app(NotificationService::class);
        $user = $request->user();

        return [
            'unreadCount' => $service->unreadCount($user),
            'items' => $service->recentForUser($user, 20)->map(fn ($n) => [
                'id' => $n->id,
                'type' => $n->type,
                'title' => $n->title,
                'message' => $n->message,
                'action_url' => $n->action_url,
                'is_read' => (bool) $n->is_read,
                'created_at' => $n->created_at?->toIso8601String(),
            ])->all(),
        ];
    }

    protected function getUserNavigation(bool $admin = false, bool $family = false)
    {
        $userNavigation = [
            [
                'label' => 'Mi cuenta',
                'url' => route('user.edit'),
                'icon' => 'UserCircleIcon',
                'current' => Route::currentRouteName() === 'user.edit',
            ],
            [
                'label' => 'Mis pedidos',
                'url' => route('laboratory-purchases.index'),
                'icon' => 'ShoppingBagIcon',
                'current' => Route::currentRouteName() === 'laboratory-purchases.index' || Route::currentRouteName() === 'laboratory-purchases.show' || Route::currentRouteName() === 'online-pharmacy-purchases.index' || Route::currentRouteName() === 'online-pharmacy-purchases.show',
            ],
            [
                'label' => 'Compras pendientes',
                'url' => route('user.purchases.index'),
                'icon' => 'ShoppingBagIcon',
                'current' => Route::currentRouteName() === 'user.purchases.index',
            ],
            /*[
                'label' => 'Mis cotizaciones',
                'url' => route('laboratory-quotes.index'),
                'icon' => 'DocumentCheckIcon',
                'current' => Route::currentRouteName() === 'laboratory-quotes.index' || Route::currentRouteName() === 'laboratory-quotes.show' || Route::currentRouteName() === 'online-pharmacy-purchases.index' || Route::currentRouteName() === 'online-pharmacy-purchases.show',
            ],*/
            /*[
                'label' => 'Mis resultados',
                'url' => route('laboratory-results.index'),
                'icon' => 'BeakerIcon',
                'current' => Route::currentRouteName() === 'laboratory-results.index' || Route::currentRouteName() === 'laboratory-results.show' || Route::currentRouteName() === 'online-pharmacy-purchases.index' || Route::currentRouteName() === 'online-pharmacy-purchases.show',
            ],*/
            ...($family ? [
                [
                    'label' => 'Mi familia',
                    'url' => route('family.index'),
                    'icon' => 'UsersIcon',
                    'current' => Route::currentRouteName() === 'family.index' ||
                        Route::currentRouteName() === 'family.create' ||
                        Route::currentRouteName() === 'family.edit',
                ],
            ] : []),
            [
                'label' => 'Mis perfiles fiscales',
                'url' => route('tax-profiles.index'),
                'icon' => 'BuildingLibraryIcon',
                'current' => Route::currentRouteName() === 'tax-profiles.index',
            ],
            [
                'label' => 'Mis métodos de pago',
                'url' => route('payment-methods.index'),
                'icon' => 'CreditCardIcon',
                'current' => Route::currentRouteName() === 'payment-methods.index',
            ],
            [
                'label' => 'Mis direcciones',
                'url' => route('addresses.index'),
                'icon' => 'MapPinIcon',
                'current' => Route::currentRouteName() === 'addresses.index' ||
                    Route::currentRouteName() === 'addresses.create' ||
                    Route::currentRouteName() === 'addresses.edit',
            ],
            [
                'label' => 'Mis pacientes frecuentes',
                'url' => route('contacts.index'),
                'icon' => 'IdentificationIcon',
                'current' => Route::currentRouteName() === 'contacts.index' ||
                    Route::currentRouteName() === 'contacts.create' ||
                    Route::currentRouteName() === 'contacts.edit',
            ],
            [
                'label' => 'Invita a tus amigos',
                'url' => route('user.invitations'),
                'icon' => 'UsersIcon',
                'current' => Route::currentRouteName() === 'user.invitations',
            ],
            [
                'label' => 'Soporte',
                'url' => route('user.support'),
                'icon' => 'LifebuoyIcon',
                'current' => Route::currentRouteName() === 'user.support',
            ],
        ];

        if ($admin) {
            $userNavigation[] = [
                'label' => 'Administración',
                'url' => route('admin.admin'),
                'icon' => 'CommandLineIcon',
                'current' => Route::currentRouteName() === 'admin',
            ];
        }

        return $userNavigation;
    }

    protected function getLaboratoryCarts()
    {
        return array_combine(
            array_map(fn ($brand) => $brand->value, LaboratoryBrand::cases()),
            array_map(
                fn ($brand) => auth()->user()->customer?->laboratoryCartItems()
                    ->with('laboratoryTest')
                    ->ofBrand($brand)
                    ->get()
                    ->map(fn ($cartItem) => [
                        'id' => $cartItem->id,
                        'laboratory_test' => [
                            'id' => $cartItem->laboratoryTest?->id,
                            'name' => $cartItem->laboratoryTest?->name,
                            'requires_appointment' => (bool) $cartItem->laboratoryTest?->requires_appointment,
                            'famedic_price_cents' => (int) $cartItem->laboratoryTest?->famedic_price_cents,
                            'formatted_famedic_price' => $cartItem->laboratoryTest?->formatted_famedic_price,
                        ],
                    ])
                    ->values(),
                LaboratoryBrand::cases()
            )
        );
    }

    protected function getOnlinePharmacyCart()
    {
        return auth()->user()->customer?->onlinePharmacyCartItems()->get();
    }
}
