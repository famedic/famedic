<?php

namespace App\Models;

use App\Enums\OriginalPaymentRecoveryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LaboratoryOriginalPaymentRecovery extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => OriginalPaymentRecoveryStatus::class,
            'previous_purchase_state' => 'array',
            'previous_transaction_state' => 'array',
            'gda_result_summary' => 'array',
            'posterior_state' => 'array',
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

    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(LaboratoryOriginalPaymentReconciliation::class, 'reconciliation_id');
    }
}
