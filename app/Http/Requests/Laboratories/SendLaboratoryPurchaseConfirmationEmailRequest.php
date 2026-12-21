<?php

namespace App\Http\Requests\Laboratories;

use Illuminate\Foundation\Http\FormRequest;

class SendLaboratoryPurchaseConfirmationEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        $purchase = $this->route('laboratory_purchase');

        return $this->user()->can('view', $purchase)
            && $this->user()->customer?->id === $purchase->customer_id
            && ! $purchase->trashed();
    }

    public function rules(): array
    {
        return [];
    }
}
