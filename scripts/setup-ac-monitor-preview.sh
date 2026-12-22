#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

echo "Creando base aislada famedic_ac_monitor_preview..."
docker compose exec -T mysql mysql -uroot -proot -e "CREATE DATABASE IF NOT EXISTS famedic_ac_monitor_preview CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON famedic_ac_monitor_preview.* TO 'famedic'@'%'; FLUSH PRIVILEGES;"

echo "Migrando solo esa base (no toca famedic)..."
docker compose exec -T \
  -e DB_DATABASE=famedic_ac_monitor_preview \
  -e ACTIVE_CAMPAIGN_ENABLED=false \
  -e ACTIVE_CAMPAIGN_MONITOR_ENABLED=true \
  app php artisan migrate --force --no-interaction

echo "Sembrando datos sintéticos y admin de preview..."
docker compose exec -T \
  -e DB_DATABASE=famedic_ac_monitor_preview \
  -e ACTIVE_CAMPAIGN_ENABLED=false \
  -e ACTIVE_CAMPAIGN_MONITOR_ENABLED=true \
  app php artisan activecampaign:seed-monitor-preview --force --with-admin
