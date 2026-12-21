# Guía operativa del administrador

## Acceso

1. Inicia sesión como administrador con permiso `activecampaign.manage`.
2. Abre **Monitoreo → Monitor ActiveCampaign**.
3. URL: `/admin/active-campaign-monitor`

`Jobs ActiveCampaign` sigue disponible para el outbox.

## Dashboard

Muestra la actividad del periodo en horario de Ciudad de México.

- Eventos de negocio: correlation IDs únicos
- Solicitudes enviadas: solo HTTP reales
- Omitidas: reglas o configuración que impidieron el envío
- Reintentos: solicitudes con intento > 1

## Bitácora

Filtra por periodo, estado, cliente, correlation ID u otros identificadores. **Ver** abre el panel lateral.

El JSON está sanitizado. Un HTTP 2xx significa que la API aceptó la solicitud, no que se disparó una automatización dentro de ActiveCampaign.

## Eventos y triggers

Catálogo del código. Cero ejecuciones observadas **no** significa que el evento esté inactivo: puede no haber ocurrido desde el inicio de captura.

## Errores

Agrupa fallos e incertidumbres. No hay botón de reenvío.

## Configuración

Solo lectura. Nunca muestra tokens.

## Exportación

Desde Bitácora → Exportar CSV. Respeta filtros, sanitización y límite de filas.
