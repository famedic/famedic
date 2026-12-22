<?php

namespace App\Actions\Laboratories;

use App\Enums\OriginalPaymentFinancialStatus;
use App\Exceptions\RecoverGdaLaboratoryPurchaseException;
use App\Models\LaboratoryPurchase;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Laboratory\OriginalPaymentRecoveryEligibility;
use Illuminate\Support\Facades\DB;

class ApplyOriginalPaymentCorrectionAction
{
    public function __construct(
        private OriginalPaymentRecoveryEligibility $eligibility,
    ) {}

    public function __invoke(LaboratoryPurchase $purchase, User $actor): void
    {
        if (! $this->eligibility->schemaReady()) {
            throw new RecoverGdaLaboratoryPurchaseException('Falta aplicar la migración de conciliación del pago original en este entorno.');
        }

        $reconciliation = $this->eligibility->latestReconciliation($purchase);
        if ($reconciliation === null) {
            throw new RecoverGdaLaboratoryPurchaseException('Primero debe registrarse la conciliación del pago original.');
        }

        if ($reconciliation->financial_status !== OriginalPaymentFinancialStatus::ConfirmedApplied) {
            throw new RecoverGdaLaboratoryPurchaseException('La corrección financiera solo aplica cuando el pago original está acreditado como vigente.');
        }

        if ($reconciliation->correction_applied_at !== null) {
            return;
        }

        $transaction = Transaction::withTrashed()->find($reconciliation->transaction_id);
        if ($transaction === null) {
            throw new RecoverGdaLaboratoryPurchaseException('No se encontró la transacción original.');
        }

        DB::transaction(function () use ($purchase, $transaction, $reconciliation, $actor) {
            $before = $this->eligibility->transactionSnapshot($transaction);

            if ($transaction->trashed()) {
                $transaction->restore();
            }

            $transaction->refresh();
            $transaction->forceFill([
                'refunded_at' => null,
                'gateway_status' => $this->restoredGatewayStatus($transaction),
            ])->save();

            $reconciliation->forceFill([
                'correction_applied_at' => now(),
                'correction_applied_by' => $actor->id,
                'correction_snapshot' => [
                    'before' => $before,
                    'after' => $this->eligibility->transactionSnapshot($transaction->fresh()),
                    'gateway_response_preserved' => true,
                ],
            ])->save();
        });
    }

    private function restoredGatewayStatus(Transaction $transaction): ?string
    {
        $current = strtolower((string) $transaction->gateway_status);
        if ($current !== 'refunded') {
            return $transaction->gateway_status;
        }

        if (strtolower((string) $transaction->payment_status) === 'completed') {
            return 'completed';
        }

        return 'completed';
    }
}
