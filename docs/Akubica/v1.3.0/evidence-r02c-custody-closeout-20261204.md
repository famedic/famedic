# R02c — cierre de custodia por folio

## Identificación

- Folio: `QA-B2-CIERRE-SELECTIVO-20261203-01`.
- SHA observado en `REVISION`: `da6fddd5d363eaf2dd83f0cc0378fd3374935151`.
- Release servido por `current` durante el readback: `84805018`.
- Alcance: únicamente la custodia temporal del intento R02c; sin reset de
  fixtures.

## Readback inicial

La consulta sanitizada de Laravel encontró una custodia `active` con el folio
exacto, usuario/cliente `12983/13611` y eventos `prepare/apply`. La atribución
por folio e IDs fue inequívoca. No se expusieron teléfonos, credenciales,
OTP, tokens ni ligas.

## Revocación y readback final

Se ejecutó únicamente el procedimiento oficial:

```text
php artisan qa:phone-custody --restore \
  --authorization-ref=QA-B2-CIERRE-SELECTIVO-20261203-01
```

Resultado sanitizado: `status=restored`, `changed=true`, identidad original
restaurada y estado de verificación restaurado. El readback posterior mostró
`status=restored`, el mismo folio, usuario/cliente `12983/13611` y eventos
`prepare/apply/restore`.

No se ejecutó `uat-fixtures --reset`, no se modificaron fixtures y no se
afectaron otros folios o escenarios. La custodia de R02c quedó cerrada; el
resultado funcional de R02c permanece `PASS_LOCAL / BLOCKED_STAGING_OTP` y no
se suma a `PASS_QA`.

## Observación de candidato

El directorio `current` resolvió al release `84805018`, mientras `REVISION`
conservó el SHA esperado. Esta diferencia queda registrada para diagnóstico
del despliegue; no impidió el cierre acotado de la custodia porque el comando
de restore validó el folio y el ownership por ID.
