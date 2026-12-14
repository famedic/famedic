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
        // Cualquier uso del catálogo salvo CP01/CN01; no se restringe por régimen.
        $cfdiUses = CfdiCatalog::selectableUses();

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

    /**
     * La solicitud de factura necesita la constancia del perfil (se copia a la
     * solicitud). Si falta, respondemos con error de validación en lugar de
     * dejar que CreateInvoiceRequestAction lance una excepción (500).
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->has('tax_profile')) {
                return;
            }

            $profile = $this->user()?->customer?->taxProfiles()->find($this->input('tax_profile'));

            if ($profile && ! $profile->hasAvailableFiscalCertificate()) {
                $validator->errors()->add(
                    'tax_profile',
                    'Este perfil fiscal no tiene su Constancia de Situación Fiscal disponible. Súbela actualizando el perfil para poder solicitar la factura.'
                );
            }
        });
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
}
