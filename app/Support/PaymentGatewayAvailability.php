<?php

namespace App\Support;

use App\Exceptions\EfevooPaymentException;
use App\Models\PaymentGateway;
use Illuminate\Support\Facades\Schema;

class PaymentGatewayAvailability
{
    public const DEFAULT_EFEVOO_MAINTENANCE_MESSAGE = 'Los pagos con tarjeta no están disponibles temporalmente. Intenta más tarde o usa otro método de pago.';

    private static bool $maintenanceBypassed = false;

    public static function flush(): void
    {
        // Conservado para llamadas existentes; la lectura siempre consulta el estado actual.
    }

    /**
     * Permite pruebas controladas de admin aunque la pasarela pública esté en mantenimiento.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function bypassMaintenance(callable $callback): mixed
    {
        $previous = self::$maintenanceBypassed;
        self::$maintenanceBypassed = true;

        try {
            return $callback();
        } finally {
            self::$maintenanceBypassed = $previous;
        }
    }

    public static function efevooPayEnabled(): bool
    {
        if (self::$maintenanceBypassed) {
            return true;
        }

        return self::efevooPayPubliclyEnabled();
    }

    public static function efevooPayPubliclyEnabled(): bool
    {
        return self::snapshot(PaymentGateway::EFEVOOPAY)['enabled'];
    }

    public static function efevooPayMaintenanceMessage(): string
    {
        return self::snapshot(PaymentGateway::EFEVOOPAY)['message'];
    }

    public static function ensureEfevooPayAvailable(): void
    {
        if (! self::efevooPayEnabled()) {
            throw new EfevooPaymentException(self::efevooPayMaintenanceMessage());
        }
    }

    /**
     * @return array{success: false, message: string, error_type: string}|null
     */
    public static function efevooPayUnavailableResult(): ?array
    {
        if (self::efevooPayEnabled()) {
            return null;
        }

        return [
            'success' => false,
            'message' => self::efevooPayMaintenanceMessage(),
            'error_type' => 'system',
        ];
    }

    /**
     * @return array{enabled: bool, message: string}
     */
    private static function snapshot(string $slug): array
    {
        $fallback = [
            'enabled' => true,
            'message' => self::DEFAULT_EFEVOO_MAINTENANCE_MESSAGE,
        ];

        try {
            if (! Schema::hasTable('payment_gateways')) {
                return $fallback;
            }

            $gateway = PaymentGateway::query()->where('slug', $slug)->first();

            if (! $gateway) {
                return $fallback;
            }

            $message = trim((string) $gateway->maintenance_message);

            return [
                'enabled' => (bool) $gateway->is_enabled,
                'message' => $message !== '' ? $message : self::DEFAULT_EFEVOO_MAINTENANCE_MESSAGE,
            ];
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
