# Modelo de datos y retención

## Por qué dos tablas de detalle

- `active_campaign_activity_events`: un registro por evento de negocio / correlation_id.
- `active_campaign_activity_logs`: solicitudes HTTP, omisiones e intentos.

Así el dashboard puede contar eventos y solicitudes por separado.

## Tablas

### `active_campaign_activity_events`

Identificación, entidad, job, intentos, estado, ambiente, motivo de omisión.

### `active_campaign_activity_logs`

Solicitud sanitizada, respuesta sanitizada, HTTP, duración, clasificación, tags/listas/fields, skip_reason.

### `active_campaign_activity_daily_metrics`

Agregados diarios sin payload personal, pensados para retención más larga.

## Índices

Fecha, estado, evento, correlation_id, entidad, customer, job, contacto AC, tipo de operación, más compuestos `(status, requested_at)`, `(business_event, requested_at)`, `(operation_type, requested_at)`.

## Retención propuesta

- 90 días de detalle sanitizado
- 365 días de métricas agregadas

Comando:

```bash
php artisan activecampaign:prune-activity-logs --dry-run
php artisan activecampaign:prune-activity-logs --force
```

Por defecto **solo simula**. No está programado en el scheduler. Requiere aprobación antes de producción.

## Históricos

`activecampaign_dispatches` y `laravel.log` tienen cobertura parcial. No se importan automáticamente. La captura real empieza cuando existan las tablas nuevas y ocurra el primer envío instrumentado.
