<?php

namespace App\Support;

use App\Contracts\EfevooPayGateway;
use App\Services\EfevooPayService;
use Illuminate\Support\Arr;

class AdminEfevooTestSupport
{
    public const GATEWAY_BINDING = 'efevoo.admin_test_gateway';

    public const MIN_AMOUNT = 0.01;

    public const MAX_AMOUNT = 3.00;

    public const DEFAULT_AMOUNT = 1.50;

    /**
     * Las pruebas de admin usan el servicio real, aunque APP_ENV no sea production.
     */
    public static function gateway(): EfevooPayGateway
    {
        if (app()->bound(self::GATEWAY_BINDING)) {
            return app(self::GATEWAY_BINDING);
        }

        return new EfevooPayService;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function run(callable $callback): mixed
    {
        return PaymentGatewayAvailability::bypassMaintenance($callback);
    }

    /**
     * @return array<string, mixed>
     */
    public static function status(): array
    {
        $required = ['api_url', 'api_user', 'api_key', 'totp_secret', 'clave', 'cliente', 'vector'];
        $present = [];

        foreach ($required as $key) {
            $present[$key] = filled(config('efevoopay.'.$key));
        }

        $min = max(self::MIN_AMOUNT, ((int) config('efevoopay.test_amounts.min', 1)) / 100);
        $default = ((int) config('efevoopay.test_amounts.default', 150)) / 100;
        $max = min(self::MAX_AMOUNT, ((int) config('efevoopay.test_amounts.max', 300)) / 100);
        $default = min(max($default, $min), $max);

        return [
            'app_env' => app()->environment(),
            'customer_gateway' => MockEfevooPaymentSupport::isMockMode() ? 'mock' : 'live',
            'test_gateway' => 'live',
            'efevoo_environment' => config('efevoopay.environment', 'production'),
            'requires_3ds' => (bool) config('efevoopay.requires_3ds', false),
            'public_gateway_enabled' => PaymentGatewayAvailability::efevooPayPubliclyEnabled(),
            'maintenance_message' => PaymentGatewayAvailability::efevooPayMaintenanceMessage(),
            'credentials_present' => $present,
            'credentials_ready' => ! in_array(false, $present, true),
            'amounts' => [
                'min' => $min,
                'default' => $default,
                'max' => $max,
            ],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function amountRules(): array
    {
        $amounts = self::status()['amounts'];

        return [
            'amount' => [
                'required',
                'numeric',
                'min:'.$amounts['min'],
                'max:'.$amounts['max'],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function amountMessages(): array
    {
        $amounts = self::status()['amounts'];

        return [
            'amount.required' => 'Captura el monto de la prueba.',
            'amount.numeric' => 'El monto debe ser un número en pesos mexicanos.',
            'amount.min' => 'El monto mínimo para pruebas es $'.number_format($amounts['min'], 2).' MXN.',
            'amount.max' => 'El monto máximo para pruebas es $'.number_format(self::MAX_AMOUNT, 2).' MXN.',
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    public static function sanitizeResult(array $result): array
    {
        return Arr::only($result, [
            'success',
            'message',
            'error_type',
            'error_code',
            'token_id',
            'reused',
            'transaction_id',
            'authorization_code',
            'session_id',
            'status',
        ]);
    }
}
