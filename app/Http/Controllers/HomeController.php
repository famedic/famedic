<?php

namespace App\Http\Controllers;

use App\Actions\Users\GenerateInvitationUrlAction;
use App\Enums\GdaOrderStatus;
use App\Enums\LaboratoryBrand;
use App\Models\BlogArticle;
use App\Models\CommunityEvent;
use App\Models\EfevooToken;
use App\Services\CityCoverageService;
use App\Services\HomePageContentService;
use App\Services\PackagesCatalogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class HomeController extends Controller
{
    public function __invoke(
        Request $request,
        GenerateInvitationUrlAction $generateInvitationUrlAction,
        HomePageContentService $homeContentService,
        CityCoverageService $cityService,
        PackagesCatalogService $packagesService,
    ) {
        $invitationUrl = null;
        $user = $request->user();
        $stats = null;
        $recentResults = collect();
        $recentOrders = collect();
        $latestReadyResult = null;
        $familyMembers = collect();
        $savingsSummary = null;
        $medicalSubscription = [
            'active' => false,
            'expiresAt' => null,
        ];

        $activeCitySlug = $cityService->resolveSelectedCitySlug($request);
        $activeCity = $activeCitySlug ? $cityService->findCity($activeCitySlug) : null;
        $coords = $cityService->resolveCoords($request);
        $allCityPackages = $packagesService->getPackages($activeCitySlug, $coords['lat'], $coords['lng']);
        $recommendedPackages = array_slice($allCityPackages, 0, 3);
        $totalCityPackagesCount = count($allCityPackages);

        $shell = $homeContentService->getPublicPayload();
        $homeShell = [
            'header' => $shell['sections']['header']['content'] ?? ($shell['sections']['header'] ?? []),
            'footer' => $shell['sections']['footer']['content'] ?? ($shell['sections']['footer'] ?? []),
        ];

        // Editorial highlights (real published blog article + upcoming/latest community event)
        $latestArticle = null;
        try {
            $article = BlogArticle::query()
                ->where('status', 'published')
                ->latest('published_at')
                ->first(['id', 'title', 'slug', 'excerpt', 'published_at']);
            if ($article) {
                $latestArticle = [
                    'title' => $article->title,
                    'slug' => $article->slug,
                    'excerpt' => $article->excerpt,
                    'url' => route('blog.show', ['slug' => $article->slug]),
                    'publishedAt' => $article->published_at?->locale('es')->translatedFormat('d M Y'),
                ];
            }
        } catch (\Throwable $e) {
            \Log::warning('HomeController blog highlight skipped: '.$e->getMessage());
        }

        $nextEvent = null;
        try {
            $event = CommunityEvent::query()
                ->where('status', 'published')
                ->where('starts_at', '>=', now())
                ->orderBy('starts_at', 'asc')
                ->first(['id', 'title', 'slug', 'city', 'starts_at', 'is_free']);

            if (! $event) {
                $event = CommunityEvent::query()
                    ->where('status', 'published')
                    ->orderByDesc('starts_at')
                    ->first(['id', 'title', 'slug', 'city', 'starts_at', 'is_free']);
            }

            if ($event) {
                $nextEvent = [
                    'title' => $event->title,
                    'slug' => $event->slug,
                    'city' => $event->city,
                    'isFree' => (bool) $event->is_free,
                    'url' => route('community.events.show', ['slug' => $event->slug]),
                    'dateLabel' => $event->starts_at?->locale('es')->translatedFormat('d M Y'),
                    'isUpcoming' => $event->starts_at ? $event->starts_at->isFuture() : false,
                ];
            }
        } catch (\Throwable $e) {
            \Log::warning('HomeController community highlight skipped: '.$e->getMessage());
        }

        if ($user) {
            $invitationUrl = $generateInvitationUrlAction($user);
            $customer = $user->customer;

            if ($customer) {
                $thirtyDaysAgo = now()->subDays(30);
                $twelveMonthsAgo = now()->subMonths(12);

                $tokens = EfevooToken::where('customer_id', $customer->id)
                    ->active()
                    ->excludeMockInProduction()
                    ->orderByDesc('created_at')
                    ->get();

                $uniquePaymentMethods = $tokens->unique(function (EfevooToken $t) {
                    return $t->card_last_four.'-'.($t->card_expiration ?? '');
                })->values();

                $paymentMethodsCount = $uniquePaymentMethods->count();
                $hasPaymentMethods = $paymentMethodsCount > 0;

                $monthlySpending = collect();
                $maxSpending = 0;

                try {
                    $monthlyData = DB::table('laboratory_purchases')
                        ->select(
                            DB::raw('DATE_FORMAT(created_at, "%b") as month'),
                            DB::raw('DATE_FORMAT(created_at, "%Y-%m") as month_key'),
                            DB::raw('ROUND(SUM(total_cents) / 100, 2) as amount')
                        )
                        ->where('customer_id', $customer->id)
                        ->where('created_at', '>=', $twelveMonthsAgo)
                        ->whereNull('deleted_at')
                        ->groupBy('month', 'month_key')
                        ->orderBy('month_key', 'asc')
                        ->get();

                    $monthlySpending = $monthlyData->map(fn ($item) => [
                        'month' => $item->month,
                        'amount' => (float) $item->amount,
                    ]);

                    $maxSpending = $monthlySpending->max('amount') ?: 0;
                } catch (\Throwable $e) {
                    \Log::error('Error al calcular gastos mensuales: '.$e->getMessage());
                }

                $totalHistoricalCents = (int) $customer->laboratoryPurchases()->sum('total_cents');
                $totalHistorical = $totalHistoricalCents / 100;

                $totalLast12MonthsCents = (int) $customer->laboratoryPurchases()
                    ->where('created_at', '>=', $twelveMonthsAgo)
                    ->sum('total_cents');
                $totalLast12Months = $totalLast12MonthsCents / 100;

                $totalLast30DaysCents = (int) $customer->laboratoryPurchases()
                    ->where('created_at', '>=', $thirtyDaysAgo)
                    ->sum('total_cents');
                $totalLast30Days = $totalLast30DaysCents / 100;

                $totalOldCents = $totalHistoricalCents - $totalLast12MonthsCents;
                $totalOld = $totalOldCents / 100;

                $purchasesCount = $customer->laboratoryPurchases()->count();
                $addressesCount = $customer->addresses()->count();
                $taxProfilesCount = $customer->taxProfiles()->count();
                $contactsCount = $customer->contacts()->count();
                $familyCount = method_exists($customer, 'familyAccounts') ? $customer->familyAccounts()->count() : 0;
                $invoicesCount = $customer->laboratoryPurchases()->whereHas('invoice')->count();

                $activeMedSub = $customer->medicalAttentionSubscriptions()
                    ->where('end_date', '>=', now())
                    ->orderByDesc('end_date')
                    ->first();

                $hasMedicalSubscription = (bool) $activeMedSub || (bool) $customer->medical_attention_subscription_is_active;
                $medicalSubscription = [
                    'active' => $hasMedicalSubscription,
                    'expiresAt' => $activeMedSub?->end_date?->locale('es')->translatedFormat('d M Y')
                        ?? $customer->formatted_medical_attention_subscription_expires_at,
                ];

                // Real savings computed strictly from laboratory_tests.public_price_cents vs paid item price_cents + coupons
                try {
                    $saved12mRow = DB::table('laboratory_purchase_items as lpi')
                        ->join('laboratory_purchases as lp', 'lp.id', '=', 'lpi.laboratory_purchase_id')
                        ->join('laboratory_tests as lt', function ($join) {
                            $join->on('lt.gda_id', '=', 'lpi.gda_id')
                                ->on('lt.brand', '=', 'lp.brand');
                        })
                        ->where('lp.customer_id', $customer->id)
                        ->where('lp.created_at', '>=', $twelveMonthsAgo)
                        ->whereNull('lp.deleted_at')
                        ->whereNull('lpi.deleted_at')
                        ->whereColumn('lt.public_price_cents', '>', 'lpi.price_cents')
                        ->selectRaw('COALESCE(SUM(lt.public_price_cents - lpi.price_cents), 0) as saved_cents')
                        ->first();

                    $coupons12mCents = (int) $customer->laboratoryPurchases()
                        ->where('created_at', '>=', $twelveMonthsAgo)
                        ->sum('coupon_discount_cents');

                    $saved12mCents = (int) ($saved12mRow->saved_cents ?? 0) + $coupons12mCents;

                    if ($saved12mCents <= 0 && $purchasesCount > 0) {
                        $savedAllRow = DB::table('laboratory_purchase_items as lpi')
                            ->join('laboratory_purchases as lp', 'lp.id', '=', 'lpi.laboratory_purchase_id')
                            ->join('laboratory_tests as lt', function ($join) {
                                $join->on('lt.gda_id', '=', 'lpi.gda_id')
                                    ->on('lt.brand', '=', 'lp.brand');
                            })
                            ->where('lp.customer_id', $customer->id)
                            ->whereNull('lp.deleted_at')
                            ->whereNull('lpi.deleted_at')
                            ->whereColumn('lt.public_price_cents', '>', 'lpi.price_cents')
                            ->selectRaw('COALESCE(SUM(lt.public_price_cents - lpi.price_cents), 0) as saved_cents')
                            ->first();
                        $couponsAllCents = (int) $customer->laboratoryPurchases()->sum('coupon_discount_cents');
                        $savedAllCents = (int) ($savedAllRow->saved_cents ?? 0) + $couponsAllCents;

                        if ($savedAllCents > 0) {
                            $savingsSummary = [
                                'amount' => round($savedAllCents / 100, 2),
                                'periodLabel' => 'histórico frente a precio público de laboratorio',
                            ];
                        }
                    } elseif ($saved12mCents > 0) {
                        $savingsSummary = [
                            'amount' => round($saved12mCents / 100, 2),
                            'periodLabel' => 'en los últimos 12 meses frente a precio público',
                        ];
                    }
                } catch (\Throwable $e) {
                    \Log::warning('HomeController savings skipped: '.$e->getMessage());
                }

                // Recent laboratory orders with real statuses & progress steps
                $rawPurchases = $customer->laboratoryPurchases()
                    ->with([
                        'laboratoryPurchaseItems',
                        'laboratoryNotifications' => function ($q) {
                            $q->whereNotNull('results_pdf_base64')->latest();
                        },
                    ])
                    ->latest()
                    ->take(3)
                    ->get();

                $recentOrders = $rawPurchases->map(function ($purchase) {
                    $brandEnum = $purchase->brand instanceof LaboratoryBrand
                        ? $purchase->brand
                        : LaboratoryBrand::tryFrom((string) $purchase->brand);
                    $brandInfo = $brandEnum ? LaboratoryBrand::brandData($brandEnum) : null;

                    $pdfNotification = $purchase->laboratoryNotifications->first();
                    $hasResults = ! empty($purchase->results) || (bool) $pdfNotification;
                    $isCancelled = ! empty($purchase->cancelled_at) || $purchase->status === 'cancelled';
                    $isConfirmed = $purchase->gda_status === GdaOrderStatus::Confirmed
                        || ! empty($purchase->gda_order_id)
                        || $purchase->status === 'completed';
                    $isPaid = ! empty($purchase->paid_at) || $isConfirmed || $purchase->status === 'completed';

                    $step = 1;
                    $statusLabel = 'Orden registrada';
                    $statusTone = 'blue';

                    if ($isCancelled) {
                        $step = 0;
                        $statusLabel = 'Cancelado';
                        $statusTone = 'amber';
                    } elseif ($hasResults) {
                        $step = 4;
                        $statusLabel = 'Resultados listos';
                        $statusTone = 'ok';
                    } elseif (! empty($purchase->ready_at)) {
                        $step = 3;
                        $statusLabel = 'En análisis';
                        $statusTone = 'blue';
                    } elseif ($isConfirmed) {
                        $step = 2;
                        $statusLabel = 'Confirmado en lab';
                        $statusTone = 'amber';
                    } elseif ($isPaid) {
                        $step = 1;
                        $statusLabel = 'Pagado';
                        $statusTone = 'blue';
                    }

                    $firstItem = $purchase->laboratoryPurchaseItems->first();
                    $itemsCount = $purchase->laboratoryPurchaseItems->count();
                    $title = $firstItem?->name ?? 'Estudio de laboratorio';
                    if ($itemsCount > 1) {
                        $title .= ' (+'.($itemsCount - 1).' más)';
                    }

                    $patientName = trim(implode(' ', array_filter([
                        $purchase->name,
                        $purchase->paternal_lastname,
                    ])));

                    return [
                        'id' => $purchase->id,
                        'folio' => $purchase->gda_order_id ?: 'FAM-'.$purchase->id,
                        'title' => $title,
                        'itemsCount' => $itemsCount,
                        'patientName' => $patientName ?: null,
                        'brand' => $brandInfo,
                        'city' => $purchase->city,
                        'dateLabel' => $purchase->created_at?->locale('es')->translatedFormat('d M Y'),
                        'total' => round(((int) $purchase->total_cents) / 100, 2),
                        'step' => $step,
                        'statusLabel' => $statusLabel,
                        'statusTone' => $statusTone,
                        'hasResults' => $hasResults,
                        'resultsUrl' => $hasResults ? route('laboratory-purchases.results', ['laboratory_purchase' => $purchase->id]) : null,
                        'detailUrl' => route('laboratory-purchases.show', ['laboratory_purchase' => $purchase->id]),
                    ];
                })->values();

                // Ready results count (from recent orders + any notifications with PDF)
                $readyOrders = $recentOrders->where('hasResults', true)->values();
                $latestReadyResult = $readyOrders->first();

                // Legacy recentResults prop preserved
                $recentResults = $customer->laboratoryPurchases()
                    ->where('created_at', '>=', $thirtyDaysAgo)
                    ->whereHas('laboratoryNotifications', function ($query) {
                        $query->whereNotNull('results_pdf_base64');
                    })
                    ->with(['laboratoryPurchaseItems', 'laboratoryNotifications' => function ($query) {
                        $query->whereNotNull('results_pdf_base64')->latest();
                    }])
                    ->get()
                    ->map(function ($purchase) {
                        $notification = $purchase->laboratoryNotifications->first();

                        return [
                            'name' => $purchase->laboratoryPurchaseItems->first()?->name ?? 'Estudio',
                            'date' => $notification?->created_at?->format('d/m/Y') ?? $purchase->created_at->format('d/m/Y'),
                            'id' => $purchase->id,
                            'has_results' => (bool) $notification,
                            'results_url' => route('laboratory-purchases.results', ['laboratory_purchase' => $purchase->id]),
                        ];
                    });

                // Family members + frequent contacts (up to 3 combined)
                $combinedPeople = collect();
                if (method_exists($customer, 'familyAccounts')) {
                    $customer->familyAccounts()->take(3)->get()->each(function ($f) use ($combinedPeople) {
                        $fullName = trim(implode(' ', array_filter([$f->name, $f->paternal_lastname])));
                        $combinedPeople->push([
                            'id' => 'fam-'.$f->id,
                            'name' => $fullName ?: 'Familiar',
                            'role' => $f->kinship ? ucfirst($f->kinship instanceof \App\Contracts\LabelledEnum ? $f->kinship->label() : ($f->kinship instanceof \BackedEnum ? (string) $f->kinship->value : (string) $f->kinship)).' · Mi familia' : 'Miembro de familia',
                            'initials' => mb_strtoupper(mb_substr($f->name ?: 'F', 0, 1).mb_substr($f->paternal_lastname ?: '', 0, 1)),
                            'href' => route('family.index'),
                        ]);
                    });
                }
                if ($combinedPeople->count() < 3) {
                    $customer->contacts()->take(3 - $combinedPeople->count())->get()->each(function ($c) use ($combinedPeople) {
                        $fullName = trim(implode(' ', array_filter([$c->name, $c->paternal_lastname])));
                        $combinedPeople->push([
                            'id' => 'con-'.$c->id,
                            'name' => $fullName ?: 'Paciente',
                            'role' => 'Paciente frecuente',
                            'initials' => mb_strtoupper(mb_substr($c->name ?: 'P', 0, 1).mb_substr($c->paternal_lastname ?: '', 0, 1)),
                            'href' => route('contacts.index'),
                        ]);
                    });
                }
                $familyMembers = $combinedPeople->values();

                $stats = [
                    'profileIsComplete' => (bool) $user->profile_is_complete,
                    'pendingResultsCount' => (int) $user->pending_results_count,
                    'unreadNotificationsCount' => (int) $user->unread_lab_notifications_count,
                    'readyResultsCount' => $readyOrders->count(),
                    'hasPaymentMethods' => $hasPaymentMethods,
                    'paymentMethodsCount' => $paymentMethodsCount,
                    'hasAddresses' => $addressesCount > 0,
                    'addressesCount' => $addressesCount,
                    'hasTaxProfiles' => $taxProfilesCount > 0,
                    'taxProfilesCount' => $taxProfilesCount,
                    'hasContacts' => $contactsCount > 0,
                    'contactsCount' => $contactsCount,
                    'familyCount' => $familyCount,
                    'hasRecentPurchases' => $purchasesCount > 0,
                    'purchasesCount' => $purchasesCount,
                    'recentPurchasesCount' => $customer->laboratoryPurchases()
                        ->where('created_at', '>=', $thirtyDaysAgo)
                        ->count(),
                    'hasInvoices' => $invoicesCount > 0,
                    'invoicesCount' => $invoicesCount,
                    'recentInvoicesCount' => $customer->laboratoryPurchases()
                        ->where('created_at', '>=', $thirtyDaysAgo)
                        ->whereHas('invoice')
                        ->count(),
                    'hasMedicalSubscription' => $hasMedicalSubscription,
                    'financialSummary' => [
                        'totalHistorical' => $totalHistorical,
                        'totalLast12Months' => $totalLast12Months,
                        'totalLast30Days' => $totalLast30Days,
                        'totalOld' => $totalOld,
                        'hasOldPurchases' => $totalOld > 0,
                    ],
                    'monthlySpending' => $monthlySpending,
                    'maxSpending' => $maxSpending,
                ];
            }
        }

        return Inertia::render('Home', [
            'homeShell' => $homeShell,
            'activeCity' => $activeCity,
            'recommendedPackages' => $recommendedPackages,
            'totalCityPackagesCount' => $totalCityPackagesCount,
            'invitationUrl' => $invitationUrl,
            'userStats' => $stats,
            'recentResults' => $recentResults,
            'recentOrders' => $recentOrders,
            'latestReadyResult' => $latestReadyResult,
            'familyMembers' => $familyMembers,
            'savingsSummary' => $savingsSummary,
            'medicalSubscription' => $medicalSubscription,
            'editorialHighlights' => [
                'article' => $latestArticle,
                'event' => $nextEvent,
            ],
        ]);
    }
}
