<?php

namespace App\Http\Requests\Admin\LaboratoryPurchases;

use App\Enums\OriginalPaymentFinancialStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordOriginalPaymentReconciliationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('recoverGdaWithOriginalPayment', $this->laboratory_purchase);
    }

    public function rules(): array
    {
        return [
            'financial_status' => ['required', Rule::enum(OriginalPaymentFinancialStatus::class)],
            'provider_verification_reference' => ['required', 'string', 'min:3', 'max:120'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'gda_absence_verified' => ['accepted'],
            'gda_verification_reference' => ['required', 'string', 'min:3', 'max:120'],
            'gda_verification_reason' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }
}
