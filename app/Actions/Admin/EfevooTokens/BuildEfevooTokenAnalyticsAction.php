<?php

namespace App\Actions\Admin\EfevooTokens;

use App\Models\Efevoo3dsSession;
use App\Models\EfevooToken;
use App\Models\PaymentAttempt;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class BuildEfevooTokenAnalyticsAction
{
    public const PERIODS = [7, 30, 90, 365];

    /**
     * @return array<string, mixed>
     */
    public function __invoke(int $periodDays = 30): array
    {
        $periodDays = in_array($periodDays, self::PERIODS, true) ? $periodDays : 30;
        $timezone = config('app.timezone', 'UTC');
        $to = now($timezone)->endOfDay();
        $from = now($timezone)->subDays($periodDays - 1)->startOfDay();

        $tokens = EfevooToken::query()
            ->whereBetween('created_at', [$from, $to])
            ->get(['id', 'customer_id', 'environment', 'is_active', 'created_at']);

        $sessions = Efevoo3dsSession::query()
            ->whereBetween('created_at', [$from, $to])
            ->get(['id', 'status', 'created_at']);

        $attempts = PaymentAttempt::query()
            ->where('gateway', 'efevoopay')
            ->whereBetween('created_at', [$from, $to])
            ->get(['id', 'token_id', 'status', 'amount_cents', 'created_at']);

        $daily = $this->emptyDailySeries($from, $to);

        foreach ($tokens as $token) {
            $day = $token->created_at?->timezone($timezone)->toDateString();
            if ($day && isset($daily[$day])) {
                $daily[$day]['tokens']++;
            }
        }

        foreach ($sessions as $session) {
            $day = $session->created_at?->timezone($timezone)->toDateString();
            if (! $day || ! isset($daily[$day])) {
                continue;
            }

            $daily[$day]['three_ds']++;

            if ($session->status === Efevoo3dsSession::STATUS_COMPLETED) {
                $daily[$day]['three_ds_completed']++;
            } elseif ($session->status === 'declined') {
                $daily[$day]['three_ds_declined']++;
            } elseif ($session->status === Efevoo3dsSession::STATUS_TOKENIZATION_FAILED) {
                $daily[$day]['three_ds_failed']++;
            } else {
                $daily[$day]['three_ds_pending']++;
            }
        }

        foreach ($attempts as $attempt) {
            $day = $attempt->created_at?->timezone($timezone)->toDateString();
            if (! $day || ! isset($daily[$day])) {
                continue;
            }

            $daily[$day]['charges']++;

            if ($attempt->status === PaymentAttempt::STATUS_APPROVED) {
                $daily[$day]['charges_approved']++;
                $daily[$day]['approved_amount'] += ((int) $attempt->amount_cents) / 100;
            } elseif ($attempt->status === PaymentAttempt::STATUS_DECLINED) {
                $daily[$day]['charges_declined']++;
            } else {
                $daily[$day]['charges_error']++;
            }
        }

        $threeDsCompleted = $sessions->where('status', Efevoo3dsSession::STATUS_COMPLETED)->count();
        $threeDsDeclined = $sessions->where('status', 'declined')->count();
        $threeDsFailed = $sessions->where('status', Efevoo3dsSession::STATUS_TOKENIZATION_FAILED)->count();
        $threeDsPending = $sessions->count() - $threeDsCompleted - $threeDsDeclined - $threeDsFailed;

        $chargesApproved = $attempts->where('status', PaymentAttempt::STATUS_APPROVED)->count();
        $chargesDeclined = $attempts->where('status', PaymentAttempt::STATUS_DECLINED)->count();
        $chargesError = $attempts->count() - $chargesApproved - $chargesDeclined;
        $approvedAmountCents = (int) $attempts
            ->where('status', PaymentAttempt::STATUS_APPROVED)
            ->sum('amount_cents');

        $inventory = $this->inventory();

        return [
            'period_days' => $periodDays,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'kpis' => [
                'tokens_created' => $tokens->count(),
                'tokens_active' => $inventory['active'],
                'tokens_total' => $inventory['total'],
                'customers_with_tokens' => $inventory['customers'],
                'three_ds_started' => $sessions->count(),
                'three_ds_completed' => $threeDsCompleted,
                'three_ds_success_rate' => $this->rate($threeDsCompleted, $sessions->count()),
                'charges' => $attempts->count(),
                'charges_approved' => $chargesApproved,
                'charge_success_rate' => $this->rate($chargesApproved, $attempts->count()),
                'approved_amount' => round($approvedAmountCents / 100, 2),
                'tokens_used' => $inventory['used'],
                'tokens_unused' => $inventory['unused'],
            ],
            'daily' => array_values($daily),
            'three_ds_funnel' => [
                ['key' => 'started', 'label' => 'Iniciadas', 'value' => $sessions->count()],
                ['key' => 'completed', 'label' => 'Completadas', 'value' => $threeDsCompleted],
                ['key' => 'declined', 'label' => 'Rechazadas', 'value' => $threeDsDeclined],
                ['key' => 'failed', 'label' => 'Tokenización fallida', 'value' => $threeDsFailed],
                ['key' => 'pending', 'label' => 'Pendientes', 'value' => max(0, $threeDsPending)],
            ],
            'charge_results' => [
                ['key' => 'approved', 'label' => 'Aprobados', 'value' => $chargesApproved],
                ['key' => 'declined', 'label' => 'Declinados', 'value' => $chargesDeclined],
                ['key' => 'error', 'label' => 'Error', 'value' => max(0, $chargesError)],
            ],
            'inventory' => [
                ['key' => 'active', 'label' => 'Activos', 'value' => $inventory['active']],
                ['key' => 'inactive', 'label' => 'Inactivos', 'value' => $inventory['inactive']],
                ['key' => 'production', 'label' => 'Producción', 'value' => $inventory['production']],
                ['key' => 'test', 'label' => 'Pruebas', 'value' => $inventory['test']],
                ['key' => 'used', 'label' => 'Usados en cobros', 'value' => $inventory['used']],
                ['key' => 'unused', 'label' => 'Sin uso', 'value' => $inventory['unused']],
            ],
        ];
    }

    /**
     * @return array<string, array<string, float|int|string>>
     */
    private function emptyDailySeries(Carbon $from, Carbon $to): array
    {
        $daily = [];

        foreach (CarbonPeriod::create($from->copy()->startOfDay(), $to->copy()->startOfDay()) as $date) {
            $key = $date->toDateString();
            $daily[$key] = [
                'date' => $key,
                'label' => $date->format('d/m'),
                'tokens' => 0,
                'three_ds' => 0,
                'three_ds_completed' => 0,
                'three_ds_declined' => 0,
                'three_ds_failed' => 0,
                'three_ds_pending' => 0,
                'charges' => 0,
                'charges_approved' => 0,
                'charges_declined' => 0,
                'charges_error' => 0,
                'approved_amount' => 0.0,
            ];
        }

        return $daily;
    }

    /**
     * @return array{total: int, active: int, inactive: int, production: int, test: int, customers: int, used: int, unused: int}
     */
    private function inventory(): array
    {
        $tokens = EfevooToken::query()->get(['id', 'customer_id', 'environment', 'is_active', 'expires_at']);
        $usedIds = PaymentAttempt::query()
            ->whereNotNull('token_id')
            ->distinct()
            ->pluck('token_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $active = $tokens->filter(function (EfevooToken $token) {
            return $token->is_active && ! $token->isExpired();
        })->count();

        $used = $tokens->filter(fn (EfevooToken $token) => in_array((int) $token->id, $usedIds, true))->count();

        return [
            'total' => $tokens->count(),
            'active' => $active,
            'inactive' => $tokens->count() - $active,
            'production' => $tokens->where('environment', 'production')->count(),
            'test' => $tokens->where('environment', 'test')->count(),
            'customers' => $tokens->pluck('customer_id')->unique()->count(),
            'used' => $used,
            'unused' => max(0, $tokens->count() - $used),
        ];
    }

    private function rate(int $part, int $total): float
    {
        if ($total === 0) {
            return 0.0;
        }

        return round(($part / $total) * 100, 1);
    }
}
