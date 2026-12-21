<?php

namespace App\Http\Controllers;

use App\Http\Requests\Laboratories\SendLaboratoryPurchaseConfirmationEmailRequest;
use App\Models\LaboratoryPurchase;
use App\Notifications\LaboratoryPurchaseCreated;
use Illuminate\Http\JsonResponse;

class LaboratoryPurchaseConfirmationEmailController extends Controller
{
    public function __invoke(
        SendLaboratoryPurchaseConfirmationEmailRequest $request,
        LaboratoryPurchase $laboratoryPurchase,
    ): JsonResponse {
        $user = $request->user();

        if (! $user->email) {
            abort(422, 'Tu cuenta no tiene un correo electrónico para enviar la orden.');
        }

        $user->notify(new LaboratoryPurchaseCreated(
            $laboratoryPurchase,
            attachPdf: true,
            ignoreSuppression: true,
        ));

        return response()->json([
            'sent' => true,
            'email' => $user->email,
        ]);
    }
}
