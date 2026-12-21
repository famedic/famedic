<?php

namespace App\Services\Laboratory;

use App\Enums\CouponPurchaseType;
use App\Enums\GdaOrderStatus;
use App\Enums\OriginalPaymentFinancialStatus;
use App\Enums\OriginalPaymentRecoveryStatus;
use App\Models\CouponTransaction;
use App\Models\LaboratoryOriginalPaymentReconciliation;
use App\Models\LaboratoryOriginalPaymentRecovery;
use App\Models\LaboratoryPurchase;
use App\Models\Transaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class OriginalPaymentRecoveryEligibility
{
    public function originalTransaction(LaboratoryPurchase $purchase): ?Transaction
    {
        $purchase->loadMissing('transactions');

        return $purchase->transactions
            ->sortBy('id')
            ->first();
    }

    public function latestReconciliation(LaboratoryPurchase $purchase): ?LaboratoryOriginalPaymentReconciliation
    {
        if (! $this->reconciliationTablesExist()) {
            return null;
        }

        return LaboratoryOriginalPaymentReconciliation::query()
            ->with(['administratorUser', 'correctionAppliedBy'])
            ->where('laboratory_purchase_id', $purchase->id)
            ->latest('id')
            ->first();
    }

    public function hasConfirmedGdaIdentifiers(LaboratoryPurchase $purchase): bool
    {
        return filled($purchase->gda_order_id)
            && trim((string) $purchase->gda_order_id) !== '0'
            && filled($purchase->gda_consecutivo);
    }

    public function hasChargeEvidence(Transaction $transaction): bool
    {
        $gatewayId = trim((string) ($transaction->gateway_transaction_id ?? ''));
        $reference = trim((string) ($transaction->reference_id ?? ''));

        if ($gatewayId !== '' && ! in_array($gatewayId, ['pending', 'REF_ODESSA'], true)) {
            return true;
        }

        return $reference !== '' && ! in_array($reference, ['pending'], true);
    }

    public function amountsMatch(LaboratoryPurchase $purchase, Transaction $transaction): bool
    {
        $charged = (int) $transaction->transaction_amount_cents;
        $total = (int) $purchase->total_cents;
        $discount = (int) ($purchase->coupon_discount_cents ?? 0);
        $net = max(0, $total - $discount);

        return $charged === $total || $charged === $net;
    }

    public function hasIncompatibleCompensation(LaboratoryPurchase $purchase): bool
    {
        if (filled($purchase->replacement_laboratory_purchase_id) || filled($purchase->replaces_laboratory_purchase_id)) {
            return true;
        }

        return CouponTransaction::query()
            ->where('purchase_type', CouponPurchaseType::Lab)
            ->where('purchase_id', $purchase->id)
            ->notReversed()
            ->exists();
    }

    public function hasBlockingRecoveryAttempt(LaboratoryPurchase $purchase): bool
    {
        if (! $this->recoveryTablesExist()) {
            return false;
        }

        return LaboratoryOriginalPaymentRecovery::query()
            ->where('laboratory_purchase_id', $purchase->id)
            ->whereIn('status', [
                OriginalPaymentRecoveryStatus::UncertainAfterSend->value,
                OriginalPaymentRecoveryStatus::PersistenceFailed->value,
                OriginalPaymentRecoveryStatus::Confirmed->value,
            ])
            ->exists();
    }

    /**
     * @return list<string>
     */
    public function blockReasons(LaboratoryPurchase $purchase): array
    {
        $reasons = [];

        if ($purchase->trashed()) {
            $reasons[] = 'El pedido está cancelado.';
        }

        if ($this->hasConfirmedGdaIdentifiers($purchase) || $purchase->gda_status === GdaOrderStatus::Confirmed) {
            $reasons[] = 'GDA ya tiene un pedido confirmado para esta compra.';
        }

        if ($purchase->gda_status === GdaOrderStatus::Uncertain) {
            $reasons[] = 'El pedido GDA está en estado incierto. Hay que conciliar GDA antes de otro intento.';
        }

        if ($this->hasBlockingRecoveryAttempt($purchase)) {
            $reasons[] = 'Ya existe un intento de recuperación con pago original que requiere conciliación o ya quedó confirmado.';
        }

        if ($purchase->laboratoryPurchaseItems()->count() === 0) {
            $reasons[] = 'El pedido no tiene estudios registrados.';
        } else {
            foreach ($purchase->laboratoryPurchaseItems as $item) {
                if (blank($item->gda_id) || blank($item->name) || $item->price_cents === null) {
                    $reasons[] = 'Los estudios del pedido no conservan identificador, nombre o precio original.';
                    break;
                }
            }
        }

        if ($purchase->customer === null) {
            $reasons[] = 'La compra no tiene cliente asociado.';
        }

        $transaction = $this->originalTransaction($purchase);
        if ($transaction === null) {
            $reasons[] = 'No hay una transacción original asociada.';
        } else {
            if ((int) $transaction->id <= 0) {
                $reasons[] = 'La transacción original no es válida.';
            }

            if (! $this->hasChargeEvidence($transaction)) {
                $reasons[] = 'No hay evidencia verificable del cargo original.';
            }

            if (! $this->amountsMatch($purchase, $transaction)) {
                $reasons[] = 'El importe de la transacción no corresponde al de la compra.';
            }
        }

        if ($this->hasIncompatibleCompensation($purchase)) {
            $reasons[] = 'Ya existe una compensación, reemplazo o saldo a favor incompatible.';
        }

        $reconciliation = $this->latestReconciliation($purchase);
        if (! $this->reconciliationTablesExist() || ! $this->recoveryTablesExist()) {
            $reasons[] = 'La conciliación del pago original aún no está disponible en este entorno.';
        } elseif ($reconciliation === null) {
            $reasons[] = 'Falta la conciliación administrativa del pago original y de GDA.';
        } else {
            if ($transaction && (int) $reconciliation->transaction_id !== (int) $transaction->id) {
                $reasons[] = 'La conciliación no corresponde a la transacción original.';
            }

            $status = $reconciliation->financial_status;
            if (! $status instanceof OriginalPaymentFinancialStatus || ! $status->allowsOriginalPaymentRecovery()) {
                $reasons[] = 'El pago original no está acreditado como vigente: '.($status?->label() ?? 'Pago no verificado').'.';
            }

            if (! $reconciliation->gda_absence_verified || blank($reconciliation->gda_verification_reference)) {
                $reasons[] = 'Falta evidencia de que GDA no tiene un pedido para esta requisición.';
            }
        }

        if ($transaction && $reconciliation?->correction_applied_at) {
            $fresh = Transaction::withTrashed()->find($transaction->id);
            if ($fresh?->trashed()) {
                $reasons[] = 'La transacción original sigue eliminada lógicamente.';
            }
            if ($fresh?->refunded_at) {
                $reasons[] = 'La transacción original todavía conserva una marca interna de devolución.';
            }
        }

        return array_values(array_unique($reasons));
    }

    public function canRecover(LaboratoryPurchase $purchase): bool
    {
        return $this->blockReasons($purchase) === [];
    }

    public function canShowAction(LaboratoryPurchase $purchase): bool
    {
        return ! $purchase->trashed()
            && $purchase->gda_status !== GdaOrderStatus::Confirmed;
    }

    public function schemaReady(): bool
    {
        return $this->reconciliationTablesExist() && $this->recoveryTablesExist();
    }

    /**
     * @return array<string, mixed>
     */
    public function preview(LaboratoryPurchase $purchase): array
    {
        $purchase->loadMissing([
            'customer.user',
            'transactions',
            'laboratoryPurchaseItems',
            'laboratoryAppointment.laboratoryStore',
        ]);

        $transaction = $this->originalTransaction($purchase);
        $reconciliation = $this->latestReconciliation($purchase);
        $reasons = $this->blockReasons($purchase);

        return [
            'eligible' => $reasons === [],
            'block_reasons' => $reasons,
            'purchase' => [
                'id' => $purchase->id,
                'brand' => $purchase->brand?->value,
                'gda_status' => $purchase->gda_status?->value,
                'gda_status_label' => $purchase->gda_status?->label(),
                'gda_order_id' => $purchase->gda_order_id,
                'formatted_total' => $purchase->formatted_total,
                'total_cents' => (int) $purchase->total_cents,
            ],
            'transaction' => $transaction ? [
                'id' => $transaction->id,
                'payment_method' => $transaction->payment_method ?: $transaction->gateway,
                'gateway_transaction_id' => $transaction->gateway_transaction_id,
                'reference_id' => $transaction->reference_id,
                'formatted_amount' => formattedCentsPrice((int) $transaction->transaction_amount_cents),
                'payment_status' => $transaction->payment_status,
                'gateway_status' => $transaction->gateway_status,
                'refunded_at' => $transaction->refunded_at,
                'deleted_at' => optional($transaction->deleted_at)?->toDateTimeString(),
                'trashed' => $transaction->trashed(),
            ] : null,
            'reconciliation' => $reconciliation ? [
                'id' => $reconciliation->id,
                'financial_status' => $reconciliation->financial_status?->value,
                'financial_status_label' => $reconciliation->financial_status?->label(),
                'provider_verification_reference' => $reconciliation->provider_verification_reference,
                'gda_absence_verified' => $reconciliation->gda_absence_verified,
                'gda_verification_reference' => $reconciliation->gda_verification_reference,
                'gda_verification_reason' => $reconciliation->gda_verification_reason,
                'correction_applied_at' => optional($reconciliation->correction_applied_at)?->toDateTimeString(),
                'correction_applied_by' => $reconciliation->correctionAppliedBy?->email,
                'reconciled_at' => optional($reconciliation->reconciled_at)?->toDateTimeString(),
                'administrator' => $reconciliation->administratorUser?->email,
                'reason' => $reconciliation->reason,
            ] : null,
            'financial_statuses' => collect(OriginalPaymentFinancialStatus::cases())->map(fn ($status) => [
                'value' => $status->value,
                'label' => $status->label(),
            ])->values()->all(),
            'items' => $purchase->laboratoryPurchaseItems->map(fn ($item) => [
                'gda_id' => $item->gda_id,
                'name' => $item->name,
                'price_cents' => (int) $item->price_cents,
                'formatted_price' => $item->formatted_price,
            ])->values()->all(),
            'appointment' => $purchase->laboratoryAppointment ? [
                'id' => $purchase->laboratoryAppointment->id,
                'formatted_appointment_date' => $purchase->laboratoryAppointment->formatted_appointment_date ?? null,
                'store_name' => $purchase->laboratoryAppointment->laboratoryStore?->name,
            ] : null,
            'new_charge_formatted' => formattedCentsPrice(0),
            'balance_used_formatted' => formattedCentsPrice(0),
            'history' => $this->history($purchase),
            'schema_ready' => $this->schemaReady(),
            'checklist' => $this->checklist($purchase, $transaction, $reconciliation),
            'consequences' => $this->consequences($purchase, $transaction),
        ];
    }

    /**
     * @return list<array{key: string, label: string, done: bool, detail: string}>
     */
    public function checklist(
        LaboratoryPurchase $purchase,
        ?Transaction $transaction,
        ?LaboratoryOriginalPaymentReconciliation $reconciliation,
    ): array {
        $itemsIntact = $purchase->laboratoryPurchaseItems->isNotEmpty()
            && $purchase->laboratoryPurchaseItems->every(
                fn ($item) => filled($item->gda_id) && filled($item->name) && $item->price_cents !== null
            );

        return [
            [
                'key' => 'gda_pending',
                'label' => 'Pedido GDA pendiente o fallido',
                'done' => ! $this->hasConfirmedGdaIdentifiers($purchase)
                    && $purchase->gda_status !== GdaOrderStatus::Confirmed
                    && $purchase->gda_status !== GdaOrderStatus::Uncertain,
                'detail' => $purchase->gda_status === GdaOrderStatus::Uncertain
                    ? 'El pedido está incierto y requiere conciliación GDA.'
                    : 'Estado actual: '.($purchase->gda_status?->label() ?? 'sin estado'),
            ],
            [
                'key' => 'transaction',
                'label' => 'Transacción original localizada',
                'done' => $transaction !== null,
                'detail' => $transaction
                    ? 'Transacción #'.$transaction->id.($transaction->trashed() ? ' · eliminada lógicamente' : '')
                    : 'No hay transacción original asociada.',
            ],
            [
                'key' => 'charge_evidence',
                'label' => 'Evidencia verificable del cargo',
                'done' => $transaction !== null && $this->hasChargeEvidence($transaction),
                'detail' => $transaction
                    ? (string) ($transaction->gateway_transaction_id ?: $transaction->reference_id ?: 'Sin referencia')
                    : 'Sin cargo original.',
            ],
            [
                'key' => 'studies',
                'label' => 'Estudios y precios originales íntegros',
                'done' => $itemsIntact,
                'detail' => $itemsIntact
                    ? $purchase->laboratoryPurchaseItems->count().' estudio(s) conservados.'
                    : 'Faltan identificador, nombre o precio original.',
            ],
            [
                'key' => 'reconciliation',
                'label' => 'Conciliación administrativa registrada',
                'done' => $reconciliation !== null,
                'detail' => $reconciliation
                    ? 'Registrada el '.(optional($reconciliation->reconciled_at)?->toDateTimeString() ?? 'sin fecha')
                    : 'Aún no hay conciliación.',
            ],
            [
                'key' => 'payment_applied',
                'label' => 'Pago original acreditado como vigente',
                'done' => $reconciliation?->financial_status === OriginalPaymentFinancialStatus::ConfirmedApplied,
                'detail' => $reconciliation?->financial_status?->label() ?? 'Pago no verificado',
            ],
            [
                'key' => 'gda_absence',
                'label' => 'Inexistencia de pedido GDA verificada',
                'done' => (bool) $reconciliation?->gda_absence_verified
                    && filled($reconciliation?->gda_verification_reference),
                'detail' => $reconciliation?->gda_verification_reference ?: 'Pendiente de evidencia GDA.',
            ],
            [
                'key' => 'correction',
                'label' => 'Corrección financiera auditada aplicada',
                'done' => $transaction !== null
                    && (
                        ($reconciliation?->correction_applied_at !== null && ! $transaction->trashed() && $transaction->refunded_at === null)
                        || (
                            $reconciliation?->financial_status === OriginalPaymentFinancialStatus::ConfirmedApplied
                            && $reconciliation?->gda_absence_verified
                        )
                    ),
                'detail' => $reconciliation?->correction_applied_at
                    ? 'Aplicada el '.$reconciliation->correction_applied_at->toDateTimeString()
                    : 'Al recuperar se reactivará el pago original: se restaurará la transacción y se limpiará refunded_at.',
            ],
            [
                'key' => 'no_compensation',
                'label' => 'Sin compensación incompatible',
                'done' => ! $this->hasIncompatibleCompensation($purchase),
                'detail' => $this->hasIncompatibleCompensation($purchase)
                    ? 'Ya existe saldo a favor, reemplazo o compensación.'
                    : 'No hay saldo a favor ni reemplazo sobre esta compra.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function consequences(LaboratoryPurchase $purchase, ?Transaction $transaction): array
    {
        $simulateGda = \App\Support\GDA\GdaApiUrl::shouldSimulateOrders();
        $activeCampaignEnabled = (bool) config('services.activecampaign.enabled', true);
        $queue = (string) config('queue.default');
        $activeCampaignQueue = (string) config('services.activecampaign.queue', 'activecampaign');

        return [
            'gda_simulated' => $simulateGda,
            'appointment_preserved' => $purchase->laboratoryAppointment !== null,
            'transaction_trashed' => (bool) $transaction?->trashed(),
            'transaction_has_refunded_at' => filled($transaction?->refunded_at),
            'notifications' => [
                [
                    'key' => 'confirmation_email',
                    'label' => 'Correo de confirmación al cliente',
                    'status' => 'no_send',
                    'detail' => 'La recuperación no envía el correo de compra confirmada. El reenvío sigue siendo una acción administrativa aparte.',
                ],
                [
                    'key' => 'sms',
                    'label' => 'SMS',
                    'status' => 'no_send',
                    'detail' => 'Esta recuperación no dispara SMS.',
                ],
                [
                    'key' => 'whatsapp',
                    'label' => 'WhatsApp',
                    'status' => 'no_send',
                    'detail' => 'Esta recuperación no dispara WhatsApp.',
                ],
                [
                    'key' => 'admin_notice',
                    'label' => 'Aviso administrativo',
                    'status' => 'conditional',
                    'detail' => 'Si GDA queda incierto, se registra un fallo en el historial administrativo. No se notifica al cliente.',
                ],
                [
                    'key' => 'activecampaign',
                    'label' => 'ActiveCampaign',
                    'status' => $activeCampaignEnabled ? 'conditional' : 'no_execute',
                    'detail' => $activeCampaignEnabled
                        ? 'Solo si GDA queda confirmado. Se encola laboratory_purchase_completed cuando hay un correo válido. ActiveCampaign está activo. Cola de la app: '.$queue.'. Cola AC: '.$activeCampaignQueue.'.'
                        : 'ActiveCampaign está desactivado en este entorno.',
                ],
                [
                    'key' => 'google',
                    'label' => 'Conversión Google',
                    'status' => 'no_execute',
                    'detail' => 'Esta recuperación no registra conversiones de Google.',
                ],
                [
                    'key' => 'meta',
                    'label' => 'Conversión Meta',
                    'status' => 'no_execute',
                    'detail' => 'Esta recuperación no registra conversiones de Meta.',
                ],
                [
                    'key' => 'jobs',
                    'label' => 'Jobs y listeners',
                    'status' => $activeCampaignEnabled ? 'conditional' : 'no_execute',
                    'detail' => $activeCampaignEnabled
                        ? 'Si GDA confirma y se crea un despacho pendiente, se encola el job de salida de ActiveCampaign. El observer de la compra no envía notificaciones.'
                        : 'No se encola el job de ActiveCampaign porque la integración está desactivada. El observer de la compra no envía notificaciones.',
                ],
                [
                    'key' => 'invoice',
                    'label' => 'Facturación',
                    'status' => 'no_execute',
                    'detail' => 'La recuperación no crea ni envía una solicitud de factura.',
                ],
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function history(LaboratoryPurchase $purchase): array
    {
        if (! $this->recoveryTablesExist()) {
            return [];
        }

        return LaboratoryOriginalPaymentRecovery::query()
            ->with('administratorUser')
            ->where('laboratory_purchase_id', $purchase->id)
            ->latest('id')
            ->get()
            ->map(fn (LaboratoryOriginalPaymentRecovery $recovery) => [
                'id' => $recovery->id,
                'correlation_id' => $recovery->correlation_id,
                'status' => $recovery->status?->value,
                'reason' => $recovery->reason,
                'gda_order_id' => $recovery->gda_order_id,
                'failure_stage' => $recovery->failure_stage,
                'administrator' => $recovery->administratorUser?->email,
                'created_at' => optional($recovery->created_at)?->toDateTimeString(),
                'method' => $recovery->method,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function transactionSnapshot(Transaction $transaction): array
    {
        return [
            'id' => $transaction->id,
            'payment_method' => $transaction->payment_method,
            'gateway' => $transaction->gateway,
            'payment_status' => $transaction->payment_status,
            'gateway_status' => $transaction->gateway_status,
            'gateway_transaction_id' => $transaction->gateway_transaction_id,
            'reference_id' => $transaction->reference_id,
            'refunded_at' => $transaction->refunded_at,
            'deleted_at' => optional($transaction->deleted_at)?->toDateTimeString(),
            'amount_cents' => (int) $transaction->transaction_amount_cents,
        ];
    }

    public function sanitizedRefundResponse(Transaction $transaction): ?array
    {
        $response = $transaction->gateway_response;
        if (! is_array($response)) {
            return null;
        }

        return [
            'success' => $response['success'] ?? null,
            'status' => $response['status'] ?? null,
            'data_error' => data_get($response, 'data.error'),
            'data_mensaje' => data_get($response, 'data.mensaje'),
            'data_codigo' => data_get($response, 'data.codigo'),
        ];
    }

    private function reconciliationTablesExist(): bool
    {
        return Schema::hasTable('laboratory_original_payment_reconciliations');
    }

    private function recoveryTablesExist(): bool
    {
        return Schema::hasTable('laboratory_original_payment_recoveries');
    }
}
