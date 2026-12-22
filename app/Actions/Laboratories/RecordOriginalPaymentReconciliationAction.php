<?php

namespace App\Actions\Laboratories;

use App\Enums\OriginalPaymentFinancialStatus;
use App\Exceptions\RecoverGdaLaboratoryPurchaseException;
use App\Models\LaboratoryOriginalPaymentReconciliation;
use App\Models\LaboratoryPurchase;
use App\Models\User;
use App\Services\Laboratory\OriginalPaymentRecoveryEligibility;
use Illuminate\Support\Facades\DB;

class RecordOriginalPaymentReconciliationAction
{
    public function __construct(
        private OriginalPaymentRecoveryEligibility $eligibility,
    ) {}

    /**
     * @param  array{
     *     financial_status: string,
     *     provider_verification_reference: string,
     *     reason: string,
     *     gda_absence_verified: bool,
     *     gda_verification_reference: string,
     *     gda_verification_reason: string
     * }  $payload
     */
    public function __invoke(LaboratoryPurchase $purchase, User $actor, array $payload): LaboratoryOriginalPaymentReconciliation
    {
        if (! $this->eligibility->schemaReady()) {
            throw new RecoverGdaLaboratoryPurchaseException('Falta aplicar la migración de conciliación del pago original en este entorno.');
        }

        $transaction = $this->eligibility->originalTransaction($purchase);
        if ($transaction === null) {
            throw new RecoverGdaLaboratoryPurchaseException('No hay una transacción original asociada.');
        }

        $status = OriginalPaymentFinancialStatus::tryFrom($payload['financial_status']);
        if ($status === null) {
            throw new RecoverGdaLaboratoryPurchaseException('El estado financiero conciliado no es válido.');
        }

        if (! $payload['gda_absence_verified'] || blank($payload['gda_verification_reference'])) {
            throw new RecoverGdaLaboratoryPurchaseException('La verificación de inexistencia de pedido GDA requiere una referencia de evidencia.');
        }

        return DB::transaction(function () use ($purchase, $transaction, $actor, $payload, $status) {
            return LaboratoryOriginalPaymentReconciliation::query()->create([
                'laboratory_purchase_id' => $purchase->id,
                'transaction_id' => $transaction->id,
                'administrator_user_id' => $actor->id,
                'financial_status' => $status,
                'provider' => $transaction->gateway ?: $transaction->payment_method,
                'provider_verification_reference' => $payload['provider_verification_reference'],
                'reason' => $payload['reason'],
                'transaction_snapshot' => $this->eligibility->transactionSnapshot($transaction),
                'historical_refund_response' => $this->eligibility->sanitizedRefundResponse($transaction),
                'gda_absence_verified' => true,
                'gda_verification_reference' => $payload['gda_verification_reference'],
                'gda_verification_reason' => $payload['gda_verification_reason'],
                'reconciled_at' => now(),
            ]);
        });
    }
}
