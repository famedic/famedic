# Diseño UX

Ruta: `/admin/active-campaign-monitor`

Pestañas por query `tab`:

1. `dashboard`
2. `logs`
3. `catalog`
4. `errors`
5. `configuration`

## Principios

- Componentes Catalyst + Tailwind ya usados en Jobs ActiveCampaign
- Gráficas Recharts, ya presentes en el proyecto
- Filtros compactos, badges de estado, sin payloads en el listado
- Detalle en panel lateral con pestañas Resumen / Información enviada / Respuesta / Trazabilidad
- JSON mostrado como texto, nunca como HTML
- Aviso explícito de sanitización

## Menú

Monitoreo → **Monitor ActiveCampaign**, junto a **Jobs ActiveCampaign**. El monitor de jobs se conserva.

## Permiso

Backend: `activecampaign.manage`. El frontend no es la única barrera.
