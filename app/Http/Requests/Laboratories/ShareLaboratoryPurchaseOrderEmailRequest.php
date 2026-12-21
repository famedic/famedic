<?php

namespace App\Http\Requests\Laboratories;

use Illuminate\Foundation\Http\FormRequest;

class ShareLaboratoryPurchaseOrderEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('createShare', $this->route('laboratory_purchase'));
    }

    protected function prepareForValidation(): void
    {
        $emails = $this->input('emails', $this->input('email'));

        if (is_string($emails)) {
            $emails = preg_split('/[\s,;]+/', $emails) ?: [];
        }

        if (! is_array($emails)) {
            $emails = [];
        }

        $normalized = [];
        foreach ($emails as $email) {
            $value = strtolower(trim((string) $email));
            if ($value !== '') {
                $normalized[] = $value;
            }
        }

        $this->merge([
            'emails' => array_values(array_unique($normalized)),
        ]);
    }

    public function rules(): array
    {
        return [
            'emails' => ['required', 'array', 'min:1', 'max:10'],
            'emails.*' => ['required', 'email', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'emails.required' => 'Agrega al menos un correo electrónico.',
            'emails.min' => 'Agrega al menos un correo electrónico.',
            'emails.max' => 'Puedes enviar la orden a un máximo de 10 correos.',
            'emails.*.email' => 'Revisa que todos los correos sean válidos.',
            'emails.*.required' => 'Revisa que todos los correos sean válidos.',
        ];
    }
}
