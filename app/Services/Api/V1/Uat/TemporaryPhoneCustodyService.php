<?php

namespace App\Services\Api\V1\Uat;

use App\Data\Api\V1\Uat\AkubicaUatFixtureContract;
use App\Models\Customer;
use App\Models\User;
use App\Services\Api\V1\Audit\AuditActor;
use App\Services\Api\V1\Audit\AuditEventWriter;
use App\Services\Otp\Registration\MexicoPhoneNormalizer;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class TemporaryPhoneCustodyService
{
    public const NAMESPACE = AkubicaUatFixtureContract::DEDICATED_NAMESPACE;
    public const USER_ID = 12983;
    public const CUSTOMER_ID = 13611;
    public const ORIGINAL_SUFFIX = '0001';

    private const STATE_FILE = 'phone-custody-state.json';
    private const LOCK_KEY = 'akubica:qa-phone-custody:'.self::NAMESPACE;

    public function __construct(
        private readonly MexicoPhoneNormalizer $normalizer,
        private readonly AuditEventWriter $audit,
    ) {}

    /** @return array<string, mixed> */
    public function preflight(
        string $temporaryPhone,
        string $authorizationRef,
        string $release,
        string $sha,
    ): array {
        $this->assertCommonScope($authorizationRef, $release, $sha);
        $temporary = $this->normalize($temporaryPhone);
        $this->assertConfiguredTemporaryPhone($temporary);
        $user = $this->targetUser();
        $original = $this->identity($user);
        $conflicts = $this->conflicts($temporary, self::USER_ID);
        $state = $this->readState();

        return [
            'status' => 'ok',
            'namespace' => self::NAMESPACE,
            'user_id' => self::USER_ID,
            'customer_id' => self::CUSTOMER_ID,
            'authorization_ref' => $authorizationRef,
            'release' => $release,
            'sha' => $sha,
            'original_suffix' => $this->suffix($original->nationalNumber()),
            'original_verified' => $user->phone_verified_at !== null,
            'temporary_suffix' => $this->suffix($temporary->nationalNumber()),
            'temporary_verified_after_apply' => false,
            'conflicting_user_ids' => $conflicts,
            'state' => $state['status'] ?? 'free',
            'can_apply' => $conflicts === [] && ($state === null || ($state['status'] ?? null) === 'restored'),
        ];
    }

    /** @return array<string, mixed> */
    public function apply(
        string $temporaryPhone,
        string $authorizationRef,
        string $release,
        string $sha,
        int $ttlMinutes = 30,
    ): array {
        $this->assertCommonScope($authorizationRef, $release, $sha);
        if ($ttlMinutes < 1 || $ttlMinutes > 60) {
            throw new RuntimeException('TTL_OUT_OF_RANGE');
        }

        return $this->withLock(function () use ($temporaryPhone, $authorizationRef, $release, $sha, $ttlMinutes): array {
            $existing = $this->readState();
            if ($existing !== null && ($existing['status'] ?? null) !== 'restored') {
                throw new RuntimeException('CUSTODY_ALREADY_ACTIVE');
            }

            $temporary = $this->normalize($temporaryPhone);
            $this->assertConfiguredTemporaryPhone($temporary);

            $user = $this->targetUser();
            $original = $this->identity($user);
            if ($this->suffix($original->nationalNumber()) !== self::ORIGINAL_SUFFIX) {
                throw new RuntimeException('ORIGINAL_SUFFIX_MISMATCH');
            }

            $conflicts = $this->conflicts($temporary, self::USER_ID);
            if ($conflicts !== []) {
                throw new RuntimeException('PHONE_CONFLICT');
            }

            $now = now();
            $state = [
                'version' => 1,
                'namespace' => self::NAMESPACE,
                'user_id' => self::USER_ID,
                'customer_id' => self::CUSTOMER_ID,
                'authorization_ref' => $authorizationRef,
                'release' => $release,
                'sha' => $sha,
                'status' => 'preparing',
                'created_at' => $now->toISOString(),
                'expires_at' => $now->copy()->addMinutes($ttlMinutes)->toISOString(),
                'original' => [
                    'phone' => Crypt::encryptString($this->phoneString($user)),
                    'phone_country' => Crypt::encryptString((string) $user->phone_country),
                    'phone_verified_at' => Crypt::encryptString($this->verifiedAt($user) ?? ''),
                ],
                'original_fingerprint' => $this->fingerprint($original, (string) $user->phone_country, $this->verifiedAt($user)),
                'temporary_fingerprint' => $this->fingerprint($temporary, 'MX', null),
                'temporary_suffix' => $this->suffix($temporary->nationalNumber()),
                'events' => [[
                    'action' => 'prepare',
                    'actor' => 'qa-operator',
                    'authorization_ref' => $authorizationRef,
                    'at' => $now->toISOString(),
                ]],
            ];
            $this->writeState($state);

            DB::transaction(function () use ($temporary): void {
                $locked = User::query()->lockForUpdate()->findOrFail(self::USER_ID);
                $current = $this->identity($locked);
                if ($this->suffix($current->nationalNumber()) !== self::ORIGINAL_SUFFIX) {
                    throw new RuntimeException('ORIGINAL_CHANGED_BEFORE_APPLY');
                }
                $locked->phone = $temporary->nationalNumber();
                $locked->phone_country = 'MX';
                $locked->phone_verified_at = null;
                $locked->save();
            });

            $state['status'] = 'active';
            $state['events'][] = [
                'action' => 'apply',
                'actor' => 'qa-operator',
                'authorization_ref' => $authorizationRef,
                'at' => now()->toISOString(),
            ];
            $this->writeState($state);
            $this->audit('qa_phone_custody_applied', 'succeeded', $state);

            return [
                'status' => 'active',
                'namespace' => self::NAMESPACE,
                'user_id' => self::USER_ID,
                'customer_id' => self::CUSTOMER_ID,
                'temporary_suffix' => (string) ($state['temporary_suffix'] ?? ''),
                'phone_verified' => false,
                'expires_at' => $state['expires_at'],
            ];
        });
    }

    /** @return array<string, mixed> */
    public function restore(string $authorizationRef): array
    {
        return $this->withLock(function () use ($authorizationRef): array {
            if (! app()->environment(['staging', 'testing'])) {
                throw new RuntimeException('QA_ONLY');
            }

            $state = $this->readState();
            if ($state === null || ! in_array($state['status'] ?? null, ['preparing', 'active'], true)) {
                throw new RuntimeException('CUSTODY_NOT_ACTIVE');
            }
            if (($state['authorization_ref'] ?? null) !== $authorizationRef) {
                throw new RuntimeException('AUTHORIZATION_REF_MISMATCH');
            }

            $phone = Crypt::decryptString((string) data_get($state, 'original.phone'));
            $country = Crypt::decryptString((string) data_get($state, 'original.phone_country'));
            $verified = Crypt::decryptString((string) data_get($state, 'original.phone_verified_at'));
            $changed = false;
            $conflict = false;

            DB::transaction(function () use ($state, $phone, $country, $verified, &$changed, &$conflict): void {
                $locked = User::query()->lockForUpdate()->findOrFail(self::USER_ID);
                if (! Customer::query()->whereKey(self::CUSTOMER_ID)->where('user_id', self::USER_ID)->exists()) {
                    throw new RuntimeException('TARGET_OWNERSHIP_MISMATCH');
                }

                $current = $this->identity($locked);
                $currentFingerprint = $this->fingerprint($current, (string) $locked->phone_country, $this->verifiedAt($locked));
                if ($currentFingerprint === ($state['original_fingerprint'] ?? null)) {
                    return;
                }

                $temporaryFingerprint = $this->fingerprint($current, (string) $locked->phone_country, null);
                if ($temporaryFingerprint !== ($state['temporary_fingerprint'] ?? null)) {
                    $conflict = true;
                    return;
                }

                $locked->phone = $phone;
                $locked->phone_country = $country;
                $locked->phone_verified_at = $verified === '' ? null : Carbon::parse($verified)->setTimezone(config('app.timezone'));
                $locked->save();
                $changed = true;
            });

            if ($conflict) {
                $state['events'][] = ['action' => 'restore_conflict', 'at' => now()->toISOString()];
                $this->writeState($state);
                $this->audit('qa_phone_custody_restore', 'conflict', $state);
                throw new RuntimeException('RESTORE_CONFLICT');
            }

            return $this->finishRestore($state, true, $changed);
        });
    }

    /** @return array<string, mixed>|null */
    public function state(): ?array
    {
        return $this->readState();
    }

    private function finishRestore(array $state, bool $verified, bool $changed): array
    {
        $state['status'] = 'restored';
        $state['restored_at'] = now()->toISOString();
        $state['events'][] = ['action' => 'restore', 'at' => $state['restored_at'], 'changed' => $changed];
        $this->writeState($state);
        $this->audit('qa_phone_custody_restored', 'succeeded', $state);

        return [
            'status' => 'restored',
            'user_id' => self::USER_ID,
            'customer_id' => self::CUSTOMER_ID,
            'original_suffix' => self::ORIGINAL_SUFFIX,
            'phone_verified_restored' => $verified,
            'changed' => $changed,
        ];
    }

    private function targetUser(): User
    {
        $user = User::query()->find(self::USER_ID);
        if (! $user || ! Customer::query()->whereKey(self::CUSTOMER_ID)->where('user_id', self::USER_ID)->exists()) {
            throw new RuntimeException('TARGET_OWNERSHIP_MISMATCH');
        }

        return $user;
    }

    private function normalize(string $phone): \App\Services\Otp\Registration\PhoneIdentity
    {
        return $this->normalizer->normalize($phone, 'MX');
    }

    private function assertConfiguredTemporaryPhone(\App\Services\Otp\Registration\PhoneIdentity $temporary): void
    {
        $configured = trim((string) config('akubica_uat.phone_custody.temporary_phone'));
        if ($configured === '') throw new RuntimeException('TEMPORARY_PHONE_NOT_CONFIGURED');
        try {
            $expected = $this->normalize($configured);
        } catch (Throwable) {
            throw new RuntimeException('TEMPORARY_PHONE_CONFIG_INVALID');
        }
        if (! $temporary->equals($expected)) throw new RuntimeException('TEMPORARY_PHONE_MISMATCH');
    }

    private function identity(User $user): \App\Services\Otp\Registration\PhoneIdentity
    {
        return $this->normalizer->normalize($this->phoneString($user), (string) ($user->phone_country ?: 'MX'));
    }

    private function phoneString(User $user): string
    {
        if ($user->phone === null) {
            throw new RuntimeException('TARGET_PHONE_MISSING');
        }

        return $user->phone->formatNational();
    }

    private function verifiedAt(User $user): ?string
    {
        if ($user->phone_verified_at === null) return null;
        if ($user->phone_verified_at instanceof Carbon) return $user->phone_verified_at->toISOString();

        return Carbon::parse((string) $user->phone_verified_at)->toISOString();
    }

    /** @return list<int> */
    private function conflicts(\App\Services\Otp\Registration\PhoneIdentity $wanted, int $exceptUserId): array
    {
        $conflicts = [];
        foreach (User::query()->whereNotNull('phone')->cursor() as $user) {
            if ((int) $user->id === $exceptUserId || $user->phone === null) continue;
            try {
                if ($this->identity($user)->equals($wanted)) $conflicts[] = (int) $user->id;
            } catch (Throwable) {
                // Invalid legacy phone data does not become a match.
            }
        }

        return $conflicts;
    }

    private function fingerprint(\App\Services\Otp\Registration\PhoneIdentity $phone, string $country, ?string $verifiedAt): string
    {
        return hash_hmac('sha256', implode('|', [$phone->comparisonKey(), strtoupper($country), $verifiedAt ?? '']), (string) config('app.key'));
    }

    private function suffix(string $national): string
    {
        return substr(preg_replace('/\D+/', '', $national) ?? '', -4);
    }

    /** @return array<string, mixed>|null */
    private function readState(): ?array
    {
        $path = AkubicaUatFixtureContract::storagePath(self::STATE_FILE, self::NAMESPACE);
        if (! Storage::disk('local')->exists($path)) return null;
        $state = json_decode((string) Storage::disk('local')->get($path), true, 512, JSON_THROW_ON_ERROR);
        return is_array($state) ? $state : null;
    }

    /** @param array<string, mixed> $state */
    private function writeState(array $state): void
    {
        $path = AkubicaUatFixtureContract::storagePath(self::STATE_FILE, self::NAMESPACE);
        $temporary = $path.'.tmp.'.bin2hex(random_bytes(6));
        Storage::disk('local')->put($temporary, json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        Storage::disk('local')->move($temporary, $path);
    }

    private function withLock(\Closure $operation): mixed
    {
        /** @var Lock $lock */
        $lock = Cache::lock(self::LOCK_KEY, 30);
        if (! $lock->get()) throw new RuntimeException('CUSTODY_LOCKED');
        try {
            return $operation();
        } finally {
            $lock->release();
        }
    }

    private function assertCommonScope(string $authorizationRef, string $release, string $sha): void
    {
        if (! app()->environment(['staging', 'testing'])) throw new RuntimeException('QA_ONLY');
        if ($authorizationRef === '') throw new RuntimeException('AUTHORIZATION_REF_REQUIRED');
        $expected = $this->expectedReleaseIdentity();
        if ($release === '' || $sha === '' || $release !== $expected['release'] || ! hash_equals(strtolower($expected['sha']), strtolower($sha))) {
            throw new RuntimeException('RELEASE_SHA_MISMATCH');
        }
    }

    /** @return array{release:string,sha:string} */
    private function expectedReleaseIdentity(): array
    {
        $configuredRelease = trim((string) config('akubica_uat.phone_custody.expected_release'));
        $configuredSha = trim((string) config('akubica_uat.phone_custody.expected_sha'));
        if ($configuredRelease !== '' || $configuredSha !== '') {
            if ($configuredRelease === '' || ! preg_match('/\A[0-9a-f]{40}\z/i', $configuredSha)) {
                throw new RuntimeException('RELEASE_SHA_MISMATCH');
            }

            return ['release' => $configuredRelease, 'sha' => strtolower($configuredSha)];
        }

        $metadataPath = trim((string) config('akubica_uat.phone_custody.release_metadata_path'));
        if ($metadataPath === '' || ! File::exists($metadataPath)) {
            throw new RuntimeException('RELEASE_SHA_MISMATCH');
        }
        $decoded = json_decode((string) File::get($metadataPath), true);
        if (! is_array($decoded)) throw new RuntimeException('RELEASE_SHA_MISMATCH');
        $release = trim((string) ($decoded['release'] ?? ''));
        $sha = trim((string) ($decoded['sha'] ?? $decoded['active_sha'] ?? $decoded['commit'] ?? ''));
        if ($release === '' || ! preg_match('/\A[0-9a-f]{40}\z/i', $sha)) {
            throw new RuntimeException('RELEASE_SHA_MISMATCH');
        }

        return ['release' => $release, 'sha' => strtolower($sha)];
    }

    /** @param array<string, mixed> $state */
    private function audit(string $event, string $outcome, array $state): void
    {
        $this->audit->write([
            'event_name' => $event,
            'outcome' => $outcome,
            'actor' => new AuditActor(AuditActor::TYPE_SYSTEM, 'qa-phone-custody'),
            'resource_type' => 'qa_phone_custody',
            'resource_key' => 'user-'.self::USER_ID,
            'metadata' => [
                'namespace' => self::NAMESPACE,
                'authorization_ref' => $state['authorization_ref'] ?? null,
                'release' => $state['release'] ?? null,
                'sha' => $state['sha'] ?? null,
                'temporary_suffix' => (string) ($state['temporary_suffix'] ?? ''),
                'original_suffix' => self::ORIGINAL_SUFFIX,
            ],
        ]);
    }
}
