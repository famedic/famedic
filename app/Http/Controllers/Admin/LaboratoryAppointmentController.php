<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\LaboratoryAppointments\BuildLaboratoryAppointmentCheckoutProgressAction;
use App\Actions\Admin\LaboratoryAppointments\BuildLaboratoryAppointmentDashboardDataAction;
use App\Actions\Admin\LaboratoryAppointments\DetermineOldPendingLaboratoryAppointmentEligibilityAction;
use App\Actions\Admin\LaboratoryAppointments\EnrichLaboratoryAppointmentIndexRowAction;
use App\Actions\Admin\LaboratoryAppointments\EnrichLaboratoryAppointmentPendingRowAction;
use App\Actions\Admin\LaboratoryAppointments\UpdateLaboratoryAppointmentAction;
use App\Actions\Laboratories\PrepareLaboratoryCheckoutPaymentLinkAction;
use App\Enums\Gender;
use App\Enums\LaboratoryAppointmentInteractionType;
use App\Enums\LaboratoryBrand;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LaboratoryAppointments\BulkDeleteOldLaboratoryAppointmentsRequest;
use App\Http\Requests\Admin\LaboratoryAppointments\DestroyLaboratoryAppointmentRequest;
use App\Http\Requests\Admin\LaboratoryAppointments\IndexLaboratoryAppointmentRequest;
use App\Http\Requests\Admin\LaboratoryAppointments\SendLaboratoryAppointmentEmailRequest;
use App\Http\Requests\Admin\LaboratoryAppointments\ShowLaboratoryAppointmentRequest;
use App\Http\Requests\Admin\LaboratoryAppointments\StoreLaboratoryAppointmentConciergeInteractionRequest;
use App\Http\Requests\Admin\LaboratoryAppointments\UpdateLaboratoryAppointmentRequest;
use App\Models\Cart;
use App\Models\LaboratoryAppointment;
use App\Models\LaboratoryStore;
use App\Notifications\LaboratoryAppointmentConfirmedPendingPayment;
use App\Notifications\LaboratoryAppointmentUpdatedByConcierge;
use App\Services\Laboratory\LaboratoryAppointmentPaymentValidity;
use App\Services\Laboratory\LaboratoryCheckoutFlowEligibility;
use App\Services\LaboratoryAppointments\PendingConciergeAppointmentQuery;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;

