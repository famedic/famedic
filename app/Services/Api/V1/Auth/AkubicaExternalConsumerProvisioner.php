<?php

namespace App\Services\Api\V1\Auth;

use App\Contracts\Api\V1\Auth\ConsumerCredentialCustodian;
use App\Models\ApiConsumer;
use App\Models\ApiConsumerChannel;
use App\Models\ApiConsumerCredential;
use App\Models\ApiConsumerDelegation;
use App\Models\ApiConsumerTokenBinding;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\PersonalAccessToken;

/** QA-only administrative workflow; never returns a plaintext credential. */
final class AkubicaExternalConsumerProvisioner
{
    public function __construct(private readonly ConsumerCredentialCustodian $custodian) {}

    /** @return array{consumer_id:int,channel_id:int,delegation_id:int,binding_id:int,credential_id:int} */
    public function provision(User $operator, User $qaUser, PersonalAccessToken $qaPat, string $approvalRef, Carbon $expiresAt): array
    {
        return $this->provisionInternal($operator, $qaUser, $qaPat, $approvalRef, $expiresAt, false);
    }

    /** Manual QA delivery path. Plaintext is returned only to the authenticated panel response. */
    public function provisionForManualDelivery(User $operator, User $qaUser, PersonalAccessToken $qaPat, string $approvalRef, Carbon $expiresAt): array
    {
        return $this->provisionInternal($operator, $qaUser, $qaPat, $approvalRef, $expiresAt, true);
    }

    public function revokeManualDelivery(User $operator, int $credentialId, string $approvalRef): void
    {
        Gate::forUser($operator)->authorize('manageApiConsumerRegistry');
        if (! preg_match('/\A[A-Za-z0-9_-]{8,128}\z/D', $approvalRef)) {
            throw new \DomainException('EXTERNAL_CONSUMER_APPROVAL_INVALID');
        }

        DB::transaction(function () use ($operator, $credentialId, $approvalRef): void {
            $credential = ApiConsumerCredential::query()->lockForUpdate()->findOrFail($credentialId);
            $consumer = ApiConsumer::query()->findOrFail($credential->consumer_id);
            if ($consumer->kind !== ConsumerRegistryWriter::AKUBICA_KIND) {
                throw new \DomainException('EXTERNAL_CONSUMER_KIND_INVALID');
            }
            $binding = $credential->qa_binding_id
                ? ApiConsumerTokenBinding::query()->whereKey($credential->qa_binding_id)->first()
                : null;
            if (! $binding && $credential->qa_personal_access_token_id) {
                $binding = ApiConsumerTokenBinding::query()
                    ->where('consumer_id', $credential->consumer_id)
                    ->where('channel_id', $credential->channel_id)
                    ->where('personal_access_token_id', $credential->qa_personal_access_token_id)
                    ->first();
            }
            if ($binding && ((int) $binding->consumer_id !== (int) $credential->consumer_id || (int) $binding->channel_id !== (int) $credential->channel_id)) {
                $binding = null;
            }
            if (! $binding) {
                throw new \DomainException('EXTERNAL_CONSUMER_QA_BINDING_NOT_FOUND');
            }
            $delegation = ApiConsumerDelegation::query()->findOrFail($binding->delegation_id);
            $channel = ApiConsumerChannel::query()->findOrFail($credential->channel_id);
            $lifecycle = app(ConsumerLifecycle::class);
            foreach ([$binding, $credential, $delegation, $channel, $consumer] as $record) {
                if ($record->enabled && ! $record->revoked_at) {
                    $lifecycle->transition($operator, $record, false, $approvalRef);
                }
            }
        });
    }

    private function provisionInternal(User $operator, User $qaUser, PersonalAccessToken $qaPat, string $approvalRef, Carbon $expiresAt, bool $manual): array
    {
        Gate::forUser($operator)->authorize('manageApiConsumerRegistry');
        if (! app()->environment((array) config('akubica_uat.allowed_environments', ['testing', 'staging']))) {
            throw new \DomainException('EXTERNAL_CONSUMER_ENVIRONMENT_NOT_ALLOWED');
        }
        if (! preg_match('/\A[A-Za-z0-9_-]{8,128}\z/D', $approvalRef)) {
            throw new \DomainException('EXTERNAL_CONSUMER_APPROVAL_INVALID');
        }
        if (! $expiresAt->isFuture() || ! $qaPat->tokenable instanceof User || (int) $qaPat->tokenable_id !== (int) $qaUser->id
            || ($qaPat->expires_at && $qaPat->expires_at->lt($expiresAt))
            || ! is_array($qaPat->abilities)) {
            throw new \DomainException('EXTERNAL_CONSUMER_QA_TOKEN_INVALID');
        }
        $caps = ConsumerRegistryWriter::AKUBICA_ALLOWED_CAPABILITIES;
        if (array_diff($caps, $qaPat->abilities) !== []) {
            throw new \DomainException('EXTERNAL_CONSUMER_QA_TOKEN_CAPABILITY_MISSING');
        }

        return DB::transaction(function () use ($operator, $qaUser, $qaPat, $approvalRef, $expiresAt, $caps, $manual): array {
            if (app(\App\Models\ApiConsumer::class)::query()
                ->where('kind', ConsumerRegistryWriter::AKUBICA_KIND)
                ->where('enabled', true)
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->exists()) {
                throw new \DomainException('EXTERNAL_CONSUMER_ALREADY_ACTIVE');
            }
            $registry = app(ConsumerRegistryWriter::class);
            $lifecycle = app(ConsumerLifecycle::class);
            $consumer = $registry->register($operator, ConsumerRegistryWriter::AKUBICA_KIND, $caps, $expiresAt);
            $consumer->refresh();
            $expiresAt = Carbon::parse($consumer->expires_at);
            $channel = $registry->channel($operator, $consumer, $expiresAt);
            $lifecycle->transition($operator, $consumer, true, $approvalRef);
            $lifecycle->transition($operator, $channel, true, $approvalRef);
            $delegation = $registry->delegate($operator, $channel, $qaUser, $caps, $expiresAt);
            $lifecycle->transition($operator, $delegation, true, $approvalRef);
            $issued = app(ConsumerMachineCredentialIssuer::class)->issue($operator, $channel, $expiresAt);
            $binding = app(ConsumerTokenBindingWriter::class)->bind($operator, $qaPat, $delegation, $caps, $expiresAt);
            $lifecycle->transition($operator, $binding, true, $approvalRef);
            $issued['credential']->forceFill(['qa_personal_access_token_id' => $qaPat->id, 'qa_binding_id' => $binding->id])->save();

            if ($manual) {
                $issued['credential']->forceFill(['manual_revealed_at' => now()])->save();
            } else {
                // The custodian is the only component allowed to receive plaintext.
                $this->custodian->store('akubica:qa:external', $issued['token']->plainTextToken, [
                    'approval_ref' => $approvalRef,
                    'expires_at' => $expiresAt->toIso8601String(),
                    'consumer_id' => $consumer->id,
                    'channel_id' => $channel->id,
                ]);
            }

            $result = [
                'consumer_id' => (int) $consumer->id,
                'channel_id' => (int) $channel->id,
                'delegation_id' => (int) $delegation->id,
                'binding_id' => (int) $binding->id,
                'credential_id' => (int) $issued['credential']->id,
            ];
            if ($manual) {
                $result['plaintext'] = $issued['token']->plainTextToken;
            }
            return $result;
        });
    }
}
