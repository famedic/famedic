# Arquitectura de monitoreo

## Punto de instrumentación

El punto central es el cliente HTTP de `ActiveCampaignService`. `client()` ahora devuelve `ActiveCampaignMonitoredHttpClient`, que:

1. Ejecuta la misma solicitud Laravel HTTP.
2. Mide duración.
3. Sanitiza request/response.
4. Persiste la bitácora.
5. Relanza cualquier excepción original.

`trackcmp.net` también pasa por `postForm()` del mismo cliente.

Las lecturas GET administrativas **no** se registran salvo que exista contexto de un evento de escritura. Así se evita inundar la bitácora con Marketing Intelligence.

## Contexto de negocio

`ActiveCampaignMonitorContext` es una pila por request/job:

- Jobs ActiveCampaign: listener `BindActiveCampaignMonitorContext` en `JobProcessing` / `JobProcessed` / `JobFailed`.
- Registro web: `newRegistration()` abre contexto `user_registered`.
- Pagos: `ActiveCampaignPaymentDriver` abre contexto `payment_approved` / `payment_declined`.

Un evento de negocio tiene un `correlation_id`. Cada HTTP es una fila distinta. Los reintentos incrementan `attempt` y no crean un evento de negocio nuevo.

## Omisiones

Cuando no hay HTTP porque una regla lo impide, se registra `record_kind=skipped`:

- `ActiveCampaignDispatchService::markSkipped`
- `SendCartAbandonedToActiveCampaignJob` si el flag está apagado
- `SendCartAddedToActiveCampaignJob` fuera de production
- `trackEvent` deshabilitado
- error técnico de pago sin sync

## Fallo de la bitácora

`ActiveCampaignActivityRecorder::safe()` captura cualquier error, escribe un warning sanitizado y **no** altera el resultado del envío original.

## Estados

- `pending`, `processing`, `successful`, `failed`, `skipped`, `retrying`, `uncertain`

Clasificación de resultado:

- `api_accepted`: HTTP 2xx
- `contact_update_confirmed`: 2xx con `contact.id`
- `business_error`: 2xx con `errors`
- `http_4xx` / `http_5xx` / `auth_failed` / `rate_limited`
- `timeout` / `connection_error`
- `skipped_by_rule`

HTTP 2xx **no** acredita que ActiveCampaign haya ejecutado una automatización interna.

## Activación

`ACTIVE_CAMPAIGN_MONITOR_ENABLED` default true. Si las tablas no existen, no registra y la integración sigue igual.