class LaboratoryAppointmentController extends Controller
{
    public function index(
        IndexLaboratoryAppointmentRequest $request,
        BuildLaboratoryAppointmentDashboardDataAction $buildLaboratoryAppointmentDashboardDataAction,
        EnrichLaboratoryAppointmentIndexRowAction $enrichIndexRow,
        EnrichLaboratoryAppointmentPendingRowAction $enrichPendingRow,
        LaboratoryAppointmentPaymentValidity $appointmentPaymentValidity,
    ) {
        $view = $request->get('view', 'list');

        $filterKeys = [
            'search',
            'completed',
            'start_date',
            'end_date',
            'date_range',
            'brand',
            'phone_call_intent',
            'callback_info',
            'pending_sort',
            'priority_filter',
        ];

        $filters = collect($request->only($filterKeys))->filter()->all();
        $filters['view'] = $view;

        $pendingCount = LaboratoryAppointment::query()->awaitingConcierge()->count();
        $obsoleteCount = $appointmentPaymentValidity
            ->applyObsoleteUnpaid(LaboratoryAppointment::query())
            ->count();
        $appointmentSummary = null;

        $dashboard = null;

        if ($view === 'dashboard') {
            $start = $request->filled('start_date')
                ? Carbon::parse($request->start_date, 'America/Monterrey')->startOfDay()
                : null;
            $end = $request->filled('end_date')
                ? Carbon::parse($request->end_date, 'America/Monterrey')->endOfDay()
                : null;
            $dashboard = $buildLaboratoryAppointmentDashboardDataAction($start, $end);

            if (! $request->filled('start_date')) {
                $filters['start_date'] = $dashboard['startDate'];
            }
            if (! $request->filled('end_date')) {
                $filters['end_date'] = $dashboard['endDate'];
            }

            $laboratoryAppointments = new LengthAwarePaginator(
                [],
                0,
                25,
                1,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        } elseif ($view === 'pending') {
            $pendingSort = $request->get('pending_sort', 'priority');
            $priorityFilter = $request->get('priority_filter');

            $pendingQueryFilters = collect($request->only(['search', 'brand']))->filter()->all();

            $with = [
                'customer.user.customer.laboratoryPurchases',
                'laboratoryStore',
            ];

            if (Schema::hasColumn('laboratory_appointments', 'cart_id')) {
                $with[] = 'cart';
            }

            $pendingQuery = LaboratoryAppointment::query()
                ->awaitingConcierge()
                ->filter($pendingQueryFilters);

            app(PendingConciergeAppointmentQuery::class)->apply(
                $pendingQuery,
                $pendingSort,
                $priorityFilter,
            );

            $laboratoryAppointments = $pendingQuery
                ->with($with)
                ->paginate()
                ->withQueryString();

            $resolvedCartIds = collect($laboratoryAppointments->items())
                ->pluck('pending_resolved_cart_id')
                ->filter()
                ->unique()
                ->values();

            $resolvedCarts = $resolvedCartIds->isNotEmpty()
                ? Cart::query()->whereIn('id', $resolvedCartIds)->get()->keyBy('id')
                : collect();

            $laboratoryAppointments->through(function (LaboratoryAppointment $appointment) use (
                $enrichPendingRow,
                $resolvedCarts,
            ) {
                return array_merge(
                    $appointment->toArray(),
                    $enrichPendingRow($appointment, $resolvedCarts),
                );
            });

            if (! $request->filled('pending_sort')) {
                $filters['pending_sort'] = 'priority';
            }

            if ($priorityFilter) {
                $filters['priority_filter'] = $priorityFilter;
            }
        } elseif ($view === 'obsolete') {
            $queryFilters = collect($request->only(['search', 'brand']))->filter()->all();

            $appointmentsQuery = LaboratoryAppointment::query()
                ->with([
                    'customer.user',
                    'laboratoryStore',
                ])
                ->filter($queryFilters);

            $appointmentPaymentValidity->applyObsoleteUnpaid($appointmentsQuery);

            $laboratoryAppointments = $appointmentsQuery
                ->orderBy('appointment_date')
                ->orderBy('id')
                ->paginate()
                ->withQueryString();
        } else {
            $queryFilters = collect($request->only([
                'search',
                'completed',
                'date_range',
                'brand',
                'phone_call_intent',
                'callback_info',
            ]))->filter()->all();

            if (! $request->filled('date_range')) {
                $queryFilters['date_range'] = 'last_7_days';
                $filters['date_range'] = 'last_7_days';
            }

            if (! $request->filled('completed')) {
                $queryFilters['completed'] = 'false';
                $filters['completed'] = 'false';
            }

            $summaryFilters = collect($queryFilters)->except('completed')->all();
            $summaryQuery = LaboratoryAppointment::query()->filter($summaryFilters);
            $appointmentSummary = [
                'period_label' => $this->dateRangeLabel($queryFilters['date_range'] ?? null),
                'pending' => $this->applyAppointmentListStatusFilter(clone $summaryQuery, 'false')->count(),
                'confirmed' => $this->applyAppointmentListStatusFilter(clone $summaryQuery, 'true')->count(),
                'paid' => $this->paidAppointmentsCount(clone $summaryQuery),
            ];

            $listFilters = collect($queryFilters)->except('completed')->all();
            $appointmentsQuery = LaboratoryAppointment::with([
                'customer.user',
                'laboratoryStore',
                'laboratoryPurchase.transactions',
                'cart.events',
                'cart.items',
            ])
                ->withExists([
                    'interactions as admin_has_whatsapp_intent' => function ($query) {
                        $query->where('type', LaboratoryAppointmentInteractionType::PatientWhatsAppIntent->value);
                    },
                ])
                ->filter($listFilters);

            $this->applyAppointmentListStatusFilter($appointmentsQuery, $queryFilters['completed'] ?? null);

            $laboratoryAppointments = $appointmentsQuery
                ->latest()
                ->paginate()
                ->withQueryString()
                ->through(function (LaboratoryAppointment $appointment) use ($enrichIndexRow) {
                    return array_merge(
                        $appointment->toArray(),
                        $enrichIndexRow($appointment),
                    );
                });
        }

        return Inertia::render('Admin/LaboratoryAppointments', [
            'laboratoryAppointments' => $laboratoryAppointments,
            'filters' => $filters,
            'dashboard' => $dashboard,
            'appointmentSummary' => $appointmentSummary,
            'pendingCount' => $pendingCount,
            'obsoleteCount' => $obsoleteCount,
            'canDeleteOld' => (bool) $request->user()->administrator?->hasRole('Administrador'),
            'brands' => collect(LaboratoryBrand::cases())
                ->map(fn (LaboratoryBrand $brand) => [
                    'value' => $brand->value,
                    'label' => $brand->label(),
                ])->values(),
        ]);
    }

    private function dateRangeLabel(?string $dateRange): string
    {
        switch ($dateRange) {
            case 'today':
                return 'Hoy';
            case 'last_7_days':
                return 'Últimos 7 días';
            case 'last_15_days':
                return 'Últimos 15 días';
            case 'last_30_days':
                return 'Últimos 30 días';
            case 'last_60_days':
                return 'Últimos 60 días';
            case 'last_6_months':
                return 'Últimos 6 meses';
            default:
                return 'Periodo filtrado';
        }
    }

    private function paidAppointmentsCount($query): int
    {
        return $this->whereHasPaidLaboratoryPurchase($query)->count();
    }

    private function applyAppointmentListStatusFilter($query, ?string $completed)
    {
        if ($completed === 'true') {
            return $query->where(function ($query) {
                $query
                    ->whereNotNull('confirmed_at')
                    ->orWhere(function ($query) {
                        $this->whereHasPaidLaboratoryPurchase($query);
                    });
            });
        }

        if ($completed === 'false') {
            return $query
                ->whereNull('confirmed_at')
                ->where(function ($query) {
                    $this->whereDoesntHavePaidLaboratoryPurchase($query);
                });
        }

        return $query;
    }

    private function whereHasPaidLaboratoryPurchase($query)
    {
        return $query
            ->whereNotNull('laboratory_purchase_id')
            ->whereHas('laboratoryPurchase', function ($purchaseQuery) {
                $purchaseQuery
                    ->whereDoesntHave('transactions')
                    ->orWhereHas('transactions', function ($transactionQuery) {
                        $transactionQuery
                            ->whereNotIn(DB::raw("LOWER(COALESCE(payment_status, ''))"), [
                                'failed',
                                'refunded',
                                'declined',
                                'pending',
                            ])
                            ->where(function ($query) {
                                $query
                                    ->whereIn(DB::raw("LOWER(COALESCE(payment_status, ''))"), [
                                        'captured',
                                        'completed',
                                        'paid',
                                        'success',
                                        'succeeded',
                                        'credit',
                                    ])
                                    ->orWhereIn(DB::raw("LOWER(COALESCE(gateway_status, ''))"), [
                                        'completed',
                                        'captured',
                                        'paid',
                                        'success',
                                        'succeeded',
                                    ])
                                    ->orWhereNotNull('reference_id');
                            });
                    });
            });
    }

    private function whereDoesntHavePaidLaboratoryPurchase($query)
    {
        return $query->where(function ($query) {
            $query
                ->whereNull('laboratory_purchase_id')
                ->orWhereDoesntHave('laboratoryPurchase', function ($purchaseQuery) {
                    $purchaseQuery
                        ->whereDoesntHave('transactions')
                        ->orWhereHas('transactions', function ($transactionQuery) {
                            $transactionQuery
                                ->whereNotIn(DB::raw("LOWER(COALESCE(payment_status, ''))"), [
                                    'failed',
                                    'refunded',
                                    'declined',
                                    'pending',
                                ])
                                ->where(function ($query) {
                                    $query
                                        ->whereIn(DB::raw("LOWER(COALESCE(payment_status, ''))"), [
                                            'captured',
                                            'completed',
                                            'paid',
                                            'success',
                                            'succeeded',
                                            'credit',
                                        ])
                                        ->orWhereIn(DB::raw("LOWER(COALESCE(gateway_status, ''))"), [
                                            'completed',
                                            'captured',
                                            'paid',
                                            'success',
                                            'succeeded',
                                        ])
                                        ->orWhereNotNull('reference_id');
                                });
                        });
                });
        });
    }

    public function show(
        ShowLaboratoryAppointmentRequest $request,
        LaboratoryAppointment $laboratoryAppointment,
        BuildLaboratoryAppointmentCheckoutProgressAction $buildCheckoutProgress,
    ) {
        $laboratoryAppointment->load([
            'customer.user',
            'laboratoryStore',
            'laboratoryPurchase.laboratoryPurchaseItems',
            'laboratoryPurchase.transactions',
        ]);

        $purchase = $laboratoryAppointment->laboratoryPurchase;

        if ($purchase !== null && $purchase->laboratoryPurchaseItems->isNotEmpty()) {
            $studyItems = $purchase->laboratoryPurchaseItems->map(fn ($item) => [
                'id' => $item->id,
                'name' => $item->name,
                'gda_id' => $item->gda_id,
                'description' => filled($item->indications) ? $item->indications : null,
                'instructions' => filled($item->indications) ? $item->indications : null,
                'price_cents' => (int) $item->price_cents,
                'formatted_price' => $item->formatted_price,
                'requires_appointment' => null,
            ])->values()->all();
            $studyItemsSource = 'purchase';
        } else {
            $laboratoryAppointment->loadMissing([
                'customer.laboratoryCartItems.laboratoryTest',
            ]);
            $cartItems = $laboratoryAppointment->customer?->laboratoryCartItems ?? new Collection;
            $studyItems = $cartItems
                ->filter(fn ($item) => $item->laboratoryTest?->brand?->value === $laboratoryAppointment->brand->value)
                ->map(function ($item) {
                    $test = $item->laboratoryTest;
                    $priceCents = $test?->famedic_price_cents;

                    return [
                        'id' => $item->id,
                        'name' => $test?->name ?? 'Estudio',
                        'gda_id' => $test?->gda_id,
                        'description' => filled($test?->indications) ? $test->indications : null,
                        'instructions' => filled($test?->indications) ? $test->indications : null,
                        'price_cents' => $priceCents !== null ? (int) $priceCents : null,
                        'formatted_price' => $priceCents !== null ? formattedCentsPrice((int) $priceCents) : null,
                        'requires_appointment' => (bool) ($test?->requires_appointment ?? false),
                    ];
                })->values()->all();
            $studyItemsSource = 'cart';
        }

        $interactions = $laboratoryAppointment->interactions()
            ->with('adminUser:id,name,email')
            ->latest('id')
            ->get();

        $lastPreferenceInteraction = $interactions
            ->first(fn ($interaction) => $interaction->type === LaboratoryAppointmentInteractionType::PatientCallbackPreference);

        $callbackPreferenceSavedAtFormatted = $lastPreferenceInteraction?->created_at
            ?->timezone('America/Monterrey')
            ?->locale('es')
            ?->isoFormat('dddd D [de] MMMM [de] YYYY, h:mm a');

        $checkoutProgress = $buildCheckoutProgress($laboratoryAppointment);
        $prepareCheckoutPaymentLink = app(PrepareLaboratoryCheckoutPaymentLinkAction::class);

        $laboratoryAppointment->setAttribute(
            'is_obsolete',
            app(LaboratoryAppointmentPaymentValidity::class)->isObsoleteUnpaid($laboratoryAppointment),
        );

        return Inertia::render('Admin/LaboratoryAppointment', [
            'laboratoryAppointment' => $laboratoryAppointment,
            'laboratoryStores' => LaboratoryStore::ofBrand($laboratoryAppointment->brand)->orderBy('name')->get(),
            'studyItems' => $studyItems,
            'studyItemsSource' => $studyItemsSource,
            'genders' => Gender::casesWithLabels(),
            'interactions' => $interactions,
            'hasPaidLaboratoryPurchase' => $laboratoryAppointment->hasPaidLaboratoryPurchase(),
            'callbackPreferenceSavedAtFormatted' => $callbackPreferenceSavedAtFormatted,
            'checkoutProgress' => $checkoutProgress,
            'canSendPendingPaymentEmail' => $prepareCheckoutPaymentLink->canSendPendingPaymentEmail($laboratoryAppointment),
            'pendingPaymentEmailBlockReason' => $prepareCheckoutPaymentLink->canSendPendingPaymentEmail($laboratoryAppointment)
                ? null
                : ($checkoutProgress['payment_blocked_reason'] ?? 'La cita no está disponible para completar el checkout.'),
            'resumeCheckoutStep' => $checkoutProgress['resume_step'] ?? 'confirmation',
        ]);
    }

    public function storeInteraction(
        StoreLaboratoryAppointmentConciergeInteractionRequest $request,
        LaboratoryAppointment $laboratoryAppointment
    ) {
        $validated = $request->validated();
        $laboratoryAppointment->interactions()->create([
            'type' => LaboratoryAppointmentInteractionType::from($validated['type']),
            'body' => $validated['body'],
            'admin_user_id' => $request->user()->id,
        ]);

        return redirect()->back()
            ->flashMessage('Interacción registrada en la bitácora.');
    }

    public function update(
        UpdateLaboratoryAppointmentRequest $request,
        LaboratoryAppointment $laboratoryAppointment,
        UpdateLaboratoryAppointmentAction $action,
        PrepareLaboratoryCheckoutPaymentLinkAction $prepareCheckoutPaymentLink,
    ) {
        Log::info('Appointment Debug - Request Data', [
            'appointment_date' => $request->appointment_date,
            'appointment_time' => $request->appointment_time,
            'full_request' => $request->all(),
        ]);

        $wasConfirmedBeforeUpdate = $laboratoryAppointment->confirmed_at !== null;

        $action(
            appointment_date: $request->appointment_date,
            appointment_time: $request->appointment_time,
            patient_name: $request->patient_name,
            patient_paternal_lastname: $request->patient_paternal_lastname,
            patient_maternal_lastname: $request->patient_maternal_lastname,
            patient_birth_date: Carbon::parse($request->patient_birth_date),
            patient_gender: Gender::from($request->patient_gender),
            patient_phone: $request->patient_phone,
            patient_phone_country: $request->patient_phone_country,
            laboratory_store: $request->laboratory_store,
            notes: $request->notes,
            laboratoryAppointment: $laboratoryAppointment
        );

        $laboratoryAppointment->refresh();
        $flashMessage = 'Cita actualizada exitosamente.';

        $newlyConfirmed = ! $wasConfirmedBeforeUpdate && $laboratoryAppointment->confirmed_at !== null;

        if ($newlyConfirmed && $prepareCheckoutPaymentLink->canSendPendingPaymentEmail($laboratoryAppointment)) {
            if ($this->sendPaymentSummaryEmail($laboratoryAppointment, $prepareCheckoutPaymentLink)) {
                $flashMessage = 'Cita confirmada y se envió un correo al cliente para continuar con el pago.';
            }
        } elseif ($laboratoryAppointment->hasPaidLaboratoryPurchase() && $request->boolean('send_notification_email')) {
            if ($this->sendAppointmentInstructionsEmail($laboratoryAppointment)) {
                $flashMessage = 'Cita actualizada y se envió el correo de confirmación al cliente.';
            }
        }

        return redirect()->back()
            ->flashMessage($flashMessage);
    }

    public function sendPaymentSummary(
        SendLaboratoryAppointmentEmailRequest $request,
        LaboratoryAppointment $laboratoryAppointment,
        PrepareLaboratoryCheckoutPaymentLinkAction $prepareCheckoutPaymentLink,
    ) {
        if ($laboratoryAppointment->hasPaidLaboratoryPurchase()) {
            return redirect()->back()
                ->flashMessage('Esta cita ya tiene un pago registrado; no aplica el resumen de pago.');
        }

        if (! $prepareCheckoutPaymentLink->canSendPendingPaymentEmail($laboratoryAppointment)) {
            return redirect()->back()
                ->flashMessage('No se puede enviar el correo de pago: la cita no está disponible para completar el checkout.');
        }

        if (! $this->sendPaymentSummaryEmail($laboratoryAppointment, $prepareCheckoutPaymentLink)) {
            return redirect()->back()
                ->flashMessage('No se pudo enviar el correo: el cliente no tiene usuario asociado.');
        }

        return redirect()->back()
            ->flashMessage('Se envió el resumen de pago al cliente.');
    }

    public function sendAppointmentInstructions(
        SendLaboratoryAppointmentEmailRequest $request,
        LaboratoryAppointment $laboratoryAppointment,
    ) {
        if (! $laboratoryAppointment->confirmed_at) {
            return redirect()->back()
                ->flashMessage('Primero debes confirmar la cita antes de enviar indicaciones.');
        }

        if (! $laboratoryAppointment->hasPaidLaboratoryPurchase()) {
            return redirect()->back()
                ->flashMessage('El cliente aún no ha pagado; usa «Enviar resumen de pago».');
        }

        if (! $this->sendAppointmentInstructionsEmail($laboratoryAppointment)) {
            return redirect()->back()
                ->flashMessage('No se pudo enviar el correo: el cliente no tiene usuario asociado.');
        }

        return redirect()->back()
            ->flashMessage('Se envió el correo con indicaciones y datos de la cita.');
    }

    private function sendPaymentSummaryEmail(
        LaboratoryAppointment $laboratoryAppointment,
        PrepareLaboratoryCheckoutPaymentLinkAction $prepareCheckoutPaymentLink,
    ): bool {
        $user = $laboratoryAppointment->customer?->user;
        if (! $user) {
            return false;
        }

        $checkoutUrl = $prepareCheckoutPaymentLink($laboratoryAppointment);
        if ($checkoutUrl === null) {
            return false;
        }

        $appointmentFirstFlow = app(LaboratoryCheckoutFlowEligibility::class)->usesAppointmentFirstFlow(
            $laboratoryAppointment->customer,
            $laboratoryAppointment->brand,
        );

        $user->notify(
            new LaboratoryAppointmentConfirmedPendingPayment(
                $laboratoryAppointment,
                $checkoutUrl,
                $appointmentFirstFlow,
            )
        );

        return true;
    }

    private function sendAppointmentInstructionsEmail(LaboratoryAppointment $laboratoryAppointment): bool
    {
        $user = $laboratoryAppointment->customer?->user;
        if (! $user) {
            return false;
        }

        $laboratoryAppointment->loadMissing([
            'customer.user',
            'laboratoryStore',
            'laboratoryPurchase.transactions',
            'laboratoryPurchase.laboratoryPurchaseItems',
            'customer.laboratoryCartItems.laboratoryTest',
        ]);

        $user->notify(new LaboratoryAppointmentUpdatedByConcierge($laboratoryAppointment));

        return true;
    }

    public function destroy(
        DestroyLaboratoryAppointmentRequest $request,
        LaboratoryAppointment $laboratoryAppointment,
        LaboratoryAppointmentPaymentValidity $appointmentPaymentValidity,
    ) {
        $returnToObsolete = $appointmentPaymentValidity->isObsoleteUnpaid($laboratoryAppointment);

        $laboratoryAppointment->delete();

        return redirect()->route(
            'admin.laboratory-appointments.index',
            $returnToObsolete ? ['view' => 'obsolete'] : [],
        )->flashMessage('Cita eliminada exitosamente.');
    }

    public function bulkDelete(
        BulkDeleteOldLaboratoryAppointmentsRequest $request,
        DetermineOldPendingLaboratoryAppointmentEligibilityAction $oldPendingEligibility,
    ) {
        $validated = $request->validated();
        $requestedIds = collect($validated['appointment_ids'])
            ->map(fn ($id) => (int) $id)
            ->values();

        $operationUuid = (string) Str::uuid();
        $actorId = $request->user()->id;

        $result = DB::transaction(function () use (
            $requestedIds,
            $operationUuid,
            $actorId,
            $oldPendingEligibility,
        ) {
            $appointments = LaboratoryAppointment::query()
                ->whereIn('id', $requestedIds)
                ->lockForUpdate()
                ->get();

            $eligible = $appointments
                ->filter(fn (LaboratoryAppointment $appointment) => $oldPendingEligibility($appointment))
                ->values();

            $eligibleIds = $eligible->pluck('id')->map(fn ($id) => (int) $id)->all();
            $skippedIds = $requestedIds
                ->reject(fn (int $id) => in_array($id, $eligibleIds, true))
                ->values()
                ->all();

            foreach ($eligible as $appointment) {
                $appointment->interactions()->create([
                    'type' => LaboratoryAppointmentInteractionType::AdminBulkSoftDelete,
                    'body' => 'Retirada de Pendientes por atender por limpieza administrativa de citas antiguas.',
                    'admin_user_id' => $actorId,
                    'metadata' => [
                        'operation_uuid' => $operationUuid,
                        'actor_id' => $actorId,
                        'origin' => 'admin_pending_appointments',
                        'selected_count' => $requestedIds->count(),
                        'eligible_count' => $eligible->count(),
                        'appointment_id' => $appointment->id,
                        'reason' => 'old_pending_cleanup',
                    ],
                ]);

                $appointment->delete();
            }

            return [
                'deleted' => $eligible->count(),
                'skipped' => count($skippedIds),
                'skipped_ids' => $skippedIds,
                'errors' => [],
            ];
        });

        return response()->json($result);
    }
}
