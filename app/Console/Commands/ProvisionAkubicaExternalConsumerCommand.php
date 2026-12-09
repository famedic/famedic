<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Api\V1\Auth\AkubicaExternalConsumerProvisioner;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

final class ProvisionAkubicaExternalConsumerCommand extends Command
{
    protected $signature = 'akubica:external-consumer
        {--operator-id= : QA administrator with api-consumers.manage}
        {--qa-user-id= : Authorized QA user that owns the Bearer PAT}
        {--qa-pat-id= : Existing QA PAT id; its value is never read or printed}
        {--approval-ref= : Administrative approval reference}
        {--expires-at= : ISO-8601 expiry within the approved QA window}
        {--dry-run : Validate without writes, credential issuance or custody}
        {--apply : Provision and custody the credential}';

    public function handle(AkubicaExternalConsumerProvisioner $provisioner): int
    {
        if (! app()->environment((array) config('akubica_uat.allowed_environments', ['testing', 'staging']))) {
            return $this->failCode('EXTERNAL_CONSUMER_ENVIRONMENT_NOT_ALLOWED');
        }
        if ((bool) $this->option('dry-run') === (bool) $this->option('apply')) {
            return $this->failCode('EXTERNAL_CONSUMER_MODE_REQUIRED');
        }
        $operator = User::query()->find((int) $this->option('operator-id'));
        $qaUser = User::query()->find((int) $this->option('qa-user-id'));
        $qaPat = PersonalAccessToken::query()->find((int) $this->option('qa-pat-id'));
        $approval = (string) $this->option('approval-ref');
        try {
            $expires = Carbon::parse((string) $this->option('expires-at'));
            if (! $operator || ! $qaUser || ! $qaPat || $approval === '') {
                return $this->failCode('EXTERNAL_CONSUMER_INPUT_INVALID');
            }
            if ($this->option('dry-run')) {
                if (! $operator->can('manageApiConsumerRegistry')) {
                    return $this->failCode('EXTERNAL_CONSUMER_OPERATOR_UNAUTHORIZED');
                }
                if (! $qaPat->tokenable instanceof User || (int) $qaPat->tokenable_id !== (int) $qaUser->id) {
                    return $this->failCode('EXTERNAL_CONSUMER_QA_TOKEN_INVALID');
                }
                return $this->json(['status' => 'ok', 'action' => 'dry-run', 'consumer_kind' => 'akubica', 'capabilities' => ['api:operation:api:v1:orders:products']]);
            }
            $result = $provisioner->provision($operator, $qaUser, $qaPat, $approval, $expires);
            return $this->json(['status' => 'ok', 'action' => 'apply', 'consumer_kind' => 'akubica'] + $result);
        } catch (\Throwable $exception) {
            $code = $exception instanceof \DomainException ? $exception->getMessage() : 'EXTERNAL_CONSUMER_PROVISION_FAILED';
            return $this->failCode($code);
        }
    }

    private function json(array $payload): int
    {
        $this->line(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        return self::SUCCESS;
    }

    private function failCode(string $code): int
    {
        return $this->json(['status' => 'error', 'error_code' => $code]);
    }
}
