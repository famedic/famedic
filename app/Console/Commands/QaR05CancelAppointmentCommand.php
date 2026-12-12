<?php

namespace App\Console\Commands;

use App\Actions\Laboratories\CancelLaboratoryAppointmentAction;
use App\Models\LaboratoryAppointment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

class QaR05CancelAppointmentCommand extends Command
{
    protected $signature = 'qa:r05-cancel-appointment
                            {--appointment= : Synthetic appointment ID}
                            {--customer= : Expected customer ID}
                            {--user= : Authorized operator user ID}
                            {--folio= : Active QA folio reference}
                            {--confirm= : Must equal the appointment ID}';

    protected $description = 'Cancel one R05 QA appointment through the audited supported action.';

    public function handle(CancelLaboratoryAppointmentAction $cancel): int
    {
        if (! App::environment('staging')) {
            $this->error('QA_R05_ENVIRONMENT_NOT_ALLOWED');

            return self::FAILURE;
        }

        $appointmentId = (int) $this->option('appointment');
        $customerId = (int) $this->option('customer');
        $userId = (int) $this->option('user');
        $folio = trim((string) $this->option('folio'));

        if ($appointmentId < 1 || $customerId < 1 || $userId < 1 || $folio === '') {
            $this->error('QA_R05_REQUIRED_OPTIONS');

            return self::FAILURE;
        }

        if ((string) $this->option('confirm') !== (string) $appointmentId) {
            $this->error('QA_R05_CONFIRMATION_MISMATCH');

            return self::FAILURE;
        }

        $candidatePath = config('akubica_uat.candidate_metadata_path');
        if (! is_string($candidatePath) || ! is_file($candidatePath)) {
            $this->error('QA_R05_FOLIO_NOT_AVAILABLE');

            return self::FAILURE;
        }

        try {
            $candidate = json_decode((string) file_get_contents($candidatePath), true, 32, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            $this->error('QA_R05_FOLIO_INVALID');

            return self::FAILURE;
        }

        if (! is_array($candidate)) {
            $this->error('QA_R05_FOLIO_INVALID');

            return self::FAILURE;
        }

        $recordFolio = trim((string) ($candidate['folio'] ?? $candidate['authorization_ref'] ?? ''));
        $expiresAt = $candidate['expires_at'] ?? $candidate['end_at'] ?? $candidate['window']['end'] ?? null;
        try {
            $expired = ! is_string($expiresAt) || CarbonImmutable::parse($expiresAt)->isPast();
        } catch (\Throwable) {
            $expired = true;
        }
        if (! in_array($candidate['status'] ?? null, ['verified', 'authorized'], true)
            || $recordFolio !== $folio
            || $expired) {
            $this->error('QA_R05_FOLIO_NOT_ACTIVE');

            return self::FAILURE;
        }

        $appointment = LaboratoryAppointment::query()->find($appointmentId);
        $operator = User::query()->find($userId);

        if (! $appointment || ! $operator) {
            $this->error('QA_R05_RESOURCE_NOT_FOUND');

            return self::FAILURE;
        }

        if ((int) $appointment->customer_id !== $customerId) {
            $this->error('QA_R05_CUSTOMER_MISMATCH');

            return self::FAILURE;
        }

        if ($appointment->laboratory_purchase_id !== null || $appointment->hasPaidLaboratoryPurchase()) {
            $this->error('QA_R05_PURCHASE_LINKED');

            return self::FAILURE;
        }

        $request = Request::create('/qa/r05/cancel', 'POST', [
            'folio' => $folio,
            'operator_id' => $userId,
        ]);
        $request->setUserResolver(static fn (): User => $operator);

        try {
            $cancel->cancelForCustomer($request, $appointment, $customerId, 'qa_command');
        } catch (\Throwable $exception) {
            $this->error('QA_R05_CANCEL_FAILED');

            return self::FAILURE;
        }

        $this->line(json_encode([
            'status' => 'ok',
            'appointment_id' => $appointmentId,
            'customer_id' => $customerId,
            'folio' => $folio,
            'request_channel' => 'qa_command',
        ], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
