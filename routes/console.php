<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Schedule::command('carts:detect-abandonment')
    ->everyFiveMinutes()
    ->withoutOverlapping(4);

Schedule::command('carts:detect-appointment-pending')
    ->everyFiveMinutes()
    ->withoutOverlapping(4);

if (config('services.activecampaign.cart_outbox_enabled', false)) {
    Schedule::command('activecampaign:sync-cart-outbox')
        ->everyFiveMinutes()
        ->withoutOverlapping(4);
}

if (config('services.activecampaign.tag_abandoned_carts_enabled', true)) {
    Schedule::command('activecampaign:tag-abandoned-carts')
        ->everyFifteenMinutes()
        ->withoutOverlapping(10);
}

if (config('services.activecampaign.coupons_expiring_enabled', false)) {
    Schedule::command('activecampaign:sync-expiring-coupons')
        ->dailyAt('08:00')
        ->withoutOverlapping(30);
}

Schedule::command('odessa:prune-pre-enrollment-import-runs')
    ->dailyAt('02:30')
    ->withoutOverlapping(30);

Schedule::command('laboratory-billing:dispatch-reports')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::command('laboratory-billing:prune-report-files')
    ->dailyAt('03:10')
    ->withoutOverlapping(30);

if (config('services.gda.result_refresh.enabled', false)) {
    Schedule::command('laboratory-results:dispatch-due-refreshes')
        ->everyFiveMinutes()
        ->withoutOverlapping(4);
}

// The reconciler owns recovery; enabling it requires an explicit activation timestamp.
Schedule::command('laboratory-confirmations:reconcile')->everyMinute()->withoutOverlapping(2);

Schedule::command('blog:prune-media')
    ->dailyAt('03:15')
    ->withoutOverlapping(30);
