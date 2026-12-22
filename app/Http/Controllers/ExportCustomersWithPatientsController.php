<?php

namespace App\Http\Controllers;

use App\Http\Requests\Admin\Customers\ExportCustomersWithPatientsRequest;
use App\Jobs\ProcessCustomersWithPatientsSpreadsheetExport;

class ExportCustomersWithPatientsController extends Controller
{
    public function __invoke(ExportCustomersWithPatientsRequest $request)
    {
        $filters = collect($request->only(
            'search',
            'scope',
            'purchase_status',
            'date_basis',
            'period',
            'period_year',
            'start_date',
            'end_date',
            'type',
            'gender',
            'medical_attention_status',
            'referral_status',
            'verification_status',
            'age_band',
            'purchase_origin',
            'brand',
        ))->reject(fn ($value) => $value === null || $value === '')->all();

        dispatch(new ProcessCustomersWithPatientsSpreadsheetExport($request->user(), $filters));

        return back()->flashMessage('Tu reporte de clientes y sus pacientes se está generando, te llegará por correo en unos minutos.');
    }
}
