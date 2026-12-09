<?php

namespace App\Console\Commands;

use App\Data\Api\V1\Uat\AkubicaUatFixtureContract;
use App\Models\Api\V1\AkubicaUatFixtureManifest;
use App\Models\LaboratoryCartItem;
use App\Models\MedicalServiceCartItem;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Inventory bridge for functional-window-2 cleanup.
 *
 * It runs beside the Laravel release, reads the active manifest and MySQL,
 * and obtains the deployed SHA from release metadata/current. Dynamic HTTP
 * resources are registered in a private, namespace-scoped ledger only after
 * ownership and purpose have been verified; application rows are never
 * adopted from another namespace.
 */
final class FunctionalWindow2InventoryCommand extends Command
{
    protected $signature = 'functional-window2:inventory';
    protected $description = 'Verify dedicated functional-window-2 resource ownership (read-only)';

    private const NAMESPACE = AkubicaUatFixtureContract::DEDICATED_NAMESPACE;
    private string $activeNamespace = self::NAMESPACE;
    private const PURPOSES = [
        'B06b' => 'B06b',
        'B20' => 'B20',
        'B21' => 'B21',
        'cart-item-created-by-B06b' => 'B06b',
        'cart-item-created-by-B20' => 'B20',
        'cart-item-created-by-B21' => 'B21',
        'cart-item-created-by-B12' => 'B12',
        'cart-item-created-by-A4-continuity' => 'A4',
    ];
    private const OWNERS = ['customer-dedicated', 'customer:primary', 'customer:membership_regular', 'customer:membership_none'];

