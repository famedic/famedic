<?php

namespace App\Services\Api\V1\Auth;

use App\Contracts\Api\V1\Auth\ConsumerCredentialCustodian;
use App\Models\ApiConsumerChannel;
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

        return DB::transaction(function () use ($operator, $qaUser, $qaPat, $approvalRef, $expiresAt, $caps): array {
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

            // The custodian is the only component allowed to receive plaintext.
            $this->custodian->store('akubica:qa:external', $issued['token']->plainTextToken, [
                'approval_ref' => $approvalRef,
                'expires_at' => $expiresAt->toIso8601String(),
                'consumer_id' => $consumer->id,
                'channel_id' => $channel->id,
            ]);

            return [
                'consumer_id' => (int) $consumer->id,
                'channel_id' => (int) $channel->id,
                'delegation_id' => (int) $delegation->id,
                'binding_id' => (int) $binding->id,
                'credential_id' => (int) $issued['credential']->id,
            ];
        });
    }
}
