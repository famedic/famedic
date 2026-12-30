<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentGateway;
use App\Support\PaymentGatewayAvailability;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PaymentGatewaySettingsController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeManage($request);

        $this->ensureDefaultGateways();

        $gateways = PaymentGateway::query()
            ->orderBy('id')
            ->get()
            ->map(fn (PaymentGateway $gateway) => [
                'id' => $gateway->id,
                'slug' => $gateway->slug,
                'name' => $gateway->name,
                'description' => $gateway->description,
                'is_enabled' => (bool) $gateway->is_enabled,
                'maintenance_message' => $gateway->maintenance_message ?: PaymentGatewayAvailability::DEFAULT_EFEVOO_MAINTENANCE_MESSAGE,
                'updated_at' => $gateway->updated_at?->timezone(config('app.timezone'))->format('d/m/Y H:i'),
            ])
            ->values();

        return Inertia::render('Admin/PaymentGateways/Index', [
            'gateways' => $gateways,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $validated = $request->validate([
            'gateways' => ['required', 'array', 'min:1'],
            'gateways.*.slug' => ['required', 'string', 'max:50'],
            'gateways.*.is_enabled' => ['required', 'boolean'],
            'gateways.*.maintenance_message' => ['nullable', 'string', 'max:500'],
        ]);

        $administratorId = $request->user()->administrator?->id;

        foreach ($validated['gateways'] as $row) {
            $gateway = PaymentGateway::query()->where('slug', $row['slug'])->first();

            if (! $gateway) {
                continue;
            }

            $message = trim((string) ($row['maintenance_message'] ?? ''));

            $gateway->update([
                'is_enabled' => (bool) $row['is_enabled'],
                'maintenance_message' => $message !== '' ? $message : PaymentGatewayAvailability::DEFAULT_EFEVOO_MAINTENANCE_MESSAGE,
                'updated_by_administrator_id' => $administratorId,
            ]);
        }

        PaymentGatewayAvailability::flush();

        $efevooEnabled = PaymentGatewayAvailability::efevooPayEnabled();

        return redirect()
            ->route('admin.payment-gateways.index')
            ->flashMessage(
                $efevooEnabled
                    ? 'Pasarelas actualizadas. EfevooPay quedó activa.'
                    : 'Pasarelas actualizadas. EfevooPay quedó en mantenimiento: no se podrán registrar tarjetas ni cobrar con esta pasarela.',
                $efevooEnabled ? 'success' : 'warning',
            );
    }

    private function authorizeManage(Request $request): void
    {
        $request->user()->administrator->hasPermissionTo('payment-gateways.manage') || abort(403);
    }

    private function ensureDefaultGateways(): void
    {
        PaymentGateway::query()->firstOrCreate(
            ['slug' => PaymentGateway::EFEVOOPAY],
            [
                'name' => 'EfevooPay',
                'description' => 'Pasarela de tarjetas para registrar métodos de pago y cobrar pedidos o membresías.',
                'is_enabled' => true,
                'maintenance_message' => PaymentGatewayAvailability::DEFAULT_EFEVOO_MAINTENANCE_MESSAGE,
            ]
        );
    }
}
