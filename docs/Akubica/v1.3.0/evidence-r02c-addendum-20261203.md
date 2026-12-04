# Addendum R02c — Docker PASS_LOCAL y bloqueo de staging

## Identificación

- Candidato: release `84701921` / SHA `da6fddd5d363eaf2dd83f0cc0378fd3374935151`.
- Ventana declarada: `QA-B2-CIERRE-SELECTIVO-20261203-01`.
- Alcance de este addendum: únicamente R02c.
- Estado: **`PASS_LOCAL / BLOCKED_STAGING_OTP`**.

El folio anterior es el que consta en el registro de la ventana selectiva. No
se crea ni se promueve un folio nuevo con este addendum.

## Resultado en staging

El preflight de release, SHA e inventario fue consistente. El runner alcanzó
la terminal interactiva y solicitó el SMS/challenge de step-up. La custodia
temporal QA llegó a `apply` y quedó asociada al candidato; no se imprimieron
valores sensibles.

El canal OTP QA no permitió recibir/introducir el código en la terminal
operativa. Por ello no consta una verificación exitosa del challenge, ni
grant, liga segura o descarga final en staging. R02c no se acredita como
`PASS_QA`.

Estado de limpieza remota: **`UNVERIFIED_PENDING_CUSTODY_RESTORE`**. La
restauración de la custodia remota no devolvió confirmación verificable en
esta sesión; no se afirma que los accesos temporales hayan quedado revocados.
No se ejecutó un reset general ni se tocaron fixtures ajenos. Esta limitación
de trazabilidad debe resolverse antes de cerrar la ventana.

## Resultado Docker reproducible

En MySQL/Redis desechables, con Laravel y middleware reales, se ejecutó:

```text
APP_ENV=testing SCOUT_DRIVER=null FAMEDIC_RC2_LOCAL_MYSQL=1 \
FAMEDIC_REGISTERED_NATIVE_FIXTURES=1 \
FAMEDIC_RC2_ACTIVE_CAMPAIGN_FAKE=1 \
ACTIVE_CAMPAIGN_API_ENDPOINT=https://activecampaign.invalid/api/3 \
ACTIVE_CAMPAIGN_API_TOKEN=synthetic \
./vendor/bin/pest \
  tests/Feature/Api/V1/AkubicaStepUpResultsP0b1Test.php \
  tests/Feature/Api/V1/AkubicaBearerStepUpEnforcementP0b4Test.php
```

Resultado: **34 pruebas, 168 aserciones, código 0**. La corrida cubrió el
rechazo `STEP_UP_REQUIRED`, challenge/OTP sintético, grant, secure-link,
descarga, titularidad, expiración y revocación. El stack y su volumen MySQL
desechable fueron retirados después de la corrida. No se conservaron OTP,
tokens, teléfonos ni ligas firmadas.

## Accesos, challenges y limpieza

- Accesos: se aplicó custodia temporal QA para el intento de staging; la
  revocación remota no quedó confirmada y permanece pendiente de readback.
- Challenge: el runner alcanzó la solicitud de SMS/challenge; no consta
  challenge verificado ni grant emitido en staging.
- Docker: limpieza completa del stack, Redis, MySQL y volumen desechable.
- PASS_QA: no se incrementa el conteo por R02c.

## Decisión pendiente para Leo

1. **Aceptar Docker como evidencia compensatoria temporal:** conservar
   `PASS_LOCAL / BLOCKED_STAGING_OTP`, sin sumar `PASS_QA`, hasta que QA
   disponga de un canal OTP controlado y complete el readback de custodia.
2. **Exigir revalidación en staging:** abrir una ventana nueva con un canal
   OTP QA operativo, repetir el step-up, grant, liga, descarga y limpieza
   verificable. Esta opción es la recomendada para cerrar R02c como QA.

## Casos relacionados de la ventana selectiva

| Caso | Resultado real verificable en la ventana selectiva | Estado |
|---|---|---|
| R03 | No se localizó reporte de ejecución completada en esta ventana. EV-0202 solo acredita lecturas/metadatos históricos; el flujo completo sigue pendiente. | No acreditado |
| B06 | No se localizó evidencia de ejecución selectiva con cambio `P1→P2` y restauración. La evidencia disponible es histórica/local. | No acreditado |
| B19 | No se localizó alta médica `201` en la ventana selectiva. El `409 MEMBERSHIP_ALREADY_ACTIVE` histórico no satisface el criterio de alta válida. | No acreditado |
| B21/B21r | No se localizó readback de la misma línea médica antes/después del retiro en la ventana selectiva. La evidencia histórica no basta para ese criterio. | No acreditado |

Estos estados no modifican los resultados históricos de la matriz; únicamente
describen lo que está acreditado sobre la ventana selectiva y el candidato
identificado arriba.
