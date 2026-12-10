<?php

namespace App\Console\Commands;

use App\Data\Api\V1\Uat\AkubicaUatFixtureContract;
use App\Models\Customer;
use App\Models\LaboratoryPurchase;
use App\Models\LaboratoryPurchaseItem;
use App\Models\LaboratoryTest;
use App\Models\RegularAccount;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;

final class MaterializeAkubicaBrayanExternalFixtureCommand extends Command
{
    protected $signature = 'akubica:qa-brayan-external-fixture
        {--namespace= : Exact isolated namespace}
        {--dry-run : Validate without writes}
        {--apply : Create one synthetic user, customer and order}
        {--with-product : Add one idempotent synthetic product line to the order}
        {--product-test-id= : Active OLAB laboratory_test_id for --with-product}
        {--reset : Remove only the recorded fixture}
        {--reset-product : Remove only the recorded product line}
        {--confirm= : Exact namespace confirmation for apply/reset}
        {--approval-ref= : Approval reference for the fixture ledger}';

    protected $description = 'QA-only single-user fixture for the external Brayan integration.';

    public function handle(): int
    {
        $namespace = (string) ($this->option('namespace') ?: AkubicaUatFixtureContract::BRAYAN_EXTERNAL_NAMESPACE);
        $mode = collect(['dry-run' => $this->option('dry-run'), 'apply' => $this->option('apply'), 'reset' => $this->option('reset'), 'reset-product' => $this->option('reset-product')])->filter()->keys();

        if (app()->environment() !== 'testing' && app()->environment() !== 'staging') {
            return $this->failCode('BRAYAN_EXTERNAL_ENVIRONMENT_NOT_ALLOWED');
        }
        if ($namespace !== AkubicaUatFixtureContract::BRAYAN_EXTERNAL_NAMESPACE) {
            return $this->failCode('BRAYAN_EXTERNAL_NAMESPACE_NOT_ALLOWED');
        }
        if ($mode->count() !== 1) {
            return $this->failCode('BRAYAN_EXTERNAL_MODE_REQUIRED');
        }
        if ($mode->first() !== 'dry-run') {
            if (trim((string) $this->option('approval-ref')) === '') {
                return $this->failCode('BRAYAN_EXTERNAL_APPROVAL_REF_REQUIRED');
            }
            if ($this->option('confirm') !== $namespace) {
                return $this->failCode('BRAYAN_EXTERNAL_CONFIRM_REQUIRED');
            }
        }

        return match ($mode->first()) {
            'dry-run' => $this->dryRun($namespace),
            'apply' => $this->apply($namespace),
            'reset' => $this->reset($namespace),
            'reset-product' => $this->resetProduct($namespace),
        };
    }

    private function dryRun(string $namespace): int
    {
        if ($this->option('with-product') && ! $this->validProductTest()) {
            return $this->failCode('BRAYAN_EXTERNAL_PRODUCT_TEST_INVALID');
        }
        $validation = $this->validateFixture($namespace);
        if (isset($validation['error'])) {
            return $this->failCode($validation['error']);
        }
        $collisions = $validation['collisions'];

        return $this->json([
            'status' => 'ok',
            'action' => 'dry-run',
            'namespace' => $namespace,
            'would_create' => array_values(array_merge(
                ['user', 'regular_account', 'customer', 'laboratory_purchase'],
                $this->option('with-product') ? ['laboratory_purchase_item'] : [],
            )),
            'collisions' => $collisions,
            'safe_to_apply' => ! in_array(true, $collisions, true),
            'identity_configured' => true,
        ]);
    }

