<?php

namespace App\Actions\Laboratories;

use App\Models\LaboratoryAppointment;
use App\Services\Api\V1\Audit\AppointmentConciergeAuditRecorder;
use App\Services\Api\V1\Audit\AuditOutcome;
use App\Support\Api\V1\LaboratoryAppointmentSupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CancelLaboratoryAppointmentAction
{
    public function __construct(
        private readonly AppointmentConciergeAuditRecorder $appointmentAudit,
        private readonly LaboratoryAppointmentSupport $appointmentSupport,
    ) {}

    public function __invoke(
        Request $request,
        LaboratoryAppointment $appointment,
        string $requestChannel = AppointmentConciergeAuditRecorder::REQUEST_CHANNEL_FIRST_PARTY_WEB,
    ): void {
        $this->cancelForCustomer(
            $request,
            $appointment,
            (int) $request->user()->customer->id,
            $requestChannel,
        );
    }

    public function cancelForCustomer(
        Request $request,
        LaboratoryAppointment $appointment,
        int $expectedCustomerId,
        string $requestChannel,
    ): void {
        abort_unless(
            (int) $appointment->customer_id === $expectedCustomerId,
            404,
        );

        abort_if($appointment->hasPaidLaboratoryPurchase(), 409);

        $previousState = $this->appointmentSupport->resolveStatus($appointment);
        $appointmentRowId = (int) $appointment->id;
        $brand = $appointment->brand->value;

        DB::transaction(function () use ($appointment, $request, $requestChannel, $appointmentRowId, $brand, $previousState): void {
            $appointment->delete();

            $this->appointmentAudit->recordAppointmentCancelled(
                request: $request,
                outcome: AuditOutcome::SUCCEEDED,
                httpStatus: 302,
                resourceKey: (string) $appointmentRowId,
                laboratoryBrand: $brand,
                appointmentRowId: $appointmentRowId,
                previousState: $previousState,
                requestChannel: $requestChannel,
            );
        });
    }
}
