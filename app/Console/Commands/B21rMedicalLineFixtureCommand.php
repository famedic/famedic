<?php

namespace App\Console\Commands;

use App\Data\Api\V1\Uat\AkubicaUatFixtureContract;
use App\Models\Api\V1\AkubicaUatFixtureManifest;
use App\Models\MedicalServiceCart;
use App\Models\MedicalServiceCartItem;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

/**
 * QA-only fixture for B21r. It creates one pre-existing medical line for the
 * membership_regular customer and records exact ownership in the manifest.
 * It never adopts or deletes an unregistered cart or line.
 */
class B21rMedicalLineFixtureCommand extends Command
{
    protected $signature = 'akubica:b21r-medical-line
                            {--namespace= : Dedicated QA namespace}
                            {--dry-run : Validate the fixture without writing}
                            {--apply : Create the pre-existing medical line}
                            {--reset : Remove only the ledger-owned line and run-created cart}
                            {--confirm= : Exact confirmation for apply/reset}';

    protected $description = 'Prepara y limpia la línea médica preexistente de B21r (QA únicamente).';

    private const CONFIRM = 'b21r-medical-line-preexisting';

    public function handle(): int
    {
        if (! app()->environment((array) config('akubica_uat.allowed_environments', ['testing', 'staging']))) {
            return $this->emit('error', ['error_code' => 'B21R_ENVIRONMENT_NOT_ALLOWED']);
        }

        $namespace = (string) ($this->option('namespace') ?: AkubicaUatFixtureContract::DEDICATED_NAMESPACE);
        if (! in_array($namespace, [
            AkubicaUatFixtureContract::DEDICATED_NAMESPACE,
            AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE,
        ], true)) {
            return $this->emit('error', ['error_code' => 'B21R_NAMESPACE_NOT_ALLOWED']);
        }

        $manifest = AkubicaUatFixtureManifest::query()->where('namespace', $namespace)->first();
        if ($manifest === null || $manifest->status !== AkubicaUatFixtureContract::STATUS_ACTIVE) {
            return $this->emit('error', ['error_code' => 'B21R_MANIFEST_NOT_ACTIVE']);
        }

        $mode = $this->option('apply') ? 'apply' : ($this->option('reset') ? 'reset' : 'dry-run');
        if ($this->option('apply') && $this->option('reset')) {
            return $this->emit('error', ['error_code' => 'B21R_INVALID_OPTION_COMBINATION']);
        }
        if ($mode !== 'dry-run' && (string) $this->option('confirm') !== self::CONFIRM) {
            return $this->emit('error', ['error_code' => 'B21R_CONFIRMATION_MISMATCH']);
        }

        $customerId = (int) Arr::get($manifest->metadata, 'ids.customers.membership_regular', 0);
        if ($customerId < 1) {
            return $this->emit('error', ['error_code' => 'B21R_REGULAR_CUSTOMER_MISSING']);
        }

        $ledger = (array) Arr::get($manifest->metadata, 'b21r_medical_line', []);
        if ($mode === 'dry-run') {
            $cart = MedicalServiceCart::query()->active()->where('customer_id', $customerId)->first();

            return $this->emit('ok', [
                'mode' => 'dry-run',
                'namespace' => $namespace,
                'customer_id' => $customerId,
                'existing_cart_id' => $cart?->id,
                'existing_cart_items' => $cart?->items()->count() ?? 0,
                'ledger_status' => $ledger['status'] ?? 'absent',
                'safe_to_apply' => $cart === null || $cart->items()->count() === 0,
            ]);
        }

        return $mode === 'apply'
            ? $this->apply($manifest, $customerId, $namespace)
            : $this->reset($manifest, $ledger, $namespace);
    }

    private function apply(AkubicaUatFixtureManifest $manifest, int $customerId, string $namespace): int
    {
        $existing = (array) Arr::get($manifest->metadata, 'b21r_medical_line', []);
        if (($existing['status'] ?? null) === 'active') {
            return $this->emit('error', ['error_code' => 'B21R_LEDGER_ALREADY_ACTIVE']);
        }

        $result = DB::transaction(function () use ($manifest, $customerId, $namespace): array {
            $cart = MedicalServiceCart::query()->active()->where('customer_id', $customerId)->first();
            if ($cart !== null && $cart->items()->exists()) {
                throw new \RuntimeException('B21R_CART_NOT_EMPTY');
            }
            $cartCreatedByRun = $cart === null;
            $cartInitialState = $cart?->only([
                'id', 'customer_id', 'service_line', 'status', 'subtotal_cents',
                'discount_cents', 'credit_applied_cents', 'total_cents',
            ]);
            $cart ??= MedicalServiceCart::query()->create([
                'customer_id' => $customerId,
                'service_line' => MedicalServiceCart::SERVICE_LINE,
                'status' => MedicalServiceCart::STATUS_ACTIVE,
                'subtotal_cents' => 0,
                'discount_cents' => 0,
                'credit_applied_cents' => 0,
                'total_cents' => 0,
            ]);

            $item = MedicalServiceCartItem::query()->create([
                'cart_id' => $cart->id,
                'item_type' => MedicalServiceCartItem::ITEM_TYPE_MEMBERSHIP,
                'membership_plan_code' => MedicalServiceCartItem::BASIC_ANNUAL_PLAN,
                'name' => 'Plan Básico',
                'quantity' => 1,
                'unit_price_cents' => 30000,
                'subtotal_cents' => 30000,
                'requires_appointment' => false,
            ]);

            $metadata = $manifest->metadata ?? [];
            $metadata['b21r_medical_line'] = [
                'status' => 'active',
                'namespace' => $namespace,
                'customer_id' => $customerId,
                'cart_id' => (int) $cart->id,
                'cart_created_by_run' => $cartCreatedByRun,
                'cart_reused' => ! $cartCreatedByRun,
                'cart_initial_state' => $cartInitialState,
                'medical_item_id' => (int) $item->id,
                'initial_state' => $item->only(['id', 'cart_id', 'item_type', 'membership_plan_code', 'name', 'quantity', 'unit_price_cents', 'subtotal_cents', 'requires_appointment']),
            ];
            $manifest->forceFill(['metadata' => $metadata])->save();

            return [
                'cart_id' => (int) $cart->id,
                'medical_item_id' => (int) $item->id,
                'cart_created_by_run' => $cartCreatedByRun,
            ];
        });

        return $this->emit('ok', ['mode' => 'apply', 'fixture' => $result]);
    }