    private function apply(string $namespace): int
    {
        $identity = $this->identity();
        if ($identity['email'] === '' || $identity['phone'] === '') {
            return $this->failCode('BRAYAN_EXTERNAL_IDENTITY_NOT_CONFIGURED');
        }
        $productTest = $this->option('with-product') ? $this->validProductTest() : null;
        if ($this->option('with-product') && ! $productTest) {
            return $this->failCode('BRAYAN_EXTERNAL_PRODUCT_TEST_INVALID');
        }
        if ($this->option('with-product') && Storage::disk('local')->exists($this->statePath($namespace))) {
            return $this->addProductToRecordedFixture($namespace, $productTest);
        }
        $validation = $this->validateFixture($namespace);
        if (isset($validation['error'])) {
            return $this->failCode($validation['error']);
        }
        if (in_array(true, $validation['collisions'], true)) {
            return $this->failCode('BRAYAN_EXTERNAL_COLLISION');
        }

        $statePath = $this->statePath($namespace);

        try {
            $state = DB::transaction(function () use ($identity, $namespace, $productTest): array {
                $user = User::query()->create([
                    'name' => 'Brayan QA Synthetic',
                    'paternal_lastname' => 'EXTERNAL',
                    'maternal_lastname' => 'QA',
                    'email' => $identity['email'],
                    'phone' => $identity['phone'],
                    'phone_country' => $identity['country'],
                    'birth_date' => '1990-01-01',
                    'gender' => 1,
                ]);
                $account = RegularAccount::query()->create([]);
                $customer = Customer::query()->create([
                    'user_id' => $user->id,
                    'customerable_type' => RegularAccount::class,
                    'customerable_id' => $account->id,
                    'medical_attention_identifier' => strtoupper($namespace).'-CUSTOMER',
                ]);
                $order = LaboratoryPurchase::query()->create([
                    'customer_id' => $customer->id,
                    'brand' => 'olab',
                    'gda_order_id' => $this->orderKey($namespace),
                    'name' => '[UAT] BRAYAN',
                    'paternal_lastname' => 'SYNTHETIC',
                    'maternal_lastname' => 'QA',
                    'phone' => $identity['phone'],
                    'phone_country' => $identity['country'],
                    'birth_date' => '1990-01-01',
                    'gender' => 1,
                    'street' => 'UAT',
                    'number' => '1',
                    'neighborhood' => 'QA',
                    'state' => 'Nuevo Leon',
                    'city' => 'Monterrey',
                    'zipcode' => '64000',
                    'total_cents' => 0,
                ]);

                $item = null;
                if ($productTest) {
                    $item = LaboratoryPurchaseItem::query()->firstOrCreate(
                        [
                            'laboratory_purchase_id' => $order->id,
                            'laboratory_test_id' => $productTest->id,
                        ],
                        [
                            'gda_id' => $productTest->gda_id,
                            'name' => $productTest->name ?: 'QA synthetic product',
                            'indications' => 'QA synthetic product',
                            'price_cents' => 0,
                        ],
                    );
                }

                $state = [
                    'namespace' => $namespace,
                    'approval_ref' => $this->option('approval-ref'),
                    'ids' => array_filter([
                        'user' => $user->id,
                        'regular_account' => $account->id,
                        'customer' => $customer->id,
                        'order' => $order->id,
                        'item' => $item?->id,
                    ], static fn ($id) => $id !== null),
                    'order_key' => $order->gda_order_id,
                ];

                if (! Storage::disk('local')->put($this->statePath($namespace), json_encode($state, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT))) {
                    throw new \RuntimeException('BRAYAN_EXTERNAL_LEDGER_WRITE_FAILED');
                }

                return $state;
            });
        } catch (\Throwable $e) {
            try {
                if (Storage::disk('local')->exists($statePath)) {
                    Storage::disk('local')->delete($statePath);
                }
            } catch (\Throwable) {
                // Preserve a recoverable ledger if cleanup of a partial write fails.
            }

            return $this->failCode('BRAYAN_EXTERNAL_APPLY_FAILED');
        }

        return $this->json(['status' => 'ok', 'action' => 'apply', 'namespace' => $namespace, 'state_path' => $statePath, 'ids' => $state['ids'], 'order_key' => $state['order_key']]);
    }

    private function reset(string $namespace): int
    {
        $path = $this->statePath($namespace);
        if (! Storage::disk('local')->exists($path)) {
            return $this->json(['status' => 'empty', 'action' => 'reset', 'namespace' => $namespace]);
        }
        $state = json_decode(Storage::disk('local')->get($path), true, 512, JSON_THROW_ON_ERROR);
        if (($state['namespace'] ?? null) !== $namespace || ($state['approval_ref'] ?? null) !== $this->option('approval-ref')) {
            return $this->failCode('BRAYAN_EXTERNAL_STATE_MISMATCH');
        }
        $ids = $state['ids'];
        DB::transaction(function () use ($ids): void {
            PersonalAccessToken::query()->where('tokenable_type', User::class)->where('tokenable_id', $ids['user'])->delete();
            if (isset($ids['item'])) {
                LaboratoryPurchaseItem::query()->where('laboratory_purchase_id', $ids['order'])->whereKey($ids['item'])->withTrashed()->forceDelete();
            }
            LaboratoryPurchase::query()->withTrashed()->whereKey($ids['order'])->forceDelete();
            Customer::query()->withTrashed()->whereKey($ids['customer'])->forceDelete();
            RegularAccount::query()->withTrashed()->whereKey($ids['regular_account'])->forceDelete();
            User::query()->whereKey($ids['user'])->delete();
        });
        Storage::disk('local')->delete($path);

        return $this->json(['status' => 'ok', 'action' => 'reset', 'namespace' => $namespace, 'removed_ids' => $ids]);
    }

