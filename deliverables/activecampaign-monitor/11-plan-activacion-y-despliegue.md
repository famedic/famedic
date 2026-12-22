# Plan de activación y despliegue

## URLs locales

- App principal (base `famedic`): [http://127.0.0.1:8080/admin/active-campaign-monitor](http://127.0.0.1:8080/admin/active-campaign-monitor)
- Preview aislada (datos sintéticos, puerto 8082): [http://127.0.0.1:8082/admin/active-campaign-monitor](http://127.0.0.1:8082/admin/active-campaign-monitor)
- Menú: **Monitoreo → Monitor ActiveCampaign**, junto a **Jobs ActiveCampaign**
- Permiso: `activecampaign.manage`
- Confirmación de contraseña: el grupo `/admin` usa `password.confirm`

## Estado de bases

| Base | Monitor tables | Datos |
|---|---|---|
| `famedic` | Sí (vacías: 0 logs / 0 events) | Respaldo intacto de negocio; no se sembraron datos sintéticos |
| `famedic_ac_monitor_preview` | Sí | 9 registros `synthetic_preview` + admin de demo |

La captura en `famedic` comienza **a partir de ahora**, cuando exista una operación instrumentada, con `ACTIVE_CAMPAIGN_MONITOR_ENABLED=true`. No hay histórico importado.

## Comandos de la base aislada (ya ejecutados)

```bash
bash scripts/setup-ac-monitor-preview.sh
```

Equivalente:

```bash
docker compose exec -T mysql mysql -uroot -proot -e "CREATE DATABASE IF NOT EXISTS famedic_ac_monitor_preview CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON famedic_ac_monitor_preview.* TO 'famedic'@'%'; FLUSH PRIVILEGES;"

docker compose exec -T \
  -e DB_DATABASE=famedic_ac_monitor_preview \
  -e ACTIVE_CAMPAIGN_ENABLED=false \
  -e ACTIVE_CAMPAIGN_MONITOR_ENABLED=true \
  app php artisan migrate --force --no-interaction

docker compose exec -T \
  -e DB_DATABASE=famedic_ac_monitor_preview \
  -e ACTIVE_CAMPAIGN_ENABLED=false \
  -e ACTIVE_CAMPAIGN_MONITOR_ENABLED=true \
  app php artisan activecampaign:seed-monitor-preview --force --with-admin
```

Admin sintético **solo en preview**: `ac-monitor-preview@famedic.test` / `password`

Levantar el servidor preview (si no está arriba):

```bash
docker compose run --rm -d --name famedic-ac-monitor-preview \
  -p 8082:8082 \
  -e DB_DATABASE=famedic_ac_monitor_preview \
  -e ACTIVE_CAMPAIGN_ENABLED=false \
  -e ACTIVE_CAMPAIGN_MONITOR_ENABLED=true \
  -e APP_URL=http://127.0.0.1:8082 \
  app php artisan serve --host=0.0.0.0 --port=8082
```

Detener:

```bash
docker stop famedic-ac-monitor-preview
```

## Variables recomendadas

| Variable | Local | Staging | Producción |
|---|---|---|---|
| `ACTIVE_CAMPAIGN_MONITOR_ENABLED` | `true` | `true` | `true` cuando se autorice la captura |
| `ACTIVE_CAMPAIGN_MONITOR_RETENTION_DAYS` | `90` | `90` | `90` (aprobar antes de `--force`) |
| `ACTIVE_CAMPAIGN_MONITOR_METRICS_RETENTION_DAYS` | `365` | `365` | `365` |
| `ACTIVE_CAMPAIGN_ENABLED` | no cambiar | no cambiar | no cambiar |
| `ACTIVECAMPAIGN_TAG_ABANDONED_CARTS_ENABLED` | preservar valor actual | preservar | preservar |
| `ACTIVECAMPAIGN_CART_OUTBOX_ENABLED` | preservar valor actual | preservar | preservar |

El monitor **no habilita envíos**. Si las tablas no existen, no registra y no altera la integración.

No mostrar API keys en el administrador. No se agregaron reintentos HTTP nuevos.

## Validación en tu navegador (8080)

1. Entra con tu administrador (permiso `activecampaign.manage`).
2. Confirma tu contraseña en `/confirm-password`.
3. Abre **Monitoreo → Monitor ActiveCampaign**.
4. En `famedic` verás catálogo y configuración; la bitácora estará vacía hasta el primer envío real o job omitido.

No uses el admin sintético contra `famedic`. No mezcles `synthetic_preview` con actividad real.

## Producción

1. Desplegar código.
2. Migrar.
3. Verificar que los envíos existentes no cambian.
4. Confirmar captura.
5. Aprobar retención antes de `activecampaign:prune-activity-logs --force`.

No se hizo commit, push ni despliegue.
