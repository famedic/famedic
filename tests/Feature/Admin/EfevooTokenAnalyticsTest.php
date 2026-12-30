<?php

use App\Models\Efevoo3dsSession;
use App\Models\EfevooToken;
use App\Models\PaymentAttempt;
use App\Models\User;
use Spatie\Permission\Models\Permission;

function efevooTokensAdmin(bool $allowed = true): User
{
    Permission::findOrCreate('efevoo-tokens.manage', 'web');

    $user = User::factory()->withCompleteProfile()->withAdministrator()->create([
        'documentation_accepted_at' => now(),
    ]);

    if ($allowed) {
        $user->administrator->givePermissionTo('efevoo-tokens.manage');
    }

    return $user->fresh('administrator');
}

it('shows token analytics on the efevoo tokens screen', function () {
    $admin = efevooTokensAdmin();
    $customer = User::factory()->withCompleteProfile()->withRegularCustomer()->create([
        'documentation_accepted_at' => now(),
    ])->fresh('customer');

    $token = EfevooToken::query()->create([
        'customer_id' => $customer->customer->id,
        'card_token' => 'tok_analytics_1',
        'client_token' => 'clt_analytics_1',
        'card_last_four' => '4242',
        'card_expiration' => '1230',
        'card_holder' => 'Cliente Analitica',
        'alias' => 'analitica',
        'environment' => 'production',
        'is_active' => true,
    ]);
    $token->forceFill(['created_at' => now()->subDay()])->save();

    Efevoo3dsSession::query()->create([
        'customer_id' => $customer->customer->id,
        'card_last_four' => '4242',
        'amount' => 1.50,
        'status' => Efevoo3dsSession::STATUS_COMPLETED,
        'efevoo_token_id' => $token->id,
        'created_at' => now()->subDay(),
    ]);

    $attempt = PaymentAttempt::query()->create([
        'customer_id' => $customer->customer->id,
        'token_id' => $token->id,
        'amount_cents' => 15000,
        'gateway' => 'efevoopay',
        'reference' => 'LAB-ANALYTICS-1',
        'status' => PaymentAttempt::STATUS_APPROVED,
        'processed_at' => now()->subDay(),
    ]);
    $attempt->forceFill(['created_at' => now()->subDay()])->save();

    $this->actingAs($admin)
        ->get(route('admin.efevoo-tokens.index', ['period' => 30, 'tab' => 'analytics', 'section' => 'charges']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/EfevooTokens')
            ->where('filters.tab', 'analytics')
            ->where('filters.section', 'charges')
            ->where('analytics.period_days', 30)
            ->where('analytics.kpis.tokens_created', 1)
            ->where('analytics.kpis.three_ds_completed', 1)
            ->where('analytics.kpis.charges_approved', 1)
            ->where('analytics.kpis.approved_amount', 150)
            ->has('analytics.daily')
            ->has('analytics.three_ds_funnel')
            ->has('analytics.charge_results')
        );
});

it('forbids admins without permission from token analytics', function () {
    $this->actingAs(efevooTokensAdmin(false))
        ->get(route('admin.efevoo-tokens.index'))
        ->assertForbidden();
});