    private function addProductToRecordedFixture(string $namespace, LaboratoryTest $productTest): int
    {
        $path = $this->statePath($namespace);
        $state = json_decode(Storage::disk('local')->get($path), true, 512, JSON_THROW_ON_ERROR);
        if (($state['namespace'] ?? null) !== $namespace || ($state['approval_ref'] ?? null) !== $this->option('approval-ref')) {
            return $this->failCode('BRAYAN_EXTERNAL_STATE_MISMATCH');
        }

        $ids = $state['ids'] ?? [];
        $order = LaboratoryPurchase::query()->withTrashed()->find((int) ($ids['order'] ?? 0));
        $customer = Customer::query()->withTrashed()->find((int) ($ids['customer'] ?? 0));
        if (! $order || ! $customer || (int) $order->customer_id !== (int) $customer->id
            || (int) ($customer->user_id ?? 0) !== (int) ($ids['user'] ?? 0)) {
            return $this->failCode('BRAYAN_EXTERNAL_LEDGER_ATTRIBUTION_INVALID');
        }

        try {
            $state = DB::transaction(function () use ($state, $order, $productTest, $path): array {
                $item = LaboratoryPurchaseItem::query()->withTrashed()
                    ->where('laboratory_purchase_id', $order->id)
                    ->where('laboratory_test_id', $productTest->id)
                    ->first();
                if ($item?->trashed()) {
                    $item->restore();
                }
                $item ??= LaboratoryPurchaseItem::query()->create([
                    'laboratory_purchase_id' => $order->id,
                    'laboratory_test_id' => $productTest->id,
                    'gda_id' => $productTest->gda_id,
                    'name' => $productTest->name ?: 'QA synthetic product',
                    'indications' => 'QA synthetic product',
                    'price_cents' => 0,
                ]);
                $state['ids']['item'] = $item->id;
                if (! Storage::disk('local')->put($path, json_encode($state, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT))) {
                    throw new \RuntimeException('BRAYAN_EXTERNAL_LEDGER_WRITE_FAILED');
                }

                return $state;
            });
        } catch (\Throwable) {
            return $this->failCode('BRAYAN_EXTERNAL_PRODUCT_APPLY_FAILED');
        }

        return $this->json(['status' => 'ok', 'action' => 'product-apply', 'namespace' => $namespace, 'ids' => $state['ids']]);
    }

    private function resetProduct(string $namespace): int
    {
        $path = $this->statePath($namespace);
        if (! Storage::disk('local')->exists($path)) {
            return $this->json(['status' => 'empty', 'action' => 'reset-product', 'namespace' => $namespace]);
        }
        $state = json_decode(Storage::disk('local')->get($path), true, 512, JSON_THROW_ON_ERROR);
        if (($state['namespace'] ?? null) !== $namespace || ($state['approval_ref'] ?? null) !== $this->option('approval-ref')) {
            return $this->failCode('BRAYAN_EXTERNAL_STATE_MISMATCH');
        }
        if (! isset($state['ids']['item'])) {
            return $this->json(['status' => 'empty', 'action' => 'reset-product', 'namespace' => $namespace]);
        }

        try {
            $state = DB::transaction(function () use ($state, $path): array {
                LaboratoryPurchaseItem::query()->withTrashed()
                    ->where('laboratory_purchase_id', $state['ids']['order'])
                    ->whereKey($state['ids']['item'])
                    ->forceDelete();
                unset($state['ids']['item']);
                if (! Storage::disk('local')->put($path, json_encode($state, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT))) {
                    throw new \RuntimeException('BRAYAN_EXTERNAL_LEDGER_WRITE_FAILED');
                }

                return $state;
            });
        } catch (\Throwable) {
            return $this->failCode('BRAYAN_EXTERNAL_PRODUCT_RESET_FAILED');
        }

        return $this->json(['status' => 'ok', 'action' => 'reset-product', 'namespace' => $namespace, 'ids' => $state['ids']]);
    }

    private function identity(): array
    {
        return [
            'email' => mb_strtolower(trim((string) config('akubica_uat.brayan_external_identity.email'))),
            'phone' => preg_replace('/\D+/', '', (string) config('akubica_uat.brayan_external_identity.phone')) ?: '',
            'country' => strtoupper(trim((string) config('akubica_uat.brayan_external_identity.country', 'MX'))),
        ];
    }

    private function validateFixture(string $namespace): array
    {
        $identity = $this->identity();
        if ($identity['email'] === '' || $identity['phone'] === '') {
            return ['error' => 'BRAYAN_EXTERNAL_IDENTITY_NOT_CONFIGURED'];
        }

        return [
            'collisions' => [
                'email' => User::query()->where('email', $identity['email'])->exists(),
                'phone' => User::query()->where('phone', $identity['phone'])->exists(),
                'order' => LaboratoryPurchase::query()->withTrashed()->where('gda_order_id', $this->orderKey($namespace))->exists(),
                'ledger' => Storage::disk('local')->exists($this->statePath($namespace)),
            ],
        ];
    }

    private function validProductTest(): ?LaboratoryTest
    {
        $id = (int) $this->option('product-test-id');
        if ($id < 1) {
            return null;
        }

        return LaboratoryTest::query()
            ->whereKey($id)
            ->where('brand', 'olab')
            ->whereNull('deleted_at')
            ->whereNotNull('gda_id')
            ->first();
    }

    private function orderKey(string $namespace): string
    {
        return strtoupper($namespace).'-OWN';
    }

    private function statePath(string $namespace): string
    {
        return AkubicaUatFixtureContract::storagePath('brayan-external-state.json', $namespace);
    }

    private function json(array $payload): int
    {
        $this->line(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        return self::SUCCESS;
    }

    private function failCode(string $code): int
    {
        $this->line(json_encode(['status' => 'error', 'error_code' => $code], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        return self::FAILURE;
    }
}