    public function handle(): int
    {
        $inputStream = $this->input->getStream() ?: STDIN;
        if ($this->isTty($inputStream)) {
            return $this->failSafe('INVENTORY_INPUT_REQUIRES_PIPE');
        }

        try {
            $input = json_decode((string) stream_get_contents($inputStream), true, 32, JSON_THROW_ON_ERROR);
            if (! is_array($input) || ! in_array($input['action'] ?? null, ['identity', 'verify', 'register', 'unregister'], true)) {
                return $this->failSafe('REQUEST_INVALID');
            }
            if (($input['action'] ?? null) === 'identity') {
                $release = $this->releaseIdentity();

                return $this->json([
                    'status' => 'verified',
                    'release' => $release['release'],
                    'active_sha' => $release['sha'],
                ]);
            }
            $namespace = (string) ($input['namespace'] ?? self::NAMESPACE);
            if (! in_array($namespace, [self::NAMESPACE, AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE, AkubicaUatFixtureContract::ISOLATED_NAMESPACE], true)) {
                return $this->failSafe('NAMESPACE_NOT_ALLOWED');
            }
            $this->activeNamespace = $namespace;
            $resourceId = filter_var($input['resource_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($resourceId === false) {
                return $this->failSafe('RESOURCE_ID_INVALID');
            }
            $purpose = $input['purpose'] ?? null;
            $owner = $input['owner'] ?? null;
            $expectedSha = $input['expected_sha'] ?? null;
            if (! is_string($purpose) || ! is_string($owner) || ! is_string($expectedSha)) {
                return $this->failSafe('PROVENANCE_REQUIRED');
            }
            if (! in_array($owner, self::OWNERS, true)) {
                return $this->failSafe('OWNER_NOT_ALLOWED');
            }

            $release = $this->releaseIdentity();
            if (! hash_equals(strtolower($release['sha']), strtolower($expectedSha))) {
                return $this->failSafe('RELEASE_SHA_MISMATCH');
            }
            if (($input['action'] ?? null) === 'register') {
                $this->registerResource((int) $resourceId, $purpose, $owner, (string) ($input['source_case'] ?? ''), $input);
                return $this->json(['status' => 'registered', 'namespace' => $this->activeNamespace, 'resource_id' => (int) $resourceId, 'purpose' => $purpose, 'owner' => $owner]);
            }
            if (($input['action'] ?? null) === 'unregister') {
                $this->verifyLedger((int) $resourceId, $purpose, $owner);
                $this->assertResourceGone((int) $resourceId, $purpose);
                $this->removeLedger((int) $resourceId);
                return $this->json(['status' => 'unregistered', 'namespace' => $this->activeNamespace, 'resource_id' => (int) $resourceId]);
            }
            $this->verifyResource((int) $resourceId, $purpose, $owner, $input);

            return $this->json([
                'status' => 'verified',
                'namespace' => $this->activeNamespace,
                'resource_id' => (int) $resourceId,
                'purpose' => $purpose,
                'owner' => $owner,
            ]);
        } catch (\DomainException $exception) {
            return $this->failSafe($exception->getMessage());
        } catch (\Throwable) {
            return $this->failSafe('INVENTORY_VERIFICATION_FAILED');
        }
    }

    private function verifyResource(int $resourceId, string $purpose, string $owner, array $input = []): void
    {
        $scenario = $this->scenarioFromPurpose($purpose);
        $manifest = AkubicaUatFixtureManifest::query()
            ->where('namespace', $this->activeNamespace)
            ->where('status', AkubicaUatFixtureContract::STATUS_ACTIVE)
            ->first();
        if ($manifest === null) {
            throw new \DomainException('MANIFEST_NOT_ACTIVE');
        }
        if ($manifest->expires_at !== null && $manifest->expires_at->isPast()) {
            throw new \DomainException('MANIFEST_EXPIRED');
        }

        $ids = (array) Arr::get((array) $manifest->metadata, 'ids', []);
        $primaryCustomerId = (int) Arr::get($ids, 'customers.primary', 0);
        $temporaryPurpose = str_starts_with($purpose, 'cart-item-created-by-');
        if ($scenario === 'B12') {
            $this->verifyMembershipResource($resourceId, $purpose, $owner, $manifest, $input);
            return;
        }
        if ($scenario === 'A4') {
            $this->verifyA4ContinuityResource($resourceId, $purpose, $owner, $manifest);
            return;
        }
        $ownerCustomerId = $temporaryPurpose ? $this->customerIdForOwner($owner, $ids) : $primaryCustomerId;
        $testIds = array_map('intval', array_values((array) Arr::get($ids, 'tests', [])));
        if ($primaryCustomerId < 1 || $testIds === []) {
            throw new \DomainException('MANIFEST_INVENTORY_INCOMPLETE');
        }

        $item = LaboratoryCartItem::query()->with('laboratoryTest')->find($resourceId);
        if ($item === null) {
            throw new \DomainException('RESOURCE_NOT_FOUND');
        }
        if ((int) $item->customer_id !== $ownerCustomerId) {
            throw new \DomainException('RESOURCE_OWNER_MISMATCH');
        }
        if (! $temporaryPurpose && ! in_array((int) $item->laboratory_test_id, $testIds, true)) {
            throw new \DomainException('RESOURCE_NAMESPACE_MISMATCH');
        }
        $brand = $item->laboratoryTest?->brand;
        $brandValue = $brand instanceof \BackedEnum ? $brand->value : $brand;
        if ($item->laboratoryTest === null || $brandValue !== 'olab') {
            throw new \DomainException('RESOURCE_TYPE_MISMATCH');
        }
        if ($scenario === null) {
            throw new \DomainException('RESOURCE_PURPOSE_MISMATCH');
        }
        if ($temporaryPurpose) {
            $this->verifyLedger($resourceId, $purpose, $owner);
            $prefix = 'RC2-PRICE-FIX-'.$this->activeNamespace.'-';
            if (! str_starts_with((string) $item->laboratoryTest->gda_id, $prefix)) {
                throw new \DomainException('RESOURCE_NOT_WINDOW_CREATED');
            }
        }
    }

    private function scenarioFromPurpose(string $purpose): ?string
    {
        return self::PURPOSES[$purpose] ?? null;
    }

    private function ledgerPath(): string
    {
        return AkubicaUatFixtureContract::storagePath('window2-inventory.json', $this->activeNamespace);
    }

    private function readLedger(): array
    {
        $path = $this->ledgerPath();
        if (! Storage::disk('local')->exists($path)) return [];
        $value = json_decode((string) Storage::disk('local')->get($path), true, 512, JSON_THROW_ON_ERROR);
        return is_array($value) && isset($value['namespace'], $value['resources']) && $value['namespace'] === $this->activeNamespace
            ? (array) $value['resources'] : throw new \DomainException('INVENTORY_LEDGER_INVALID');
    }

    private function writeLedger(array $resources): void
    {
        $disk = Storage::disk('local');
        $path = $this->ledgerPath();
        $temporary = $path.'.tmp.'.bin2hex(random_bytes(6));
        $disk->put($temporary, json_encode(['namespace' => $this->activeNamespace, 'resources' => $resources], JSON_THROW_ON_ERROR));
        $disk->move($temporary, $path);
    }

    private function registerResource(int $resourceId, string $purpose, string $owner, string $sourceCase, array $input): void
    {
        if (! in_array($purpose, ['cart-item-created-by-B06b', 'cart-item-created-by-B20', 'cart-item-created-by-B21', 'cart-item-created-by-B12', 'cart-item-created-by-A4-continuity'], true)) throw new \DomainException('RESOURCE_PURPOSE_NOT_REGISTERABLE');
        $expectedSourceCase = $purpose === 'cart-item-created-by-A4-continuity'
            ? 'A4'
            : substr($purpose, strlen('cart-item-created-by-'));
        if ($sourceCase !== $expectedSourceCase) throw new \DomainException('RESOURCE_SOURCE_MISMATCH');
        if ($sourceCase === 'B12') {
            $manifest = AkubicaUatFixtureManifest::query()->where('namespace', $this->activeNamespace)->where('status', AkubicaUatFixtureContract::STATUS_ACTIVE)->first();
            if ($manifest === null) throw new \DomainException('MANIFEST_NOT_ACTIVE');
            $this->verifyMembershipResource($resourceId, $purpose, $owner, $manifest, $input, true);
        } elseif ($sourceCase === 'A4') {
            $manifest = AkubicaUatFixtureManifest::query()->where('namespace', $this->activeNamespace)->where('status', AkubicaUatFixtureContract::STATUS_ACTIVE)->first();
            if ($manifest === null) throw new \DomainException('MANIFEST_NOT_ACTIVE');
            $this->verifyA4ContinuityResource($resourceId, $purpose, $owner, $manifest, true);
        } else {
            $this->verifyTemporaryResource($resourceId, $owner);
        }
        $resources = $this->readLedger();
        $key = (string) $resourceId;
        if (isset($resources[$key]) && $resources[$key] !== ['purpose' => $purpose, 'owner' => $owner]) throw new \DomainException('RESOURCE_LEDGER_COLLISION');
        $resources[$key] = ['purpose' => $purpose, 'owner' => $owner];
        $this->writeLedger($resources);
    }

    private function verifyLedger(int $resourceId, string $purpose, string $owner): void
    {
        $record = $this->readLedger()[(string) $resourceId] ?? null;
        if ($record !== ['purpose' => $purpose, 'owner' => $owner]) throw new \DomainException('RESOURCE_PROVENANCE_UNCONFIRMED');
    }

    private function removeLedger(int $resourceId): void
    {
        $resources = $this->readLedger();
        unset($resources[(string) $resourceId]);
        if ($resources === []) {
            Storage::disk('local')->delete($this->ledgerPath());
            return;
        }
        $this->writeLedger($resources);
    }

    private function assertResourceGone(int $resourceId, string $purpose): void
    {
        $item = $this->scenarioFromPurpose($purpose) === 'B12'
            ? MedicalServiceCartItem::query()->find($resourceId)
            : LaboratoryCartItem::withTrashed()->find($resourceId);
        if ($item !== null && $item->deleted_at === null) throw new \DomainException('RESOURCE_STILL_PRESENT');
    }

    private function verifyMembershipResource(int $resourceId, string $purpose, string $owner, AkubicaUatFixtureManifest $manifest, array $input, bool $forRegistration = false): void
    {
        if ($purpose !== 'cart-item-created-by-B12' || $owner !== 'customer:membership_none') throw new \DomainException('RESOURCE_PURPOSE_OWNER_MISMATCH');
        foreach (['resource_type' => 'medical_service_cart_item', 'service_line' => 'medical_services', 'customer_role' => 'membership_none', 'item_type' => MedicalServiceCartItem::ITEM_TYPE_MEMBERSHIP, 'membership_plan_code' => MedicalServiceCartItem::BASIC_ANNUAL_PLAN] as $key => $expected) {
            if (($input[$key] ?? null) !== $expected) throw new \DomainException('RESOURCE_SPEC_MISMATCH');
        }
        $customerId = (int) Arr::get((array) $manifest->metadata, 'ids.customers.membership_none', 0);
        $item = MedicalServiceCartItem::query()->with('cart')->find($resourceId);
        if ($customerId < 1 || $item === null || (int) $item->cart?->customer_id !== $customerId) throw new \DomainException('RESOURCE_OWNER_MISMATCH');
        if ($item->cart?->service_line !== 'medical_services' || $item->cart?->status !== 'active' || $item->item_type !== MedicalServiceCartItem::ITEM_TYPE_MEMBERSHIP || $item->membership_plan_code !== MedicalServiceCartItem::BASIC_ANNUAL_PLAN) throw new \DomainException('RESOURCE_TYPE_MISMATCH');
        if ($item->created_at === null || $manifest->created_at === null || $item->created_at->lte($manifest->created_at)) throw new \DomainException('RESOURCE_NOT_WINDOW_CREATED');
        if ($forRegistration && (int) Arr::get((array) $manifest->metadata, 'ids.medical_cart_items.'.$resourceId, 0) === $resourceId) throw new \DomainException('RESOURCE_BASE_ID_REJECTED');
    }

    private function verifyTemporaryResource(int $resourceId, string $owner): void
    {
        $manifest = AkubicaUatFixtureManifest::query()->where('namespace', $this->activeNamespace)->where('status', AkubicaUatFixtureContract::STATUS_ACTIVE)->first();
        $primaryCustomerId = (int) Arr::get((array) ($manifest?->metadata ?? []), 'ids.customers.primary', 0);
        $item = LaboratoryCartItem::query()->with('laboratoryTest')->find($resourceId);
        $ownerCustomerId = $this->customerIdForOwner($owner, (array) ($manifest?->metadata['ids'] ?? []));
        if (! $manifest || $ownerCustomerId < 1 || ! $item || (int) $item->customer_id !== $ownerCustomerId || ! $item->laboratoryTest || ! str_starts_with((string) $item->laboratoryTest->gda_id, 'RC2-PRICE-FIX-'.$this->activeNamespace.'-')) throw new \DomainException('RESOURCE_NOT_WINDOW_CREATED');
    }

    private function verifyA4ContinuityResource(int $resourceId, string $purpose, string $owner, AkubicaUatFixtureManifest $manifest, bool $forRegistration = false): void
    {
        if ($purpose !== 'cart-item-created-by-A4-continuity' || $owner !== 'customer:membership_none') {
            throw new \DomainException('RESOURCE_PURPOSE_OWNER_MISMATCH');
        }
        $customerId = (int) Arr::get((array) $manifest->metadata, 'ids.customers.membership_none', 0);
        $item = LaboratoryCartItem::query()->with('laboratoryTest')->find($resourceId);
        if ($customerId < 1 || $item === null || (int) $item->customer_id !== $customerId) {
            throw new \DomainException('RESOURCE_OWNER_MISMATCH');
        }
        $brand = $item->laboratoryTest?->brand;
        $brandValue = $brand instanceof \BackedEnum ? $brand->value : $brand;
        if ($brandValue !== 'olab' || ! str_starts_with((string) $item->laboratoryTest?->gda_id, 'RC2-A4-CONTINUITY-'.$this->activeNamespace.'-')) {
            throw new \DomainException('RESOURCE_TYPE_MISMATCH');
        }
        if ($item->created_at === null || $manifest->created_at === null || $item->created_at->lte($manifest->created_at)) {
            throw new \DomainException('RESOURCE_NOT_WINDOW_CREATED');
        }
        if (! $forRegistration) {
            $this->verifyLedger($resourceId, $purpose, $owner);
        }
        if ($forRegistration && in_array((int) $resourceId, array_map('intval', (array) Arr::get((array) $manifest->metadata, 'ids.cart_items', [])), true)) {
            throw new \DomainException('RESOURCE_BASE_ID_REJECTED');
        }
    }

    private function customerIdForOwner(string $owner, array $ids): int
    {
        if ($owner === 'customer-dedicated' || $owner === 'customer:primary') return (int) Arr::get($ids, 'customers.primary', 0);
        if (str_starts_with($owner, 'customer:')) return (int) Arr::get($ids, 'customers.'.substr($owner, strlen('customer:')), 0);
        return 0;
    }

    /** @return array{sha:string,release:string} */
    private function releaseIdentity(): array
    {
        $metadataPath = config('akubica_uat.release_metadata_path') ?: base_path('REVISION');
        $candidates = [$metadataPath, base_path('release.json'), base_path('REVISION')];
        foreach (array_values(array_unique(array_filter($candidates))) as $candidate) {
            if (! File::exists($candidate)) {
                continue;
            }
            $raw = trim((string) File::get($candidate));
            $decoded = json_decode($raw, true);
            $sha = is_array($decoded)
                ? ($decoded['active_sha'] ?? $decoded['sha'] ?? $decoded['commit'] ?? null)
                : $raw;
            if (is_string($sha) && preg_match('/^[0-9a-f]{40}$/i', $sha)) {
                $release = is_array($decoded) && is_string($decoded['release'] ?? null)
                    ? $decoded['release']
                    : basename(dirname($candidate));

                return ['sha' => $sha, 'release' => $release];
            }
        }

        throw new \DomainException('RELEASE_METADATA_UNAVAILABLE');
    }

    private function isTty($stream): bool
    {
        return function_exists('posix_isatty') && @posix_isatty($stream);
    }

    private function json(array $payload): int
    {
        $this->line((string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }

    private function failSafe(string $code): int
    {
        $this->line((string) json_encode(['error' => $code], JSON_THROW_ON_ERROR));

        return self::FAILURE;
    }
}
