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
use Illuminate\Support\Facades\Storage;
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

    /** Bootstrap path for the dedicated Brayan fixture when no QA PAT exists yet. */
    public function provisionBrayanBootstrap(User $operator, User $qaUser, string $approvalRef, Carbon $expiresAt): array
    {
        Gate::forUser($operator)->authorize('manageApiConsumerRegistry');
        $this->assertBrayanBootstrapContext($qaUser, $approvalRef, $expiresAt);

        return DB::transaction(function () use ($operator, $qaUser, $approvalRef, $expiresAt): array {
            if (PersonalAccessToken::query()
                ->where('tokenable_type', User::class)
                ->where('tokenable_id', $qaUser->id)
                ->where(function ($query): void {
                    $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                })
                ->exists()) {
                throw new \DomainException('EXTERNAL_CONSUMER_QA_PAT_ALREADY_EXISTS');
            }

            $caps = ConsumerRegistryWriter::AKUBICA_ALLOWED_CAPABILITIES;
            $issuedPat = $qaUser->createToken('akubica-qa-brayan', $caps, $expiresAt);
            try {
                $machine = $this->provisionForManualDelivery($operator, $qaUser, $issuedPat->accessToken, $approvalRef, $expiresAt);
                ApiConsumerCredential::query()->whereKey($machine['credential_id'])->update(['qa_pat_created_by_bootstrap' => true]);
            } catch (\Throwable $exception) {
                $issuedPat->accessToken->delete();
                throw $exception;
            }

            return [
                'qa_pat_id' => (int) $issuedPat->accessToken->id,
                'qa_pat_expires_at' => $issuedPat->accessToken->expires_at?->toIso8601String(),
                'qa_pat_plaintext' => $issuedPat->plainTextToken,
                'machine' => $machine,
            ];
        });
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
            if ($credential->qa_pat_created_by_bootstrap && $credential->qa_personal_access_token_id) {
                PersonalAccessToken::query()->whereKey($credential->qa_personal_access_token_id)->delete();
            }
        });
    }

    private function assertBrayanBootstrapContext(User $qaUser, string $approvalRef, Carbon $expiresAt): void
    {
        if (! app()->environment((array) config('akubika_uat.allowed_environments', ['testing', 'staging']))) {
            throw new \DomainException('EXTERNAL_CONSUMER_ENVIRONMENT_NOT_ALLOWED');
        }
        if (! preg_match('/\A[A-Za-z0-9_-]{8,128}\z/D', $approvalRef)) {
            throw new \DomainException('EXTERNAL_CONSUMER_APPROVAL_INVALID');
        }
        if (! $expiresAt->isFuture()) {
            throw new \DomainException('EXTERNAL_CONSUMER_EXPIRY_INVALID');
        }

        $path = \App\Data\Api\V1\Uat\AkubicaUatFixtureContract::storagePath(
            'brayan-external-state.json',
            \App\Data\Api\V1\Uat\AkubicaUatFixtureContract::BRAYAN_EXTERNAL_NAMESPACE,
        );
        if (! Storage::disk('local')->exists($path)) {
            throw new \DomainException('EXTERNAL_CONSUMER_BRAYAN_LEDGER_REQUIRED');
        }
        $state = json_decode(Storage::disk('local')->get($path), true, 512, JSON_THROW_ON_ERROR);
        $ids = $state['ids'] ?? [];
        if (($state['namespace'] ?? null) !== \App\Data\Api\V1\Uat\AkubicaUatFixtureContract::BRAYAN_EXTERNAL_NAMESPACE
            || ($state['approval_ref'] ?? null) !== $approvalRef
            || (int) ($ids['user'] ?? 0) !== (int) $qaUser->id) {
            throw new \DomainException('EXTERNAL_CONSUMER_BRAYAN_LEDGER_USER_MISMATCH');
        }

        $customer = \App\Models\Customer::query()->find((int) ($ids['customer'] ?? 0));
        $order = \App\Models\LaboratoryPurchase::query()->find((int) ($ids['order'] ?? 0));
        if (! $customer || (int) $customer->user_id !== (int) $qaUser->id
            || ! $order || (int) $order->customer_id !== (int) $customer->id) {
            throw new \DomainException('EXTERNAL_CONSUMER_BRAYAN_LEDGER_ATTRIBUTION_INVALID');
        }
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
            $issued['credential']->forceFill([
                'qa_personal_access_token_id' => $qaPat->id,
                'qa_binding_id' => $binding->id,
                'qa_pat_created_by_bootstrap' => false,
            ])->save();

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
