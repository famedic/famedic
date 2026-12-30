<?php

namespace App\Services\EfevooPay;

use App\Models\EfevooGatewayAuditLog;
use App\Models\EfevooToken;
use App\Support\MockEfevooPaymentSupport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class EfevooGatewayAuditLogger
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function begin(array $payload): ?EfevooGatewayAuditLog
    {
        if (! $this->tableReady()) {
            return null;
        }

        try {
            $amountCents = $this->amountToCents($payload['amount'] ?? null);
            $operation = (string) ($payload['operation'] ?? 'unknown');
            $purpose = (string) ($payload['purpose'] ?? $this->inferPurpose($operation));
            $expectedAmountCents = $this->expectedAmountCents($operation, $purpose);
            $flags = $this->anomalyFlags($operation, $purpose, $amountCents, $payload);
            $source = $this->resolveSource();

            return EfevooGatewayAuditLog::query()->create([
                'correlation_id' => (string) Str::uuid(),
                'operation' => $operation,
                'purpose' => $purpose,
                'status' => EfevooGatewayAuditLog::STATUS_INITIATED,
                'sent_to_processor' => false,
                'is_mock' => (bool) ($payload['is_mock'] ?? MockEfevooPaymentSupport::isMockMode()),
                'amount_anomaly' => $flags !== [],
                'amount_cents' => $amountCents,
                'expected_amount_cents' => $expectedAmountCents,
                'customer_id' => $payload['customer_id'] ?? $this->resolveCustomerId(),
                'user_id' => $payload['user_id'] ?? Auth::id(),
                'token_id' => $payload['token_id'] ?? $this->resolveTokenId($payload),
                'payment_attempt_id' => $payload['payment_attempt_id'] ?? null,
                'card_last_four' => $this->lastFour($payload),
                'reference' => $payload['reference'] ?? null,
                'processor_transaction_id' => isset($payload['processor_transaction_id'])
                    ? (string) $payload['processor_transaction_id']
                    : null,
                'source_channel' => $source['channel'],
                'source_name' => $source['name'],
                'app_env' => app()->environment(),
                'request_ip' => $source['ip'],
                'http_method' => $source['method'],
                'http_path' => $source['path'],
                'anomaly_flags' => $flags,
                'context' => $this->safeContext($payload),
                'initiated_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::error('[EfevooAudit] No se pudo registrar el intento previo al cobro', [
                'message' => $e->getMessage(),
                'operation' => $payload['operation'] ?? null,
            ]);

            return null;
        }
    }

    public function markSent(?EfevooGatewayAuditLog $log): void
    {
        if (! $log) {
            return;
        }

        try {
            $log->update([
                'status' => EfevooGatewayAuditLog::STATUS_SENT,
                'sent_to_processor' => true,
                'sent_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::error('[EfevooAudit] No se pudo marcar el envío al procesador', [
                'audit_id' => $log->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $result
     */
    public function complete(?EfevooGatewayAuditLog $log, array $result): void
    {
        if (! $log) {
            return;
        }

        try {
            $raw = $result['raw']['data'] ?? $result['data'] ?? $result['raw'] ?? [];
            $raw = is_array($raw) ? $raw : [];
            $success = $this->processorApproved($result, $raw);
            $skipped = (bool) ($result['reused'] ?? false) || (($result['status'] ?? null) === 'skipped');

            $log->update([
                'status' => $skipped
                    ? EfevooGatewayAuditLog::STATUS_SKIPPED
                    : ($success ? EfevooGatewayAuditLog::STATUS_APPROVED : $this->failureStatus($result, $raw)),
                'token_id' => $result['token_id'] ?? $log->token_id,
                'processor_transaction_id' => $this->firstString([
                    $result['transaction_id'] ?? null,
                    $result['efevoo_transaction_id'] ?? null,
                    $raw['id'] ?? null,
                    $raw['numtxn'] ?? null,
                    $log->processor_transaction_id,
                ]),
                'processor_code' => $this->firstString([
                    $result['error_code'] ?? null,
                    $raw['codigo'] ?? null,
                ]),
                'processor_message' => $this->firstString([
                    $result['message'] ?? null,
                    $raw['descripcion'] ?? null,
                    $raw['msg'] ?? null,
                    $raw['mensaje'] ?? null,
                ]),
                'processor_response' => $this->sanitize($result),
                'completed_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::error('[EfevooAudit] No se pudo cerrar el registro de auditoría', [
                'audit_id' => $log->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    public function fail(?EfevooGatewayAuditLog $log, Throwable $exception): void
    {
        if (! $log) {
            return;
        }

        try {
            $log->update([
                'status' => EfevooGatewayAuditLog::STATUS_ERROR,
                'processor_message' => $exception->getMessage(),
                'completed_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::error('[EfevooAudit] No se pudo marcar el error de auditoría', [
                'audit_id' => $log->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  callable(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public function track(array $payload, callable $callback, bool $sendsToProcessor = true): array
    {
        $log = $this->begin($payload);

        if ($sendsToProcessor) {
            $this->markSent($log);
        }

        try {
            $result = $callback();
            $this->complete($log, is_array($result) ? $result : ['success' => false]);

            return is_array($result) ? $result : ['success' => false];
        } catch (Throwable $e) {
            $this->fail($log, $e);

            throw $e;
        }
    }

    private function tableReady(): bool
    {
        try {
            return Schema::hasTable('efevoo_gateway_audit_logs');
        } catch (Throwable) {
            return false;
        }
    }

    private function amountToCents(mixed $amount): ?int
    {
        if ($amount === null || $amount === '') {
            return null;
        }

        return (int) round(((float) $amount) * 100);
    }

    private function inferPurpose(string $operation): string
    {
        return match ($operation) {
            EfevooGatewayAuditLog::OPERATION_3DS_INIT,
            EfevooGatewayAuditLog::OPERATION_TOKENIZE,
            EfevooGatewayAuditLog::OPERATION_TOKENIZE_REUSE => 'card_enrollment',
            EfevooGatewayAuditLog::OPERATION_CHARGE => 'checkout',
            EfevooGatewayAuditLog::OPERATION_REFUND => 'refund',
            default => 'unknown',
        };
    }

    private function expectedAmountCents(string $operation, string $purpose): ?int
    {
        if ($purpose === 'card_enrollment' || in_array($operation, [
            EfevooGatewayAuditLog::OPERATION_3DS_INIT,
            EfevooGatewayAuditLog::OPERATION_TOKENIZE,
        ], true)) {
            return (int) config('efevoopay.test_amounts.default', 150);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    private function anomalyFlags(string $operation, string $purpose, ?int $amountCents, array $payload): array
    {
        $flags = [];
        $enrollmentMax = (int) config('efevoopay.test_amounts.max', 300);
        $enrollmentDefault = (int) config('efevoopay.test_amounts.default', 150);

        if (in_array($purpose, ['card_enrollment'], true) && $amountCents !== null) {
            if ($amountCents !== $enrollmentDefault) {
                $flags[] = 'enrollment_amount_differs_from_expected';
            }
            if ($amountCents > $enrollmentMax) {
                $flags[] = 'enrollment_amount_exceeds_max';
            }
        }

        $source = $this->resolveSource();
        if (in_array($source['channel'], ['queue', 'console', 'cli'], true)
            && in_array($operation, [
                EfevooGatewayAuditLog::OPERATION_CHARGE,
                EfevooGatewayAuditLog::OPERATION_TOKENIZE,
                EfevooGatewayAuditLog::OPERATION_3DS_INIT,
                EfevooGatewayAuditLog::OPERATION_REFUND,
            ], true)
        ) {
            $flags[] = 'non_http_charge_source';
        }

        if (($payload['customer_id'] ?? $this->resolveCustomerId()) === null
            && in_array($operation, [
                EfevooGatewayAuditLog::OPERATION_CHARGE,
                EfevooGatewayAuditLog::OPERATION_TOKENIZE,
                EfevooGatewayAuditLog::OPERATION_3DS_INIT,
            ], true)
        ) {
            $flags[] = 'missing_customer';
        }

        return $flags;
    }

    /**
     * @return array{channel: string, name: string|null, ip: string|null, method: string|null, path: string|null}
     */
    private function resolveSource(): array
    {
        if (! app()->runningInConsole()) {
            $request = request();

            return [
                'channel' => 'http',
                'name' => optional($request->route())->getName() ?: $request->path(),
                'ip' => $request->ip(),
                'method' => $request->method(),
                'path' => $request->path(),
            ];
        }

        $command = $_SERVER['argv'][1] ?? 'artisan';
        $channel = str_contains((string) $command, 'queue:') ? 'queue' : 'console';

        return [
            'channel' => $channel,
            'name' => (string) $command,
            'ip' => null,
            'method' => null,
            'path' => null,
        ];
    }

    private function resolveCustomerId(): ?int
    {
        $user = Auth::user();

        return $user?->customer?->id;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveTokenId(array $payload): ?int
    {
        if (! empty($payload['token_id'])) {
            return (int) $payload['token_id'];
        }

        if (empty($payload['card_token'])) {
            return null;
        }

        return EfevooToken::query()
            ->where('card_token', $payload['card_token'])
            ->value('id');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function lastFour(array $payload): ?string
    {
        if (! empty($payload['card_last_four'])) {
            return substr((string) $payload['card_last_four'], -4);
        }

        $pan = preg_replace('/\D/', '', (string) ($payload['card_number'] ?? ''));

        return strlen($pan) >= 4 ? substr($pan, -4) : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function safeContext(array $payload): array
    {
        return $this->sanitize([
            'alias' => $payload['alias'] ?? null,
            'order_id' => $payload['order_id'] ?? null,
            'session_id' => $payload['session_id'] ?? null,
            'job' => $payload['job'] ?? null,
            'has_card_token' => ! empty($payload['card_token']),
        ]);
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $raw
     */
    private function processorApproved(array $result, array $raw): bool
    {
        if (! (bool) ($result['success'] ?? false)) {
            return false;
        }

        $codigo = $this->firstString([
            $result['error_code'] ?? null,
            $raw['codigo'] ?? null,
        ]);

        if ($codigo !== null && ! in_array($codigo, ['00', '0', '100'], true)) {
            return false;
        }

        $threeDsCode = $raw['status']['code'] ?? null;
        if ($threeDsCode !== null && (string) $threeDsCode !== '0') {
            return false;
        }

        if (empty($raw['token_usuario']) && array_key_exists('token_usuario', $raw) && $codigo !== '100') {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $raw
     */
    private function failureStatus(array $result, array $raw = []): string
    {
        $errorType = $result['error_type'] ?? null;
        $codigo = $this->firstString([
            $result['error_code'] ?? null,
            $raw['codigo'] ?? null,
        ]);

        if (in_array($errorType, ['bank', 'gateway'], true) || ($codigo !== null && $codigo !== '00')) {
            return EfevooGatewayAuditLog::STATUS_DECLINED;
        }

        return EfevooGatewayAuditLog::STATUS_ERROR;
    }

    /**
     * @param  list<mixed>  $values
     */
    private function firstString(array $values): ?string
    {
        foreach ($values as $value) {
            if (is_string($value) && $value !== '') {
                return $value;
            }
            if (is_numeric($value)) {
                return (string) $value;
            }
        }

        return null;
    }

    private function sanitize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $blocked = [
            'card_number',
            'cardnumber',
            'cvv',
            'cvc',
            'pan',
            'track',
            'track2',
            'encrypt',
            'token',
            'token_usuario',
            'card_token',
            'client_token',
            'api_key',
            'totp_secret',
            'clave',
            'vector',
        ];

        $clean = [];
        foreach ($value as $key => $item) {
            $normalized = strtolower((string) $key);
            if (in_array($normalized, $blocked, true)) {
                $clean[$key] = '[redacted]';
                continue;
            }

            $clean[$key] = $this->sanitize($item);
        }

        return $clean;
    }
}
