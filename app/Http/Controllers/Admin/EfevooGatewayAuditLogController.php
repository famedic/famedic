<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EfevooGatewayAuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;

class EfevooGatewayAuditLogController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAudit($request);

        $filters = collect($request->only([
            'search',
            'operation',
            'status',
            'source_channel',
            'amount_anomaly',
            'card_last_four',
        ]))->filter(fn ($value) => $value !== null && $value !== '')->all();

        $query = EfevooGatewayAuditLog::query()
            ->with(['customer.user'])
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->where('correlation_id', 'like', '%'.$search.'%')
                        ->orWhere('reference', 'like', '%'.$search.'%')
                        ->orWhere('processor_transaction_id', 'like', '%'.$search.'%')
                        ->orWhere('source_name', 'like', '%'.$search.'%')
                        ->orWhere('card_last_four', 'like', '%'.$search.'%')
                        ->orWhereHas('customer.user', function (Builder $query) use ($search) {
                            $query->where('name', 'like', '%'.$search.'%')
                                ->orWhere('paternal_lastname', 'like', '%'.$search.'%')
                                ->orWhere('maternal_lastname', 'like', '%'.$search.'%')
                                ->orWhere('email', 'like', '%'.$search.'%');
                        });
                });
            })
            ->when($filters['operation'] ?? null, fn (Builder $query, string $operation) => $query->where('operation', $operation))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['source_channel'] ?? null, fn (Builder $query, string $channel) => $query->where('source_channel', $channel))
            ->when(($filters['amount_anomaly'] ?? null) === '1', fn (Builder $query) => $query->where('amount_anomaly', true))
            ->when($filters['card_last_four'] ?? null, fn (Builder $query, string $lastFour) => $query->where('card_last_four', $lastFour))
            ->orderByDesc('initiated_at')
            ->orderByDesc('id');

        return Inertia::render('Admin/EfevooGatewayAuditLogs', [
            'logs' => $query->paginate(25)->withQueryString(),
            'filters' => $filters,
            'operations' => EfevooGatewayAuditLog::query()->whereNotNull('operation')->distinct()->orderBy('operation')->pluck('operation'),
            'statuses' => EfevooGatewayAuditLog::query()->whereNotNull('status')->distinct()->orderBy('status')->pluck('status'),
            'channels' => EfevooGatewayAuditLog::query()->whereNotNull('source_channel')->distinct()->orderBy('source_channel')->pluck('source_channel'),
            'summary' => [
                'total' => EfevooGatewayAuditLog::query()->count(),
                'anomalies' => EfevooGatewayAuditLog::query()->where('amount_anomaly', true)->count(),
                'non_http' => EfevooGatewayAuditLog::query()->whereIn('source_channel', ['queue', 'console', 'cli'])->count(),
                'enrollment' => EfevooGatewayAuditLog::query()->where('purpose', 'card_enrollment')->count(),
            ],
        ]);
    }

    public function show(Request $request, EfevooGatewayAuditLog $efevoo_audit)
    {
        $this->authorizeAudit($request);

        $efevoo_audit->load(['customer.user', 'user', 'token']);

        return Inertia::render('Admin/EfevooGatewayAuditLog', [
            'log' => $efevoo_audit,
        ]);
    }

    private function authorizeAudit(Request $request): void
    {
        $administrator = $request->user()->administrator;

        $allowed = $this->adminHasPermission($administrator, 'efevoo-audit.manage')
            || $this->adminHasPermission($administrator, 'payment-attempts.manage')
            || $this->adminHasPermission($administrator, 'efevoo-tokens.manage');

        abort_unless($allowed, 403);
    }

    private function adminHasPermission(mixed $administrator, string $permission): bool
    {
        try {
            return $administrator->hasPermissionTo($permission);
        } catch (\Spatie\Permission\Exceptions\PermissionDoesNotExist) {
            return false;
        }
    }
}
