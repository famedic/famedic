<?php

namespace App\Http\Controllers\OnlinePharmacy\OnlinePharmacyPurchases;

use App\Actions\CreateInvoiceRequestAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\OnlinePharmacy\OnlinePharmacyPurchases\StoreInvoiceRequestRequest;
use App\Models\OnlinePharmacyPurchase;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class InvoiceRequestController extends Controller
{
    public function __invoke(
        StoreInvoiceRequestRequest $request,
        OnlinePharmacyPurchase $onlinePharmacyPurchase,
        CreateInvoiceRequestAction $action
    ) {
        $taxProfile = $request->user()->customer->taxProfiles()->find($request->tax_profile);

        if (! $taxProfile) {
            Log::warning('Solicitud de factura farmacia: perfil fiscal no encontrado para el customer autenticado.', [
                'user_id' => $request->user()->id,
                'customer_id' => $request->user()->customer->id,
                'online_pharmacy_purchase_id' => $onlinePharmacyPurchase->id,
                'operation' => 'pharmacy_invoice_request',
            ]);

            return redirect()->back()->withErrors(['tax_profile' => 'Perfil fiscal no encontrado.']);
        }

        if ($taxProfile->needsTaxProfileUpdate()) {
            Log::warning('Solicitud de factura farmacia: perfil fiscal requiere actualización.', [
                'user_id' => $request->user()->id,
                'customer_id' => $request->user()->customer->id,
                'online_pharmacy_purchase_id' => $onlinePharmacyPurchase->id,
                'tax_profile_id' => $taxProfile->id,
                'operation' => 'pharmacy_invoice_request',
            ]);

            return redirect()->back()->withErrors([
                'tax_profile' => 'Actualiza la información fiscal de este perfil para que el área de facturación pueda apoyarte con tu solicitud de factura.',
            ]);
        }

        // Snapshot con el cfdi_use elegido. No se actualiza el perfil (sin efecto secundario nuevo).
        try {
            $action($onlinePharmacyPurchase, $taxProfile, $request->validated('cfdi_use'));
        } catch (InvalidArgumentException $e) {
            // Reglas de negocio del action (p. ej. constancia no disponible): error de
            // validación para el formulario, nunca un 500.
            Log::warning('Solicitud de factura rechazada por regla de negocio.', [
                'tax_profile_id' => $taxProfile->id,
                'reason' => $e->getMessage(),
            ]);

            return redirect()->back()->withErrors(['tax_profile' => $e->getMessage()]);
        }

        return redirect()->route('online-pharmacy-purchases.show', [
            'online_pharmacy_purchase' => $onlinePharmacyPurchase,
        ])->flashMessage('Tu solicitud de factura quedó registrada. Te enviaremos la factura por correo en 3 a 5 días hábiles.');
    }
}
