<?php
namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Services\ActiveCampaign\ActiveCampaignCacheService;
use App\Services\ActiveCampaign\ActiveCampaignMirrorService;
use App\Services\ActiveCampaign\ActiveCampaignReadService;
use App\Services\ActiveCampaign\ActiveCampaignService;

// Observers
use App\Models\Contact;
use App\Observers\ContactObserver;
use App\Models\LaboratoryPurchase;
use App\Observers\LaboratoryPurchaseObserver;
use App\Models\OnlinePharmacyPurchase;
use App\Observers\OnlinePharmacyPurchaseObserver;
use App\Models\MedicalAttentionSubscription;
use App\Observers\MedicalAttentionSubscriptionObserver;
use App\Models\LaboratoryCartItem;
use App\Models\OnlinePharmacyCartItem;
use App\Observers\LaboratoryCartItemObserver;
use App\Observers\LaboratoryCartItemMonitoringObserver;
use App\Observers\OnlinePharmacyCartItemMonitoringObserver;
use App\Models\Invoice;
use App\Observers\InvoiceObserver;
use App\Models\LaboratoryNotification;
use App\Observers\LaboratoryNotificationObserver;
use App\Models\LaboratoryAppointment;
use App\Observers\LaboratoryAppointmentObserver;

class ActiveCampaignServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ActiveCampaignService::class, function ($app) {
            return new ActiveCampaignService();
        });

        $this->app->singleton(ActiveCampaignCacheService::class);
        $this->app->singleton(ActiveCampaignReadService::class);
        $this->app->singleton(ActiveCampaignMirrorService::class);
        $this->app->singleton(\App\Services\ActiveCampaign\Monitor\ActiveCampaignMonitorContext::class);
        $this->app->singleton(\App\Services\ActiveCampaign\Monitor\ActiveCampaignPayloadSanitizer::class);
        $this->app->singleton(\App\Services\ActiveCampaign\Monitor\ActiveCampaignActivityRecorder::class);
    }

    public function boot(): void
    {
        $listener = \App\Listeners\ActiveCampaign\BindActiveCampaignMonitorContext::class;
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Queue\Events\JobProcessing::class, [$listener, 'handleProcessing']);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Queue\Events\JobProcessed::class, [$listener, 'handleProcessed']);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Queue\Events\JobFailed::class, [$listener, 'handleFailed']);

        $this->app->terminating(function () {
            $this->app->make(\App\Services\ActiveCampaign\Monitor\ActiveCampaignMonitorContext::class)->reset();
        });

        if (\App\Support\LocalCheckoutQa::enabled()) {
            return;
        }

        // Observers relacionados con ActiveCampaign
        Contact::observe(ContactObserver::class);
        LaboratoryPurchase::observe(LaboratoryPurchaseObserver::class);
        OnlinePharmacyPurchase::observe(OnlinePharmacyPurchaseObserver::class);
        MedicalAttentionSubscription::observe(MedicalAttentionSubscriptionObserver::class);
        LaboratoryCartItem::observe([
            LaboratoryCartItemObserver::class,
            LaboratoryCartItemMonitoringObserver::class,
        ]);
        OnlinePharmacyCartItem::observe(OnlinePharmacyCartItemMonitoringObserver::class);
        Invoice::observe(InvoiceObserver::class);
        LaboratoryNotification::observe(LaboratoryNotificationObserver::class);
        LaboratoryAppointment::observe(LaboratoryAppointmentObserver::class);
    }
}