    private function reset(AkubicaUatFixtureManifest $manifest, array $ledger, string $namespace): int
    {
        if (($ledger['status'] ?? null) !== 'active') {
            return $this->emit('ok', ['mode' => 'reset', 'status' => 'empty']);
        }

        try {
            if (($ledger['namespace'] ?? null) !== $namespace) {
                return $this->emit('error', ['error_code' => 'B21R_LEDGER_NAMESPACE_MISMATCH']);
            }

            $result = DB::transaction(function () use ($manifest, $ledger): array {
                $item = MedicalServiceCartItem::query()->find((int) ($ledger['medical_item_id'] ?? 0));
                $cart = MedicalServiceCart::query()->find((int) ($ledger['cart_id'] ?? 0));
                $initial = (array) ($ledger['initial_state'] ?? []);

                if ($item === null || $cart === null || (int) $cart->customer_id !== (int) ($ledger['customer_id'] ?? 0) || (int) $item->cart_id !== (int) $cart->id) {
                    throw new \RuntimeException('B21R_LEDGER_OWNERSHIP_MISMATCH');
                }
                if ($item->only(array_keys($initial)) !== $initial) {
                    throw new \RuntimeException('B21R_MEDICAL_LINE_CHANGED');
                }
                if ($cart->items()->whereKeyNot($item->id)->exists()) {
                    throw new \RuntimeException('B21R_CART_HAS_UNOWNED_ITEMS');
                }

                $item->delete();
                $cartCreatedByRun = (bool) ($ledger['cart_created_by_run'] ?? false);
                if (! $cartCreatedByRun) {
                    $initialCart = (array) ($ledger['cart_initial_state'] ?? []);
                    $currentCart = $cart->only(array_keys($initialCart));
                    if ($currentCart !== $initialCart) {
                        throw new \RuntimeException('B21R_CART_CHANGED');
                    }
                } else {
                    $cart->delete();
                }
                $metadata = $manifest->metadata ?? [];
                $metadata['b21r_medical_line'] = array_merge($ledger, ['status' => 'completed']);
                $manifest->forceFill(['metadata' => $metadata])->save();

                return [
                    'status' => 'completed',
                    'medical_item_id' => (int) $item->id,
                    'cart_id' => (int) $cart->id,
                    'cart_created_by_run' => $cartCreatedByRun,
                ];
            });
        } catch (QueryException $exception) {
            return $this->emit('error', [
                'error_code' => 'B21R_RESET_DB_ERROR',
                'diagnostic' => $this->sanitizedDatabaseDiagnostic($exception),
            ]);
        } catch (\RuntimeException $exception) {
            return $this->emit('error', ['error_code' => $exception->getMessage()]);
        }

        return $this->emit('ok', ['mode' => 'reset', 'cleanup' => $result]);
    }

    private function emit(string $status, array $payload): int
    {
        $this->line(json_encode(['status' => $status] + $payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $status === 'ok' ? self::SUCCESS : self::FAILURE;
    }

    /** @return array{sqlstate?: string, driver_code?: int, identifier?: string} */
    private function sanitizedDatabaseDiagnostic(QueryException $exception): array
    {
        $info = $exception->errorInfo ?? [];
        $diagnostic = [];
        if (isset($info[0]) && is_string($info[0])) {
            $diagnostic['sqlstate'] = $info[0];
        }
        if (isset($info[1]) && is_numeric($info[1])) {
            $diagnostic['driver_code'] = (int) $info[1];
        }
        if (isset($info[2]) && is_string($info[2]) && preg_match('/(?:table|constraint|key) [`\'\"]?([A-Za-z0-9_.-]+)/i', $info[2], $matches)) {
            $diagnostic['identifier'] = $matches[1];
        }

        return $diagnostic;
    }
}

