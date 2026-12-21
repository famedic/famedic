# Resumen ejecutivo — Monitor ActiveCampaign

Se implementó el módulo administrativo **Monitor ActiveCampaign** para dar trazabilidad a los envíos de FAMEDIC hacia ActiveCampaign, sin cambiar el comportamiento de la integración.

## Qué quedó listo

- Diagnóstico e inventario de la integración actual
- Bitácora sanitizada de solicitudes, respuestas y omisiones
- Distinción entre evento de negocio, solicitud HTTP e intento
- Dashboard, bitácora, catálogo, errores y configuración de solo lectura
- Menú **Monitoreo → Monitor ActiveCampaign**
- Pruebas automatizadas del monitor y regresiones relacionadas

## Qué no se hizo

- No se llamó a la API real de ActiveCampaign
- No se habilitaron flags de envío apagados
- No se hizo commit, push ni despliegue
- No se importaron logs históricos
- No se sembraron datos sintéticos en `famedic`

## Acceso

`http://127.0.0.1:8080/admin/active-campaign-monitor`  
Permiso: `activecampaign.manage`  
Menú: **Monitoreo → Monitor ActiveCampaign**

La captura en `famedic` empieza desde que existen las tablas del monitor (hoy vacías) y `ACTIVE_CAMPAIGN_MONITOR_ENABLED=true`. La demostración con datos sintéticos está en `famedic_ac_monitor_preview`.
