# Archivos modificados

## Nuevos

- `config/activecampaign_monitor.php`
- `database/migrations/2026_12_21_150000_create_active_campaign_activity_monitor_tables.php`
- `app/Models/ActiveCampaignActivityEvent.php`
- `app/Models/ActiveCampaignActivityLog.php`
- `app/Models/ActiveCampaignActivityDailyMetric.php`
- `app/Services/ActiveCampaign/Monitor/ActiveCampaignPayloadSanitizer.php`
- `app/Services/ActiveCampaign/Monitor/ActiveCampaignMonitorContext.php`
- `app/Services/ActiveCampaign/Monitor/ActiveCampaignActivityRecorder.php`
- `app/Services/ActiveCampaign/Monitor/ActiveCampaignMonitoredHttpClient.php`
- `app/Services/ActiveCampaign/Monitor/ActiveCampaignMonitorQueryService.php`
- `app/Support/ActiveCampaign/ActiveCampaignEventCatalog.php`
- `app/Listeners/ActiveCampaign/BindActiveCampaignMonitorContext.php`
- `app/Http/Controllers/Admin/ActiveCampaignMonitorController.php`
- `app/Console/Commands/PruneActiveCampaignActivityLogsCommand.php`
- `resources/js/Pages/Admin/ActiveCampaignMonitor.jsx`
- `tests/Unit/ActiveCampaign/ActiveCampaignPayloadSanitizerTest.php`
- `tests/Feature/ActiveCampaignMonitorInstrumentationTest.php`
- `tests/Feature/Admin/ActiveCampaignMonitorTest.php`
- `deliverables/activecampaign-monitor/*`

## Modificados

- `app/Services/ActiveCampaign/ActiveCampaignService.php` — cliente HTTP instrumentado, contexto de registro, skip de trackEvent
- `app/Services/ActiveCampaign/ActiveCampaignDispatchService.php` — registra omisiones de outbox
- `app/Providers/ActiveCampaignServiceProvider.php` — singletons y listeners de jobs
- `app/Jobs/SendCartAddedToActiveCampaignJob.php` — omisión fuera de production
- `app/Jobs/SendCartAbandonedToActiveCampaignJob.php` — omisión por flag
- `app/Services/Payments/Drivers/ActiveCampaignPaymentDriver.php` — contexto de pago
- `app/Http/Middleware/EnsureUserHasAdminAccount.php` — entrada de menú
- `routes/admin.php` — rutas del monitor
- `.env.example` — flags del monitor
- `phpunit.xml` — monitor habilitado en tests

## No modificados a propósito

Los cambios preexistentes de laboratorio / recuperación GDA / correos de confirmación se conservaron intactos.
