<?php

namespace App\Http\Requests\Admin\LaboratoryPurchases;

use Illuminate\Foundation\Http\FormRequest;

class ApplyOriginalPaymentCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('recoverGdaWithOriginalPayment', $this->laboratory_purchase);
    }

    public function rules(): array
    {
        return [];
    }
}
