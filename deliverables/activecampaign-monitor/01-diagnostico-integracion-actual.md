# Diagnóstico de la integración ActiveCampaign

Fecha: 2026-12-21  
Ruta: `/home/usuario/projects/famedic`  
Rama de trabajo: `feature/activecampaign-monitor`  
Commit base: `aafef949534696670d7ca3f629bec5ed74f3f145`

## Arquitectura actual

FAMEDIC envía información a ActiveCampaign por cuatro vías:

1. **Cliente HTTP central** `App\Services\ActiveCampaign\ActiveCampaignService`  
   Archivo: `app/Services/ActiveCampaign/ActiveCampaignService.php`  
   Método `client()` crea un cliente Laravel HTTP con cabecera `Api-Token` y base `{endpoint}/api/3`.

2. **Outbox** `activecampaign_dispatches` + `DispatchActiveCampaignOutboundJob` / `DispatchActiveCampaignCouponEventJob`.

3. **Drivers de automatización** `ActiveCampaignOrderDriver` y `ActiveCampaignPaymentDriver`.

4. **Site tracking de navegador** (`resources/js/lib/activeCampaignSiteTracking.js`), fuera del cliente Laravel.

No hay Events/Listeners Laravel dedicados a ActiveCampaign. No hay webhooks entrantes de ActiveCampaign en `routes/webhooks.php` ni `routes/api.php`.

## Cliente y endpoints verificados

| Método | Ruta | Uso |
|---|---|---|
| POST | `/contact/sync` | Alta/actualización de contacto |
| POST | `/contactLists` | Lista de nuevos usuarios |
| POST | `/contactTags` | Alta de tags |
| GET | `/contacts/{id}/contactTags` | Localizar tag para borrado |
| DELETE | `/contactTags/{id}` | Quitar tag |
| POST | `/fieldValues` | Custom fields |
| POST | `/ecomOrders` | Pedidos e-commerce |
| GET | `/contacts`, `/tags`, `/fields`, `/activities`, etc. | Lecturas administrativas |
| POST | `https://trackcmp.net/event` | Site events servidor |

`trackEvent()` consulta `config('services.activecampaign.track_events')`, clave **no definida** en `config/services.php`. En la práctica ese helper no envía, salvo que se agregue configuración. El outbox usa `trackEventResult()`.

## Jobs

Outbox (`ActiveCampaignQueueJob` + `InteractsWithActiveCampaignQueue`): tries 5, backoff 60, timeout 120, cola `ACTIVE_CAMPAIGN_QUEUE_NAME` default `activecampaign`.

Legacy:

- `SendCartAbandonedToActiveCampaignJob` 5/60
- `SendCartAddedToActiveCampaignJob` 3/30, solo production
- `TagLaboratoryEmailToActiveCampaignJob` 5/60
- `SendPatientCreatedToActiveCampaignJob`, `SendOnlinePharmacyPurchaseToActiveCampaignJob`, `SendMembershipActivated/EndedToActiveCampaignJob`, `SendInvoiceAvailableToActiveCampaignJob`

Sin dispatch confirmado en `app/`:

- `SendContactToActiveCampaignJob` (llama método inexistente)
- `SendPatientToActiveCampaignJob`
- `SendLaboratoryPurchaseToActiveCampaignJob`
- `SendSampleCollectedToActiveCampaignJob`
- `SendResultsAvailableToActiveCampaignJob`

## Observers

Registrados en `ActiveCampaignServiceProvider`, desactivados si `LocalCheckoutQa::enabled()`.

- `ContactObserver` → paciente creado
- `LaboratoryPurchaseObserver` → inerte
- `OnlinePharmacyPurchaseObserver` → compra farmacia
- `MedicalAttentionSubscriptionObserver` → membresía
- `LaboratoryCartItemObserver` → ítem carrito, solo production
- `InvoiceObserver` → factura
- `LaboratoryNotificationObserver` → inerte
- `LaboratoryAppointmentObserver` → señal de cita

## Scheduler (`routes/console.php`)

- `carts:detect-abandonment` cada 5 min
- `carts:detect-appointment-pending` cada 5 min
- `activecampaign:sync-cart-outbox` cada 5 min si outbox ON
- `activecampaign:tag-abandoned-carts` cada 15 min si flag legacy ON
- `activecampaign:sync-expiring-coupons` diario 08:00 si expiring ON

## Configuración relevante

Ver `config/services.php` sección `activecampaign` y `config/carts.php`.

Defaults de código:

- `ACTIVE_CAMPAIGN_ENABLED` true
- `ACTIVECAMPAIGN_CART_OUTBOX_ENABLED` false
- `ACTIVECAMPAIGN_TAG_ABANDONED_CARTS_ENABLED` true
- `ACTIVECAMPAIGN_CART_TAG_REMOVE_ENABLED` false
- `ACTIVECAMPAIGN_CART_SITE_EVENTS_ENABLED` false
- `ACTIVECAMPAIGN_APPOINTMENT_SIGNALS_ENABLED` false
- `ACTIVECAMPAIGN_CALL_SIGNALS_ENABLED` false
- `ACTIVE_CAMPAIGN_COUPONS_EXPIRING_ENABLED` false

PHPUnit fuerza integración y tags de abandono en false.

## Bitácoras previas

| Estructura | Cobertura |
|---|---|
| `activecampaign_dispatches` | Solo outbox carrito/lab/cupones |
| `laravel.log` | Mensajes `AC:` no estructurados |
| `failed_jobs` | Jobs que agotan reintentos |
| `customers.cart_abandoned_tagged_at` | Dedup legacy de abandono |
| Monitor `Jobs ActiveCampaign` | Lee dispatches, no HTTP de jobs legacy |

## Carritos abandonados

Hay dos flujos mutuamente excluyentes:

**Legacy (default):** comando `activecampaign:tag-abandoned-carts`, umbral `ACTIVE_CAMPAIGN_CART_ABANDONED_MINUTES` default 60, mínimo 10. Dedup con `customers.cart_abandoned_tagged_at`. Excluye si hay compra posterior. Tag 20. No corre si outbox ON.

**Moderno:** `carts:detect-abandonment` + `CartAbandonmentService`, umbral `CARTS_ABANDONED_AFTER_MINUTES` default 30. El envío a AC solo ocurre si outbox ON. Dedup por episodio `cart:{id}:abandoned:episode:{n}`.

Al concretar compra, el flujo moderno puede emitir `cart_recovered` / `cart_completed`. Quitar el tag abandoned requiere `ACTIVECAMPAIGN_CART_TAG_REMOVE_ENABLED`.

## Admin existente

- Menú Monitoreo → `Jobs ActiveCampaign` (`/admin/activecampaign-jobs`)
- Marketing Intelligence bajo `/admin/activecampaign/*`
- Permiso `activecampaign.manage`
- Jobs también visible con `logs-general.manage`

## Timezone

`config/app.php` usa `APP_TIMEZONE` default UTC. El monitor presenta horario `America/Mexico_City`.
