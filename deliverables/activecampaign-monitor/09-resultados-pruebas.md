# Resultados de pruebas

Runner: `bash scripts/run-isolated-pest.sh`  
Base: schema descartable `famedic_test_description_ia_*`  
HTTP externo: bloqueado con `Http::preventStrayRequests()` y fakes.

## Monitor

```
bash scripts/run-isolated-pest.sh \
  tests/Unit/ActiveCampaign/ActiveCampaignPayloadSanitizerTest.php \
  tests/Feature/ActiveCampaignMonitorInstrumentationTest.php \
  tests/Feature/Admin/ActiveCampaignMonitorTest.php
```

Resultado (21 dic 2026, segunda corrida de validación): **20 passed (150 assertions)**, 162.09s

Cobertura principal:

- sanitización de credenciales, datos anidados, clínicos y límites
- envío exitoso, HTTP 4xx, HTTP 200 con error de negocio
- timeout / error de conexión
- omisión por configuración
- fallo de bitácora sin alterar el servicio
- un evento con múltiples solicitudes y mismo correlation ID
- autorización, dashboard, filtros, paginación, detalle, CSV, catálogo, errores y configuración
- omisiones no cuentan como HTTP
- reintentos no duplican eventos de negocio

## Regresiones

```
bash scripts/run-isolated-pest.sh \
  tests/Feature/ActiveCampaignDashboardRegressionTest.php \
  tests/Feature/Carts/CartAbandonmentRegressionTest.php \
  tests/Feature/CartActiveCampaignOutboxTest.php \
  tests/Unit/ActiveCampaign/ActiveCampaignDispatchServiceTest.php \
  tests/Feature/ActiveCampaignLaboratoryPhase1Test.php
```

Resultado previo: **51 passed (158 assertions)**, 83.33s

Revalidación de carritos (21 dic 2026): **21 passed (66 assertions)**, 82.57s

- `tests/Feature/Carts/CartAbandonmentRegressionTest.php`
- `tests/Feature/CartActiveCampaignOutboxTest.php`

Incluye dashboard AC existente, abandono de carritos, outbox, dispatch service y compra de laboratorio.

## Baseline

No se modificaron pruebas existentes para ocultar fallos. Las regresiones ejecutadas quedaron verdes.

No se ejecutó la suite completa del repositorio por tiempo de migración; el alcance cubierto es el pedido de regresiones AC/carritos/laboratorio.
