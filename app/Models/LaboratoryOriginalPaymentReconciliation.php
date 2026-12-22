<?php

namespace App\Models;

use App\Enums\OriginalPaymentFinancialStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LaboratoryOriginalPaymentReconciliation extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'financial_status' => OriginalPaymentFinancialStatus::class,
            'transaction_snapshot' => 'array',
            'historical_refund_response' => 'array',
            'correction_snapshot' => 'array',
            'gda_absence_verified' => 'boolean',
            'reconciled_at' => 'datetime',
            'correction_applied_at' => 'datetime',
        ];
    }

    public function laboratoryPurchase(): BelongsTo
    {
        return $this->belongsTo(LaboratoryPurchase::class);
    }

    public function administratorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'administrator_user_id');
    }

    public function correctionAppliedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'correction_applied_by');
    }
}
