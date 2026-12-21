<?php

namespace App\Actions\Laboratories;

use App\Enums\GdaOrderStatus;
use App\Enums\LaboratoryGdaFailureOperation;
use App\Enums\OriginalPaymentRecoveryStatus;
use App\Exceptions\GdaOrderDefinitiveException;
use App\Exceptions\GdaOrderResultUncertainException;
use App\Exceptions\RecoverGdaLaboratoryPurchaseException;
use App\Models\Address;
use App\Models\Contact;
use App\Models\LaboratoryCartItem;
use App\Models\LaboratoryOriginalPaymentRecovery;
use App\Models\LaboratoryPurchase;
use App\Models\LaboratoryTest;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Laboratory\GdaOrderConfirmation;
use App\Services\Laboratory\LaboratoryGdaFailureLogService;
use App\Services\Laboratory\OriginalPaymentRecoveryEligibility;
use App\Services\Laboratory\UncertainGdaPaymentGuard;
use App\Services\Orders\OrderAutomationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class RecoverLaboratoryPurchaseWithOriginalPaymentAction
{
    public function __construct(
        private CreateGDAQuotationAction $createGDAQuotationAction,
        private OriginalPaymentRecoveryEligibility $eligibility,
        private ApplyOriginalPaymentCorrectionAction $applyOriginalPaymentCorrectionAction,
        private UncertainGdaPaymentGuard $paymentGuard,
        private LaboratoryGdaFailureLogService $laboratoryGdaFailureLogService,
        private OrderAutomationService $orderAutomationService,
    ) {}

    public function __invoke(LaboratoryPurchase $purchase, User $actor, string $reason): LaboratoryPurchase
    {
        if (! $actor->can('recoverGdaWithOriginalPayment', $purchase)) {
            throw new RecoverGdaLaboratoryPurchaseException('No tiene autorización para recuperar este pedido con el pago original.');
        }

        if (! $this->eligibility->schemaReady()) {
            throw new RecoverGdaLaboratoryPurchaseException('Falta aplicar la migración de conciliación del pago original en este entorno.');
        }

        $lock = Cache::lock('gda-recover-original:'.$purchase->id, 120);
        if (! $lock->get()) {
            throw new RecoverGdaLaboratoryPurchaseException('Ya hay una recuperación en curso para este pedido.');
        }

        try {
            return $this->paymentGuard->withLock('original-recover:'.$purchase->id, function () use ($purchase, $actor, $reason) {
                return $this->recover($purchase, $actor, $reason);
            });
        } finally {
            optional($lock)->release();
        }
    }

    private function recover(LaboratoryPurchase $purchase, User $actor, string $reason): LaboratoryPurchase
    {
        $purchase->refresh();
        $purchase->loadMissing([
            'customer.user',
            'transactions',
            'laboratoryPurchaseItems',
            'laboratoryAppointment',
        ]);

        $correlationId = (string) Str::uuid();
        $transaction = $this->eligibility->originalTransaction($purchase);
        $reconciliation = $this->eligibility->latestReconciliation($purchase);

        $attempt = LaboratoryOriginalPaymentRecovery::query()->create([
            'correlation_id' => $correlationId,
            'laboratory_purchase_id' => $purchase->id,
            'transaction_id' => $transaction?->id,
            'reconciliation_id' => $reconciliation?->id,
            'administrator_user_id' => $actor->id,
            'method' => 'original_payment',
            'reason' => $reason,
            'status' => OriginalPaymentRecoveryStatus::Started,
            'previous_purchase_state' => $this->purchaseState($purchase),
            'previous_transaction_state' => $transaction ? $this->eligibility->transactionSnapshot($transaction) : null,
        ]);

        if (! $this->eligibility->canRecover($purchase)) {
            $attempt->update([
                'status' => OriginalPaymentRecoveryStatus::Blocked,
                'failure_stage' => 'eligibility',
                'posterior_state' => $this->purchaseState($purchase->fresh()),
            ]);

            throw new RecoverGdaLaboratoryPurchaseException(
                $this->eligibility->blockReasons($purchase)[0] ?? 'Este pedido no puede recuperarse con el pago original.'
            );
        }

        ($this->applyOriginalPaymentCorrectionAction)($purchase, $actor);
        $purchase->refresh();
        $purchase->load(['transactions']);
        $transaction = $this->eligibility->originalTransaction($purchase);
        $freshTransaction = $transaction ? Transaction::withTrashed()->find($transaction->id) : null;
        if ($freshTransaction === null || $freshTransaction->trashed() || $freshTransaction->refunded_at) {
            $attempt->update([
                'status' => OriginalPaymentRecoveryStatus::Blocked,
                'failure_stage' => 'financial_correction',
                'posterior_state' => $this->purchaseState($purchase->fresh()),
            ]);

            throw new RecoverGdaLaboratoryPurchaseException(
                'No se pudo reactivar el pago original. La transacción sigue cancelada o marcada como devuelta.'
            );
        }

        $gdaQuotation = null;

        try {
            $cartItems = $this->cartItemsFromOriginalPurchase($purchase);
            $contact = $this->contactFromPurchase($purchase);
            $address = $this->addressFromPurchase($purchase);

            $gdaQuotation = ($this->createGDAQuotationAction)(
                $purchase->customer,
                $address,
                $contact,
                $purchase->brand->value,
                $cartItems,
                $purchase->id,
            );
        } catch (GdaOrderDefinitiveException $e) {
            $this->failAttempt($attempt, $purchase, OriginalPaymentRecoveryStatus::FailedBeforeSend, 'gda_preparation', $e);
            throw $e;
        } catch (GdaOrderResultUncertainException $e) {
            $this->markUncertain($purchase, $e, $actor);
            $this->failAttempt($attempt, $purchase, OriginalPaymentRecoveryStatus::UncertainAfterSend, 'gda_order_request', $e, $e->context()['response_summary'] ?? []);
            throw $e;
        } catch (Throwable $e) {
            $this->failAttempt($attempt, $purchase, OriginalPaymentRecoveryStatus::FailedBeforeSend, 'gda_preparation', $e);
            throw $e;
        }

        if (! is_array($gdaQuotation) || ! GdaOrderConfirmation::valid($gdaQuotation)) {
            $uncertain = new GdaOrderResultUncertainException('gda_invalid_identifiers', $purchase);
            $this->markUncertain($purchase, $uncertain, $actor);
            $this->failAttempt($attempt, $purchase, OriginalPaymentRecoveryStatus::UncertainAfterSend, 'gda_response_validation', $uncertain);
            throw $uncertain;
        }

        try {
            DB::transaction(function () use ($purchase, $gdaQuotation) {
                $purchase->update([
                    'gda_order_id' => $gdaQuotation['id'],
                    'gda_consecutivo' => $gdaQuotation['infogda_consecutivo'] ?? null,
                    'gda_status' => GdaOrderStatus::Confirmed,
                    'has_gda_warning' => false,
                    'gda_warning_message' => null,
                    'gda_acuse' => $gdaQuotation['gda_acuse'] ?? null,
                    'gda_response' => $gdaQuotation['gda_response'] ?? null,
                    'gda_code_http' => $gdaQuotation['gda_code_http'] ?? null,
                    'gda_mensaje' => $gdaQuotation['gda_mensaje'] ?? null,
                    'gda_description' => $gdaQuotation['gda_description'] ?? null,
                    'pdf_base64' => $gdaQuotation['pdf_base64'] ?? null,
                ]);

                $purchase->refresh();
                if (
                    $purchase->gda_status !== GdaOrderStatus::Confirmed
                    || blank($purchase->gda_order_id)
                    || trim((string) $purchase->gda_order_id) === '0'
                    || blank($purchase->gda_consecutivo)
                ) {
                    throw GdaOrderResultUncertainException::forInvariant('gda_completion_invariant_failed', $purchase);
                }
            });
        } catch (Throwable $e) {
            $purchase->forceFill([
                'gda_order_id' => $gdaQuotation['id'],
                'gda_consecutivo' => $gdaQuotation['infogda_consecutivo'] ?? null,
                'gda_status' => GdaOrderStatus::Uncertain,
                'has_gda_warning' => true,
                'gda_warning_message' => 'GDA confirmó el pedido, pero falló la persistencia local. Correlación: '.$correlationId,
            ])->save();

            $this->failAttempt(
                $attempt,
                $purchase,
                OriginalPaymentRecoveryStatus::PersistenceFailed,
                'local_persistence',
                $e,
                ['id' => $gdaQuotation['id'] ?? null, 'infogda_consecutivo' => $gdaQuotation['infogda_consecutivo'] ?? null],
            );

            throw new GdaOrderResultUncertainException('gda_persistence_failed', $purchase);
        }

        $purchase->refresh();
        $attempt->update([
            'status' => OriginalPaymentRecoveryStatus::Confirmed,
            'gda_order_id' => $purchase->gda_order_id,
            'gda_result_summary' => [
                'id' => $purchase->gda_order_id,
                'infogda_consecutivo' => $purchase->gda_consecutivo,
            ],
            'posterior_state' => $this->purchaseState($purchase),
        ]);

        Log::info('[GDA Original Payment Recover] Purchase recovered', [
            'purchase_id' => $purchase->id,
            'transaction_id' => $transaction?->id,
            'admin_user_id' => $actor->id,
            'correlation_id' => $correlationId,
            'gda_order_id' => $purchase->gda_order_id,
        ]);

        $this->dispatchAutomation($purchase);

        return $purchase->fresh(['transactions', 'laboratoryPurchaseItems', 'laboratoryAppointment']);
    }

    /**
     * @return Collection<int, LaboratoryCartItem>
     */
    private function cartItemsFromOriginalPurchase(LaboratoryPurchase $purchase): Collection
    {
        return $purchase->laboratoryPurchaseItems->map(function ($item) {
            $test = new LaboratoryTest([
                'gda_id' => $item->gda_id,
                'name' => $item->name,
                'famedic_price_cents' => (int) $item->price_cents,
            ]);

            $cartItem = new LaboratoryCartItem;
            $cartItem->setRelation('laboratoryTest', $test);

            return $cartItem;
        });
    }

    private function contactFromPurchase(LaboratoryPurchase $purchase): Contact
    {
        return new Contact([
            'customer_id' => $purchase->customer_id,
            'name' => $purchase->name,
            'paternal_lastname' => $purchase->paternal_lastname,
            'maternal_lastname' => $purchase->maternal_lastname,
            'phone' => $purchase->phone,
            'phone_country' => $purchase->phone_country,
            'birth_date' => $purchase->birth_date,
            'gender' => $purchase->gender,
        ]);
    }

    private function addressFromPurchase(LaboratoryPurchase $purchase): Address
    {
        return new Address([
            'customer_id' => $purchase->customer_id,
            'street' => $purchase->street,
            'number' => $purchase->number,
            'neighborhood' => $purchase->neighborhood,
            'state' => $purchase->state,
            'city' => $purchase->city,
            'zipcode' => $purchase->zipcode,
            'additional_references' => $purchase->additional_references,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function purchaseState(LaboratoryPurchase $purchase): array
    {
        return [
            'gda_status' => $purchase->gda_status?->value,
            'gda_order_id' => $purchase->gda_order_id,
            'gda_consecutivo' => $purchase->gda_consecutivo,
            'total_cents' => (int) $purchase->total_cents,
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function failAttempt(
        LaboratoryOriginalPaymentRecovery $attempt,
        LaboratoryPurchase $purchase,
        OriginalPaymentRecoveryStatus $status,
        string $stage,
        Throwable $exception,
        array $summary = [],
    ): void {
        $attempt->update([
            'status' => $status,
            'failure_stage' => $stage,
            'exception_class' => $exception::class,
            'gda_result_summary' => $summary ?: null,
            'posterior_state' => $this->purchaseState($purchase->fresh()),
        ]);

        Log::warning('[GDA Original Payment Recover] Attempt failed', [
            'purchase_id' => $purchase->id,
            'correlation_id' => $attempt->correlation_id,
            'stage' => $stage,
            'exception_class' => $exception::class,
        ]);
    }

    private function markUncertain(
        LaboratoryPurchase $purchase,
        GdaOrderResultUncertainException $exception,
        User $actor,
    ): void {
        $purchase->forceFill([
            'gda_status' => GdaOrderStatus::Uncertain,
            'has_gda_warning' => true,
            'gda_warning_message' => $exception->getMessage(),
            'gda_mensaje' => 'uncertain',
            'gda_description' => $exception->reason(),
        ])->save();

        $this->laboratoryGdaFailureLogService->recordUncertain(
            $exception,
            LaboratoryGdaFailureOperation::AdminRecoverOriginalPayment,
            administrator: $actor,
            purchase: $purchase,
        );
    }

    private function dispatchAutomation(LaboratoryPurchase $purchase): void
    {
        try {
            $purchase->loadMissing(['customer.user', 'transactions', 'laboratoryPurchaseItems']);
            if ($purchase->transactions->isEmpty()) {
                return;
            }
            $this->orderAutomationService->handleLaboratoryOrder(
                $this->orderAutomationService->contextForLaboratory($purchase)
            );
        } catch (Throwable $e) {
            Log::error('[GDA Original Payment Recover] Automation failed after recovery', [
                'purchase_id' => $purchase->id,
                'exception_class' => $e::class,
            ]);
        }
    }
}
