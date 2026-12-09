<?php

namespace App\Http\Requests\OnlinePharmacy\OnlinePharmacyPurchases;

use Illuminate\Foundation\Http\FormRequest;
use App\Support\TaxProfiles\CfdiCatalog;
use Illuminate\Validation\Rule;

class StoreInvoiceRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->online_pharmacy_purchase);
    }

    public function rules(): array
    {
        $customerId = $this->user()->customer->id;
        $cfdiUses = array_keys(config('taxregimes.uses', []));

        return [
            'tax_profile' => [
                'required',
                Rule::exists('tax_profiles', 'id')->where(fn ($query) => $query
                    ->where('customer_id', $customerId)
                    ->whereNull('deleted_at')),
            ],
            'cfdi_use' => ['required', 'string', Rule::in($cfdiUses)],
        ];
    }

    public function messages(): array
    {
        return [
            'tax_profile.required' => 'Debes seleccionar un perfil fiscal.',
            'tax_profile.exists' => 'El perfil fiscal seleccionado no es válido.',
            'cfdi_use.required' => 'El uso de CFDI es obligatorio.',
            'cfdi_use.in' => 'El uso de CFDI seleccionado no es válido.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->hasAny(['tax_profile', 'cfdi_use'])) {
                return;
            }

            $profile = $this->user()?->customer?->taxProfiles()->find($this->input('tax_profile'));

            if ($profile && ! CfdiCatalog::isUseAllowedForRegime((string) $this->input('cfdi_use'), (string) $profile->tax_regime)) {
                $validator->errors()->add('cfdi_use', 'Este uso de CFDI no aplica para el régimen fiscal del perfil seleccionado.');
            }
        });
    }
}
