<?php

namespace App\Http\Controllers;

use App\Actions\Laboratories\OrderAction;
use App\Enums\GdaOrderStatus;
use App\Enums\LaboratoryBrand;
use App\Exceptions\CouponApplicationException;
use App\Exceptions\EfevooPaymentException;
use App\Exceptions\MissingLaboratoryAppointmentException;
use App\Exceptions\OdessaInsufficientFundsException;
use App\Exceptions\PromoCodeException;
use App\Http\Requests\Laboratories\LaboratoryPurchases\StoreLaboratoryPurchaseRequest;
use App\Http\Resources\PatientLaboratoryPurchaseCardResource;
use App\Models\Address;
use App\Models\Contact;
use App\Models\LaboratoryNotification;
use App\Models\LaboratoryPurchase;
use App\Services\Laboratory\LaboratoryCheckoutStepGuard;
use App\Services\LaboratoryPreparation\LaboratoryPreparationPresenter;
use App\Services\LaboratoryResults\LaboratoryPurchaseResultControlPresenter;
use App\Services\Tracking\Purchase;
use App\Support\ClientContext;
use App\Support\TaxProfiles\CfdiCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class LaboratoryPurchaseController extends Controller
{
    public function store(StoreLaboratoryPurchaseRequest $request, LaboratoryBrand $laboratoryBrand, OrderAction $orderAction, LaboratoryCheckoutStepGuard $laboratoryCheckoutStepGuard)
    {
        $customer = $request->user()->customer;

        if (! $laboratoryCheckoutStepGuard->canInitiatePayment($customer, $laboratoryBrand)) {
            return redirect()
                ->route('laboratory.checkout', [
                    'laboratory_brand' => $laboratoryBrand,
                    'step' => LaboratoryCheckoutStepGuard::STEP_APPOINTMENT,
                    'contact' => $request->input('contact'),
                    'address' => $request->input('address'),
                ])
                ->with(
                    'checkout_step_notice',
                    $laboratoryCheckoutStepGuard->resolvePaymentBlockMessage($customer, $laboratoryBrand),
                );
        }

        try {
            $laboratoryPurchase = $orderAction(
                customer: $request->user()->customer,
                address: Address::find($request->address),
                contact: Contact::find($request->contact),
                paymentMethod: $request->payment_method,
                laboratoryBrand: $laboratoryBrand,
                totalCents: (int) $request->total,
                couponId: $request->filled('coupon_id') ? (int) $request->input('coupon_id') : null,
                promoValidationToken: $request->filled('promo_validation_token')
                    ? (string) $request->input('promo_validation_token')
                    : null,
                clientContext: ClientContext::fromRequest($request),
            );
        } catch (\App\Exceptions\LaboratoryPaymentInProgressException $e) {
            return redirect()->back()->withErrors(['payment_method' => $e->getMessage()]);
        } catch (MissingLaboratoryAppointmentException $e) {
            return redirect()
                ->route('laboratory.checkout', [
                    'laboratory_brand' => $laboratoryBrand,
                    'step' => LaboratoryCheckoutStepGuard::STEP_APPOINTMENT,
                    'contact' => $request->input('contact'),
                    'address' => $request->input('address'),
                ])
                ->with(
                    'checkout_step_notice',
                    $laboratoryCheckoutStepGuard->resolvePaymentBlockMessage($customer, $laboratoryBrand),
                );
        } catch (EfevooPaymentException $e) {
            return redirect()->back()
                ->withErrors(['payment_method' => $e->getMessage()]);
        } catch (CouponApplicationException $e) {
            return redirect()->back()
                ->withErrors(['coupon_id' => $e->getMessage()]);
        } catch (PromoCodeException $e) {
            return redirect()->back()
                ->withErrors(['promo_validation_token' => $e->getMessage()]);
        } catch (OdessaInsufficientFundsException $e) {
            return redirect()->back()
                ->withErrors(['payment_method' => 'No cuentas con suficiente Saldo a la Vista en tu caja de ahorro para realizar el pago.']);
        }

        if ($laboratoryPurchase->gda_status === GdaOrderStatus::Uncertain) {
            return redirect()->route('laboratory-purchases.show', [
                'laboratory_purchase' => $laboratoryPurchase,
            ])->flashMessage(
                'Tu pago fue recibido. Estamos validando la creación de tu orden de laboratorio.',
                'warning',
            );
        }

        session()->flash('confetti', true);

        Purchase::track(
            purchaseId: $laboratoryPurchase->id,
            contents: $laboratoryPurchase->laboratoryPurchaseItems->map(function ($item) {
                return [
                    'id' => $item->gda_id,
                    'quantity' => 1,
                ];
            })->all(),
            value: $laboratoryPurchase->total,
            source: 'laboratory',
            customProperties: [
                'laboratory_brand' => $laboratoryBrand->value,
            ]
        );

        return redirect()->route('laboratory-purchases.show', [
            'laboratory_purchase' => $laboratoryPurchase,
        ])->flashMessage('Pedido realizado con éxito.');
    }

    public function index(Request $request)
    {
        $customer = $request->user()->customer;

        $filters = array_merge(
            [
                // Solo pedidos activos; los cancelados (soft-deleted) no se muestran en Mis pedidos.
                'deleted' => 'false',
            ],
            $request->only([
                'search',
                'patient',
                'payment_method',
                'brand',
                'start_date',
                'end_date',
                'deleted',
            ])
        );

        $studyStatus = $request->input('study_status', 'all');
        $pipeline = $request->input('pipeline', 'all');
        if (! in_array($pipeline, ['all', 'processing', 'completed', 'invoiced'], true)) {
            $pipeline = 'all';
        }

        $baseQuery = $customer->laboratoryPurchases()
            ->filter($filters);

        if ($pipeline !== 'all') {
            $baseQuery->wherePatientPipeline($pipeline);
        } else {
            $baseQuery->wherePatientStudyStatus($studyStatus === 'all' ? null : $studyStatus);
        }

        $resultsReceived = function ($q) {
            $q->where(function ($q2) {
                $q2->where('notification_type', LaboratoryNotification::TYPE_RESULTS)
                    ->orWhere('lineanegocio', LaboratoryNotification::LINEA_NEGOCIO_RESULTS);
            })->whereNotNull('results_received_at');
        };

        $pendingCount = $customer->laboratoryPurchases()
            ->whereNull('deleted_at')
            ->whereNull('results')
            ->whereDoesntHave('laboratoryNotifications', $resultsReceived)
            ->count();

        $readyCount = $customer->laboratoryPurchases()
            ->whereNull('deleted_at')
            ->where(function ($q) use ($resultsReceived) {
                $q->whereNotNull('results')
                    ->orWhereHas('laboratoryNotifications', $resultsReceived);
            })
            ->count();

        $invoicedCount = $customer->laboratoryPurchases()
            ->whereNull('deleted_at')
            ->whereHas('invoice')
            ->whereHas('invoiceRequest')
            ->count();

        $patientOptions = $customer->laboratoryPurchases()
            ->whereNull('deleted_at')
            ->select(['name', 'paternal_lastname', 'maternal_lastname'])
            ->orderByDesc('created_at')
            ->limit(500)
            ->get()
            ->map(fn ($p) => trim($p->name.' '.$p->paternal_lastname.' '.$p->maternal_lastname))
            ->filter()
            ->unique()
            ->values()
            ->take(80)
            ->map(fn ($label) => ['value' => $label, 'label' => $label])
            ->all();

        $paginator = $baseQuery
            ->withNotificationStatus()
            ->with([
                'transactions',
                'laboratoryPurchaseItems',
                'laboratoryAppointment',
                'invoice',
                'invoiceRequest',
            ])
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $purchaseCards = collect($paginator->items())->map(
            fn (LaboratoryPurchase $p) => (new PatientLaboratoryPurchaseCardResource($p))->toArray($request)
        )->all();

        $laboratoryQuotes = $customer->laboratoryQuotes()
            ->filter($request->only('search'))
            ->with(['appointment', 'user'])
            ->latest()
            ->get();

        return Inertia::render('LaboratoryPurchases', [
            'purchaseCards' => $purchaseCards,
            'pagination' => [
                'total' => $paginator->total(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'prev_page_url' => $paginator->previousPageUrl(),
                'next_page_url' => $paginator->nextPageUrl(),
            ],
            'laboratoryQuotes' => $laboratoryQuotes,
            'filters' => array_merge($filters, [
                'study_status' => $studyStatus,
                'pipeline' => $pipeline,
            ]),
            'summary' => [
                'pending_count' => $pendingCount,
                'ready_count' => $readyCount,
                'processing_count' => $pendingCount,
                'completed_count' => $readyCount,
                'invoiced_count' => $invoicedCount,
            ],
            'filterOptions' => [
                'study_statuses' => [
                    ['value' => 'all', 'label' => 'Todos los estados'],
                    ['value' => 'in_progress', 'label' => 'Pendiente de toma de muestra'],
                    ['value' => 'sample_taken', 'label' => 'Muestra tomada'],
                    ['value' => 'results_ready', 'label' => 'Resultados listos'],
                    ['value' => 'cancelled', 'label' => 'Cancelados'],
                ],
                'payment_methods' => [
                    ['value' => '', 'label' => 'Cualquier forma de pago'],
                    ['value' => 'stripe', 'label' => 'Tarjeta (Stripe)'],
                    ['value' => 'odessa', 'label' => 'Caja de ahorro (Odessa)'],
                    ['value' => 'efevoopay', 'label' => 'Efevoo'],
                    ['value' => 'paypal', 'label' => 'PayPal'],
                ],
                'laboratory_brands' => collect(LaboratoryBrand::cases())->map(fn (LaboratoryBrand $b) => [
                    'value' => $b->value,
                    'label' => $b->label(),
                ])->values()->all(),
                'patients' => $patientOptions,
            ],
        ]);
    }

    /*public function show(Request $request, LaboratoryPurchase $laboratoryPurchase)
    {
        $lastDayOfPurchaseMonth = localizedDate($laboratoryPurchase->created_at)->endOfMonth();
        $nowInMonterrey = localizedDate(now());

        // Cargar relaciones necesarias
        $laboratoryPurchase->load([
            'transactions',
            'laboratoryPurchaseItems',
            'laboratoryAppointment.laboratoryStore',
            'invoiceRequest',
            'invoice',
        ]);

        // Usar los mismos métodos que en el admin para obtener las notificaciones
        $hasSampleCollected = $laboratoryPurchase->hasSampleCollected();
        $hasResultsAvailable = $laboratoryPurchase->hasResultsAvailable();

        $latestSampleCollection = $laboratoryPurchase->latestSampleCollection();
        $latestResultsNotification = $laboratoryPurchase->latestResultsNotification();

        Log::info('🔍 LaboratoryPurchase show', [
            'purchase_id' => $laboratoryPurchase->id,
            'gda_consecutivo' => $laboratoryPurchase->gda_consecutivo,
            'hasSampleCollected' => $hasSampleCollected,
            'hasResultsAvailable' => $hasResultsAvailable,
            'latestSampleCollection' => $latestSampleCollection?->created_at,
            'latestResultsNotification' => $latestResultsNotification?->created_at,
        ]);

        return Inertia::render('LaboratoryPurchase', [
            'laboratoryPurchase' => $laboratoryPurchase,

            'hasSampleCollected' => $hasSampleCollected,
            'hasResultsAvailable' => $hasResultsAvailable,

            'latestSampleCollectionAt' => $latestSampleCollection?->created_at
                ? localizedDate($latestSampleCollection->created_at)->isoFormat('D MMM Y h:mm a')
                : null,

            'latestResultsAt' => $latestResultsNotification?->created_at
                ? localizedDate($latestResultsNotification->created_at)->isoFormat('D MMM Y h:mm a')
                : null,

            'taxProfiles' => auth()->guard()->user()->customer->taxProfiles,

            'daysLeftToRequestInvoice' => $nowInMonterrey->lt($lastDayOfPurchaseMonth)
                ? (int) ceil($nowInMonterrey->diffInDays($lastDayOfPurchaseMonth, false))
                : 0,

            ...session()->get('confetti') ? ['confetti' => true] : [],
        ]);
    }*/

    public function show(
        Request $request,
        LaboratoryPurchase $laboratoryPurchase,
        LaboratoryPreparationPresenter $preparationPresenter,
        LaboratoryPurchaseResultControlPresenter $resultControlPresenter,
    ) {
        $this->authorize('view', $laboratoryPurchase);

        $lastDayOfPurchaseMonth = localizedDate($laboratoryPurchase->created_at)->endOfMonth();
        $nowInMonterrey = localizedDate(now());
        $laboratoryPurchase->load([
            'transactions',
            'laboratoryPurchaseItems.laboratoryResultStatus.versions',
            'laboratoryResultStatuses.versions',
            'laboratoryAppointment.laboratoryStore',
            'invoiceRequest',
            'invoice',
        ]);

        $laboratoryPurchase->hydrateLaboratoryPurchaseItemsFeatureLists();

        $hasStoredResults = ! empty($laboratoryPurchase->results);
        $hasSampleCollected = $laboratoryPurchase->hasSampleCollected();
        $hasResultsAvailable = false;
        $latestSampleCollectionAt = null;
        $latestResultsAt = null;
        $hasResultsPdfCached = false;

        $latestSampleCollection = $laboratoryPurchase->latestSampleCollection();
        $latestSampleCollectionAt = $latestSampleCollection?->created_at
            ? localizedDate($latestSampleCollection->created_at)->isoFormat('D MMM Y h:mm a')
            : null;

        if (! $hasStoredResults) {
            $hasResultsAvailable = $laboratoryPurchase->hasResultsAvailable();
            $latestResultsNotification = $laboratoryPurchase->latestResultsNotification();
            $hasResultsPdfCached = (bool) $latestResultsNotification?->hasResults();
        }

        if ($hasStoredResults) {
            $hasResultsAvailable = true;
        }

        if ($hasStoredResults || $hasResultsAvailable) {
            $latestResultsAt = $laboratoryPurchase->formatLatestResultsAt();
        }

        $isNewResult = $laboratoryPurchase->hasUnseenResultsForPatient();
        $activeShare = $laboratoryPurchase->shares()->active()->latest()->first();
        $resultControl = $resultControlPresenter->present($laboratoryPurchase, $request->user());

        return Inertia::render('LaboratoryPurchase', [
            'laboratoryPurchase' => tap($laboratoryPurchase, function (LaboratoryPurchase $purchase) {
                $purchase->invoice?->presentForPatient();
                $purchase->invoiceRequest?->makeHidden(['fiscal_certificate']);
            }),
            'isCancelled' => $laboratoryPurchase->trashed(),
            'hasSampleCollected' => $hasSampleCollected,
            'hasResultsAvailable' => $hasResultsAvailable,
            'latestSampleCollectionAt' => $latestSampleCollectionAt,
            'latestResultsAt' => $latestResultsAt,
            'hasResultsPdfCached' => $hasResultsPdfCached,
            ...$resultControl,
            'preparation' => $preparationPresenter->present($laboratoryPurchase),
            'is_new_result' => $isNewResult,
            'activeLaboratoryPurchaseShare' => $activeShare ? [
                'id' => $activeShare->id,
                'expires_at' => $activeShare->expires_at?->toIso8601String(),
                'formatted_expires_at' => $activeShare->expires_at
                    ? localizedDate($activeShare->expires_at)->isoFormat('D MMM Y h:mm a')
                    : null,
            ] : null,
            'taxProfiles' => \App\Models\TaxProfile::presentCollectionForPatient(
                auth()->guard()->user()->customer
            ),
            'taxRegimes' => CfdiCatalog::individualRegimes(),
            'cfdiCatalog' => CfdiCatalog::forFrontend(),
            'invoiceDeadlineLabel' => $lastDayOfPurchaseMonth->copy()->locale('es')->isoFormat('D [de] MMMM'),
            'daysLeftToRequestInvoice' => $nowInMonterrey->lt($lastDayOfPurchaseMonth)
                ? (int) ceil($nowInMonterrey->diffInDays($lastDayOfPurchaseMonth, false))
                : 0,
            ...session()->get('confetti') ? ['confetti' => true] : [],
        ]);
    }
}
