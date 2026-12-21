# Riesgos y brechas detectadas

## Integración actual

1. El registro web no consulta `ACTIVE_CAMPAIGN_ENABLED`.
2. `newRegistration` envía sexo y fecha de nacimiento.
3. Laboratorio envía nombre de paciente y nombres de estudios a una plataforma de marketing.
4. Jobs legacy no usan la cola `activecampaign`.
5. `SendContactToActiveCampaignJob` está roto y sin dispatch.
6. Tag 21 de membresía no se quita al aplicar tag 22.
7. Tag de registro se reaplica en jobs de laboratorio.
8. `trackEvent()` depende de una clave de config inexistente.
9. Site tracking de navegador no queda en la bitácora HTTP.
10. Automatizaciones internas de ActiveCampaign no son verificables desde FAMEDIC.
11. `ACTIVE_CAMPAIGN_TAG_REGISTRO_WEB` está en config y no se usa.
12. `FM-Autorizacion-Pendiente` está configurado sin dispatch de envío confirmado.

## Monitor

1. Cobertura de GET administrativos omitida a propósito.
2. Jobs legacy sin contexto de entidad si el listener no puede leer el payload.
3. Dashboard agrupa timestamps en PHP; con volúmenes muy altos convendrá agregar en SQL.
4. La retención destructiva no está activada.
5. La base local restaurada no se migró; la UI local requiere base aislada o autorización.

## Decisiones pendientes

- Aprobar periodos de retención.
- Decidir si el registro debe respetar `ACTIVE_CAMPAIGN_ENABLED`.
- Evaluar si estudios e indicaciones deben seguir enviándose a ActiveCampaign.
- Reenvío manual: fuera de alcance.
