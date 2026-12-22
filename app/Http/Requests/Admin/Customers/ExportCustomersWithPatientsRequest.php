<?php

namespace App\Http\Requests\Admin\Customers;

use App\Enums\LaboratoryBrand;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExportCustomersWithPatientsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->administrator->hasPermissionTo('customers.manage.export');
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'scope' => ['nullable', 'string', 'in:customers,customers_and_patients'],
            'purchase_status' => ['nullable', 'string', 'in:all,with_purchases,without_purchases'],
            'date_basis' => ['nullable', 'string', 'in:registered,purchased'],
            'period' => ['nullable', 'string', 'in:all,this_month,last_month,last_3_months,last_6_months,this_year,last_year,q1,q2,q3,q4,year_end,back_to_school,custom'],
            'period_year' => ['nullable', 'integer', 'min:2018', 'max:2100'],
            'start_date' => ['nullable', 'date', 'required_if:period,custom'],
            'end_date' => ['nullable', 'date', 'required_if:period,custom', 'after_or_equal:start_date'],
            'type' => ['nullable', 'string', 'in:regular,odessa'],
            'gender' => ['nullable', 'string', 'in:male,female'],
            'medical_attention_status' => ['nullable', 'string', 'in:active,inactive'],
            'referral_status' => ['nullable', 'string', 'in:referred,not_referred'],
            'verification_status' => ['nullable', 'string', 'in:verified,unverified'],
            'age_band' => ['nullable', 'string', 'in:minor,adult_young,adult,senior'],
            'purchase_origin' => ['nullable', 'string', 'in:self,for_patient,patient_own'],
            'brand' => ['nullable', 'string', Rule::in(array_map(fn (LaboratoryBrand $brand) => $brand->value, LaboratoryBrand::cases()))],
        ];
    }

    public function messages(): array
    {
        return [
            'start_date.required_if' => 'Indica la fecha inicial del rango.',
            'end_date.required_if' => 'Indica la fecha final del rango.',
            'end_date.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
        ];
    }
}
