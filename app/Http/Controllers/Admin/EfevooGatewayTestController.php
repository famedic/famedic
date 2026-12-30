<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Efevoo3dsSession;
use App\Models\EfevooToken;
use App\Models\EfevooTransaction;
use App\Support\AdminEfevooTestSupport;
use App\Support\MockEfevooPaymentSupport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Inertia\Inertia;
use Inertia\Response;

class EfevooGatewayTestController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeManage($request);

        $customer = $this->ownedCustomer($request);
        $status = AdminEfevooTestSupport::status();
        $gatewayError = null;

        try {
            AdminEfevooTestSupport::gateway();
        } catch (\Throwable $e) {
            $gatewayError = 'No se pudo iniciar el servicio real de EfevooPay. Revisa las credenciales del entorno.';
            Log::warning('[Admin Efevoo Test] Gateway unavailable', [
                'message' => $e->getMessage(),
            ]);
        }

        return Inertia::render('Admin/PaymentGateways/Test', [
            'status' => $status,
            'gatewayError' => $gatewayError,
            'customer' => $customer ? $this->presentCustomer($customer) : null,
            'customerMissing' => $customer === null,
            'tokens' => $customer ? $this->tokensForCustomer($customer) : [],
            'recentTransactions' => $this->recentTestTransactions($customer?->id),
            'lastResult' => Session::get('efevoo_test_result'),
        ]);
    }

    public function searchCustomers(Request $request): JsonResponse
    {
        $this->authorizeManage($request);

        return response()->json([
            'message' => 'Esta pantalla solo permite usar las tarjetas tokenizadas del usuario autenticado.',
        ], 403);
    }

    public function health(Request $request): JsonResponse
    {
        $this->authorizeManage($request);

        try {
            $result = AdminEfevooTestSupport::run(
                fn () => AdminEfevooTestSupport::gateway()->healthCheck()
            );
        } catch (\Throwable $e) {
            Log::warning('[Admin Efevoo Test] Health check failed', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'status' => 'offline',
                'message' => 'No se pudo verificar la conexión con EfevooPay.',
            ], 500);
        }

        $online = ($result['status'] ?? null) === 'online' || ($result['success'] ?? false) === true;

        return response()->json([
            'success' => $online,
            'status' => $online ? 'online' : 'offline',
            'message' => $online
                ? 'Conexión correcta con EfevooPay.'
                : ($result['message'] ?? 'EfevooPay no respondió con un token válido.'),
        ]);
    }

    public function tokenize(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $validated = $this->validateCardPayload($request, requireConfirmation: true);
        $customer = $this->requireOwnedCustomer($request);
        $cardData = $this->cardDataFromValidated($validated);

        try {
            $result = AdminEfevooTestSupport::run(
                fn () => AdminEfevooTestSupport::gateway()->tokenizeCard($cardData, $customer->id)
            );
        } catch (\Throwable $e) {
            Log::error('[Admin Efevoo Test] Direct tokenize failed', [
                'customer_id' => $customer->id,
                'card_last_four' => substr($cardData['card_number'], -4),
                'message' => $e->getMessage(),
            ]);

            return $this->backToTest($customer->id)
                ->withErrors(['error' => 'Error interno al tokenizar la tarjeta.'])
                ->with('efevoo_test_result', [
                    'operation' => 'tokenize',
                    'success' => false,
                    'message' => 'Error interno al tokenizar la tarjeta.',
                ]);
        }

        $sanitized = AdminEfevooTestSupport::sanitizeResult($result);
        $success = (bool) ($result['success'] ?? false);

        Log::info('[Admin Efevoo Test] Direct tokenize finished', [
            'administrator_id' => $request->user()->administrator?->id,
            'customer_id' => $customer->id,
            'success' => $success,
            'token_id' => $result['token_id'] ?? null,
            'card_last_four' => substr($cardData['card_number'], -4),
        ]);

        return $this->backToTest($customer->id)
            ->with('efevoo_test_result', array_merge($sanitized, [
                'operation' => 'tokenize',
                'success' => $success,
                'message' => $success
                    ? (($result['reused'] ?? false)
                        ? 'La tarjeta ya estaba tokenizada y se reutilizó el token existente.'
                        : 'Tarjeta tokenizada correctamente.')
                    : ($result['message'] ?? 'No se pudo tokenizar la tarjeta.'),
            ]))
            ->flashMessage(
                $success ? 'Tokenización de prueba completada.' : ($result['message'] ?? 'La tokenización de prueba falló.'),
                $success ? 'success' : 'error',
            );
    }

    public function start3ds(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $validated = $this->validateCardPayload($request, requireConfirmation: true);
        $customer = $this->requireOwnedCustomer($request);
        $cardData = $this->cardDataFromValidated($validated);

        try {
            $result = AdminEfevooTestSupport::run(
                fn () => AdminEfevooTestSupport::gateway()->initiate3DS($cardData, $customer->id)
            );
        } catch (\Throwable $e) {
            Log::error('[Admin Efevoo Test] 3DS init failed', [
                'customer_id' => $customer->id,
                'card_last_four' => substr($cardData['card_number'], -4),
                'message' => $e->getMessage(),
            ]);

            return $this->backToTest($customer->id)
                ->withErrors(['error' => 'Error interno iniciando 3DS.'])
                ->flashMessage('Error interno iniciando 3DS.', 'error');
        }

        if (! ($result['success'] ?? false) || empty($result['session_id'])) {
            return $this->backToTest($customer->id)
                ->withErrors(['error' => $result['message'] ?? 'No se pudo iniciar 3DS.'])
                ->with('efevoo_test_result', array_merge(AdminEfevooTestSupport::sanitizeResult($result), [
                    'operation' => '3ds',
                    'success' => false,
                    'message' => $result['message'] ?? 'No se pudo iniciar 3DS.',
                ]))
                ->flashMessage($result['message'] ?? 'No se pudo iniciar 3DS.', 'error');
        }

        Session::put('admin_efevoo_test_3ds_card_'.$result['session_id'], $cardData);
        Session::put('admin_efevoo_test_3ds_customer_'.$result['session_id'], $customer->id);

        return redirect()->route('admin.payment-gateways.test.3ds', [
            'session' => $result['session_id'],
        ]);
    }

    public function show3ds(Request $request, Efevoo3dsSession $session): Response|RedirectResponse
    {
        $this->authorizeManage($request);
        $this->assertAdminTestSession($request, $session);

        return Inertia::render('Admin/PaymentGateways/ThreeDS', [
            'sessionId' => $session->id,
            'url3ds' => $session->url_3dsecure,
            'token3ds' => $session->token_3dsecure,
            'cardLastFour' => $session->card_last_four,
            'amount' => $session->amount,
            'customerId' => $session->customer_id,
        ]);
    }

    public function check3dsStatus(Request $request, Efevoo3dsSession $session): JsonResponse
    {
        $this->authorizeManage($request);
        $this->assertAdminTestSession($request, $session);

        if (in_array($session->status, ['completed', 'declined', 'tokenization_failed'], true)) {
            $this->forget3dsCardData($session->id);

            return response()->json([
                'final' => true,
                'status' => $session->status,
                'message' => $session->error_message ?: $this->statusMessage($session->status),
                'token_id' => $session->efevoo_token_id,
            ]);
        }

        $cardData = Session::get('admin_efevoo_test_3ds_card_'.$session->id);

        if (! $cardData) {
            return response()->json([
                'final' => true,
                'status' => 'error',
                'message' => 'La sesión 3DS de prueba expiró. Vuelve a capturar la tarjeta.',
            ]);
        }

        $result = AdminEfevooTestSupport::run(
            fn () => AdminEfevooTestSupport::gateway()->complete3DS($session, $cardData)
        );

        $session->refresh();

        $final = in_array($session->status, ['completed', 'declined', 'tokenization_failed'], true);

        if ($final) {
            $this->forget3dsCardData($session->id);
        }

        return response()->json([
            'final' => $final,
            'status' => $session->status,
            'message' => $session->error_message
                ?? $result['message']
                ?? $this->statusMessage($session->status),
            'token_id' => $session->efevoo_token_id,
            'error_type' => $result['error_type'] ?? null,
        ]);
    }

    public function finish3ds(Request $request, Efevoo3dsSession $session): RedirectResponse
    {
        $this->authorizeManage($request);
        $this->assertAdminTestSession($request, $session);

        $session->refresh();
        $success = $session->status === 'completed';
        $customerId = (int) $session->customer_id;

        $this->forget3dsCardData($session->id);

        return $this->backToTest($customerId)
            ->with('efevoo_test_result', [
                'operation' => '3ds',
                'success' => $success,
                'status' => $session->status,
                'token_id' => $session->efevoo_token_id,
                'message' => $success
                    ? '3DS completado y tarjeta tokenizada.'
                    : ($session->error_message ?: $this->statusMessage($session->status)),
            ])
            ->flashMessage(
                $success ? 'Tokenización 3DS de prueba completada.' : ($session->error_message ?: 'La verificación 3DS no se completó.'),
                $success ? 'success' : 'error',
            );
    }

    public function charge(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $validated = $request->validate([
            'token_id' => ['required', 'integer', 'exists:efevoo_tokens,id'],
            ...AdminEfevooTestSupport::amountRules(),
            'confirm_real_charge' => ['accepted'],
        ], AdminEfevooTestSupport::amountMessages());

        $customer = $this->requireOwnedCustomer($request);
        $this->rejectForeignCustomerId($request, $customer);

        $token = EfevooToken::query()
            ->where('id', $validated['token_id'])
            ->where('customer_id', $customer->id)
            ->active()
            ->first();

        if (! $token) {
            return $this->backToTest($customer->id)
                ->withErrors(['token_id' => 'Solo puedes cobrar tarjetas tokenizadas de tu propia cuenta.'])
                ->flashMessage('Solo puedes cobrar tarjetas tokenizadas de tu propia cuenta.', 'error');
        }

        if (MockEfevooPaymentSupport::isMockToken($token)) {
            return $this->backToTest($customer->id)
                ->withErrors(['token_id' => 'Este token es de simulación. Tokeniza una tarjeta real para probar el cobro.'])
                ->flashMessage('No se puede cobrar un token de simulación en esta pantalla.', 'error');
        }

        if (empty($token->card_token)) {
            return $this->backToTest($customer->id)
                ->withErrors(['token_id' => 'El token no tiene identificador de tarjeta.'])
                ->flashMessage('El token no tiene identificador de tarjeta.', 'error');
        }

        $amount = round((float) $validated['amount'], 2);

        if ($amount > AdminEfevooTestSupport::MAX_AMOUNT) {
            return $this->backToTest($customer->id)
                ->withErrors(['amount' => 'El monto máximo para pruebas es $3.00 MXN.'])
                ->flashMessage('El monto máximo para pruebas es $3.00 MXN.', 'error');
        }

        $reference = 'ADM-TEST-'.$customer->id.'-'.now()->format('YmdHis');

        try {
            $result = AdminEfevooTestSupport::run(
                fn () => AdminEfevooTestSupport::gateway()->chargeCard([
                    'card_token' => $token->card_token,
                    'token_id' => $token->id,
                    'amount' => $amount,
                    'reference' => $reference,
                    'customer_id' => $customer->id,
                ])
            );
        } catch (\Throwable $e) {
            Log::error('[Admin Efevoo Test] Charge failed', [
                'customer_id' => $customer->id,
                'token_id' => $token->id,
                'message' => $e->getMessage(),
            ]);

            return $this->backToTest($customer->id)
                ->withErrors(['error' => 'Error interno al cobrar con el token.'])
                ->flashMessage('Error interno al cobrar con el token.', 'error');
        }

        $success = (bool) ($result['success'] ?? false);
        $processorId = $result['transaction_id'] ?? null;

        $transaction = null;

        try {
            $transaction = EfevooTransaction::query()->create([
                'efevoo_token_id' => $token->id,
                'transaction_id' => filled($processorId) ? (string) $processorId : null,
                'reference' => $reference,
                'amount' => $amount,
                'currency' => 'MXN',
                'status' => $success ? EfevooTransaction::STATUS_APPROVED : EfevooTransaction::STATUS_DECLINED,
                'response_code' => $result['error_code'] ?? ($success ? '00' : null),
                'response_message' => $result['message'] ?? ($success ? 'Aprobado' : 'Cobro no aprobado'),
                'transaction_type' => EfevooTransaction::TYPE_PAYMENT,
                'metadata' => [
                    'admin_test' => true,
                    'administrator_id' => $request->user()->administrator?->id,
                    'customer_id' => $customer->id,
                    'authorization_code' => $result['authorization_code'] ?? null,
                ],
                'request_data' => [
                    'amount' => $amount,
                    'reference' => $reference,
                    'token_id' => $token->id,
                ],
                'response_data' => AdminEfevooTestSupport::sanitizeResult($result),
                'processed_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('[Admin Efevoo Test] Could not persist test transaction', [
                'customer_id' => $customer->id,
                'token_id' => $token->id,
                'reference' => $reference,
                'message' => $e->getMessage(),
            ]);
        }

        Log::info('[Admin Efevoo Test] Charge finished', [
            'administrator_id' => $request->user()->administrator?->id,
            'customer_id' => $customer->id,
            'token_id' => $token->id,
            'efevoo_transaction_id' => $transaction?->id,
            'success' => $success,
            'amount' => $amount,
        ]);

        return $this->backToTest($customer->id)
            ->with('efevoo_test_result', array_merge(AdminEfevooTestSupport::sanitizeResult($result), [
                'operation' => 'charge',
                'success' => $success,
                'efevoo_transaction_id' => $transaction?->id,
                'reference' => $reference,
                'amount' => $amount,
                'message' => $success
                    ? 'Cobro de prueba aprobado.'
                    : ($result['message'] ?? 'El cobro de prueba no fue aprobado.'),
            ]))
            ->flashMessage(
                $success ? 'Cobro de prueba aprobado.' : ($result['message'] ?? 'El cobro de prueba no fue aprobado.'),
                $success ? 'success' : 'error',
            );
    }

    public function refund(Request $request, EfevooTransaction $transaction): RedirectResponse
    {
        $this->authorizeManage($request);

        $customer = $this->requireOwnedCustomer($request);
        $customerId = (int) ($transaction->metadata['customer_id'] ?? $transaction->token?->customer_id);

        if (! ($transaction->metadata['admin_test'] ?? false) || $customerId !== (int) $customer->id) {
            abort(403);
        }

        if ($transaction->status === EfevooTransaction::STATUS_REFUNDED) {
            return $this->backToTest($customerId)
                ->flashMessage('Este cobro de prueba ya fue reembolsado.', 'warning');
        }

        if ($transaction->status !== EfevooTransaction::STATUS_APPROVED) {
            return $this->backToTest($customerId)
                ->flashMessage('Solo se pueden reembolsar cobros de prueba aprobados.', 'error');
        }

        $processorId = $transaction->transaction_id;

        if (! is_numeric($processorId)) {
            return $this->backToTest($customerId)
                ->flashMessage('El procesador no devolvió un identificador numérico para reembolsar.', 'error');
        }

        $gateway = AdminEfevooTestSupport::gateway();

        if (! method_exists($gateway, 'refundTransaction')) {
            return $this->backToTest($customerId)
                ->flashMessage('El servicio de EfevooPay no permite reembolsos desde esta pantalla.', 'error');
        }

        try {
            $result = AdminEfevooTestSupport::run(
                fn () => $gateway->refundTransaction((int) $processorId)
            );
        } catch (\Throwable $e) {
            Log::error('[Admin Efevoo Test] Refund failed', [
                'efevoo_transaction_id' => $transaction->id,
                'message' => $e->getMessage(),
            ]);

            return $this->backToTest($customerId)
                ->flashMessage('Error interno al reembolsar el cobro de prueba.', 'error');
        }

        $success = (bool) ($result['success'] ?? false);

        if ($success) {
            $transaction->update([
                'status' => EfevooTransaction::STATUS_REFUNDED,
                'metadata' => array_merge($transaction->metadata ?? [], [
                    'refunded_at' => now()->toIso8601String(),
                    'refund_administrator_id' => $request->user()->administrator?->id,
                ]),
            ]);
        }

        return $this->backToTest($customerId)
            ->with('efevoo_test_result', array_merge(AdminEfevooTestSupport::sanitizeResult($result), [
                'operation' => 'refund',
                'success' => $success,
                'efevoo_transaction_id' => $transaction->id,
                'message' => $success
                    ? 'Reembolso de prueba completado.'
                    : ($result['message'] ?? 'No se pudo reembolsar el cobro de prueba.'),
            ]))
            ->flashMessage(
                $success ? 'Reembolso de prueba completado.' : ($result['message'] ?? 'No se pudo reembolsar el cobro de prueba.'),
                $success ? 'success' : 'error',
            );
    }

    private function authorizeManage(Request $request): void
    {
        $request->user()->administrator->hasPermissionTo('payment-gateways.manage') || abort(403);
    }

    private function ownedCustomer(Request $request): ?Customer
    {
        return $request->user()->customer()->with('user')->first();
    }

    private function requireOwnedCustomer(Request $request): Customer
    {
        $customer = $this->ownedCustomer($request);

        if (! $customer) {
            abort(422, 'Tu usuario administrador no tiene un perfil de cliente para guardar tokens de prueba.');
        }

        $this->rejectForeignCustomerId($request, $customer);

        return $customer;
    }

    private function rejectForeignCustomerId(Request $request, Customer $customer): void
    {
        $requestedId = $request->integer('customer_id');

        if ($requestedId > 0 && $requestedId !== (int) $customer->id) {
            abort(403, 'Solo puedes usar las tarjetas tokenizadas del usuario autenticado.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function presentCustomer(Customer $customer): array
    {
        $user = $customer->user;
        $name = $user
            ? trim("{$user->name} {$user->paternal_lastname} {$user->maternal_lastname}")
            : '';

        return [
            'id' => $customer->id,
            'name' => $name !== '' ? $name : ('Cliente #'.$customer->id),
            'email' => $user?->email,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function tokensForCustomer(Customer $customer): array
    {
        return EfevooToken::query()
            ->where('customer_id', $customer->id)
            ->active()
            ->orderByDesc('id')
            ->get()
            ->map(fn (EfevooToken $token) => [
                'id' => $token->id,
                'alias' => $token->alias,
                'card_last_four' => $token->card_last_four,
                'card_brand' => $token->card_brand,
                'card_holder' => $token->card_holder,
                'formatted_expiration' => $token->formatted_expiration,
                'environment' => $token->environment,
                'is_mock' => MockEfevooPaymentSupport::isMockToken($token),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentTestTransactions(?int $customerId): array
    {
        if (! $customerId) {
            return [];
        }

        return EfevooTransaction::query()
            ->with('token:id,card_last_four,alias,customer_id')
            ->where('metadata->admin_test', true)
            ->whereHas('token', fn ($tokenQuery) => $tokenQuery->where('customer_id', $customerId))
            ->latest('id')
            ->limit(12)
            ->get()
            ->map(fn (EfevooTransaction $transaction) => [
                'id' => $transaction->id,
                'reference' => $transaction->reference,
                'amount' => $transaction->amount,
                'status' => $transaction->status,
                'response_message' => $transaction->response_message,
                'transaction_id' => $transaction->transaction_id,
                'card_last_four' => $transaction->token?->card_last_four,
                'alias' => $transaction->token?->alias,
                'created_at' => $transaction->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i'),
                'can_refund' => $transaction->status === EfevooTransaction::STATUS_APPROVED
                    && is_numeric($transaction->transaction_id),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCardPayload(Request $request, bool $requireConfirmation): array
    {
        $rules = [
            'customer_id' => ['nullable', 'integer'],
            'card_number' => ['required', 'string', 'min:13', 'max:23'],
            'exp_month' => ['required', 'string', 'max:2'],
            'exp_year' => ['required', 'string', 'max:4'],
            'cvv' => ['required', 'string', 'min:3', 'max:4'],
            'card_holder' => ['required', 'string', 'max:100'],
            'alias' => ['required', 'string', 'max:50'],
            ...AdminEfevooTestSupport::amountRules(),
        ];

        if ($requireConfirmation) {
            $rules['confirm_real_operation'] = ['accepted'];
        }

        $validated = $request->validate($rules, AdminEfevooTestSupport::amountMessages());

        $pan = preg_replace('/\D/', '', $validated['card_number']);
        $month = str_pad(preg_replace('/\D/', '', $validated['exp_month']), 2, '0', STR_PAD_LEFT);
        $year = substr(preg_replace('/\D/', '', $validated['exp_year']), -2);

        if (strlen($pan) < 13 || strlen($pan) > 19) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'card_number' => 'El número de tarjeta no es válido.',
            ]);
        }

        if ((int) $month < 1 || (int) $month > 12) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'exp_month' => 'Mes inválido.',
            ]);
        }

        $validated['card_number'] = $pan;
        $validated['exp_month'] = $month;
        $validated['exp_year'] = $year;
        $validated['cvv'] = preg_replace('/\s+/', '', $validated['cvv']);

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function cardDataFromValidated(array $validated): array
    {
        return [
            'card_number' => $validated['card_number'],
            'expiration' => $validated['exp_month'].$validated['exp_year'],
            'cvv' => $validated['cvv'],
            'card_holder' => $validated['card_holder'],
            'alias' => $validated['alias'],
            'amount' => round((float) $validated['amount'], 2),
        ];
    }

    private function backToTest(?int $customerId = null): RedirectResponse
    {
        return redirect()->route('admin.payment-gateways.test');
    }

    private function assertAdminTestSession(Request $request, Efevoo3dsSession $session): void
    {
        $customer = $this->requireOwnedCustomer($request);
        $customerId = Session::get('admin_efevoo_test_3ds_customer_'.$session->id);

        if ((int) $customerId !== (int) $session->customer_id || (int) $session->customer_id !== (int) $customer->id) {
            abort(404);
        }
    }

    private function forget3dsCardData(int|string $sessionId): void
    {
        Session::forget('admin_efevoo_test_3ds_card_'.$sessionId);
    }

    private function statusMessage(string $status): string
    {
        return match ($status) {
            'completed' => 'Tarjeta verificada y tokenizada correctamente.',
            'declined' => 'La verificación fue rechazada por el banco.',
            'tokenization_failed' => 'La tarjeta fue autenticada, pero no pudo tokenizarse.',
            'authenticated' => 'Verificación exitosa. Guardando tarjeta...',
            'pending' => 'Esperando la verificación del banco.',
            default => 'Procesando verificación 3DS...',
        };
    }
}
