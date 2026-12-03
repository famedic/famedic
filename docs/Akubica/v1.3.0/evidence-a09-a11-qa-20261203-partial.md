# A09–A11 — revalidación QA parcial

- Folio: `QA-B2-A09-A11-20261203-01`
- Candidato: release `84701921` / SHA `da6fddd5d363eaf2dd83f0cc0378fd3374935151`
- Escenario: `functional-window-2-continuity`
- Evidencia local sanitizada: `RC2-Control/02-evidencias/IT-0076_20261203-1326_EV-20261203-A09-A11-v2-da6fddd5/`
- Newman: wrapper selectivo, sin reporter JSON; OTP, Bearer, teléfonos y credenciales omitidos.

## Resultado por caso

| Caso | Resultado | Evidencia sanitizada |
|---|---|---|
| A08 preparación inicial | HTTP `202`; `challenge_id` y `expires_at` válidos | Auditoría de la corrida: solicitud inicial aceptada |
| A09 | `PASS_QA` de la solicitud uniforme: HTTP `202`, mismas claves públicas que A08, sin envío al teléfono no registrado | Reporte del wrapper, 4 aserciones |
| A11a | `PASS_QA` de intento incorrecto: HTTP `422`, `INVALID_CODE` | Reporte del wrapper, 4 aserciones |
| A10 | `PASS_QA`: HTTP `200`, `otp_verified=true`, `assurance_level=otp_verified` y Bearer emitido en memoria | Reporte del wrapper, 4 aserciones |
| A10r | `PASS_QA`: HTTP `200` en `memberships/status` | Reporte del wrapper, 4 aserciones |
| A11b | `PASS_QA`: HTTP `422`, reutilización rechazada con `CODE_ALREADY_USED` | Reporte del wrapper, 4 aserciones |
| A11c | `PENDIENTE` | La segunda solicitud A08, destinada a crear el challenge distinto, recibió HTTP `429` `OTP_COOLDOWN`; no se ejecutó el intento expirado |

El `429 OTP_COOLDOWN` corresponde únicamente a la segunda solicitud A08, no a
la solicitud inicial que produjo el challenge usado por A11a/A10/A10r/A11b.
Por ello existe evidencia suficiente de la preparación inicial y de A09–A11b,
pero no de A11c ni de una expiración natural en esta ventana.

## Cierre

- Runner: exit `1` por A08 secundario/A11c no ejecutado.
- Reset oficial: `status=ok`, `deleted=25`.
- Custodia: revocada; `machine_credential` vaciada.
- Baseline: `ACCESS_STATE=NO`, manifiesto legacy `id=2` activo.
- Residuo conocido: el token de A10 conserva su expiración natural registrada,
  pero su binding quedó revocado e inutilizable; no se eliminó manualmente.
- Redacción: validada; sin OTP, Bearer, teléfonos completos, credenciales ni
  ligas en la evidencia.

A11c requiere una nueva ventana o continuación posterior al cooldown, con un
challenge distinto, no consumido, espera hasta su `expires_at` sin verificarlo
y comprobación HTTP `422 CODE_EXPIRED`.

## A11c — cierre selectivo

- Folio: `QA-B2-A11C-20261203-01`.
- Candidato: release `84701921` / SHA `da6fddd5d363eaf2dd83f0cc0378fd3374935151`.
- Ventana: `2026-12-03 15:00:00–17:00:00 America/Mexico_City`; TTL máximo de custodia: 45 minutos.
- Evidencia local sanitizada: `RC2-Control/02-evidencias/IT-0076_20261203-1513_EV-20261203-A11c-v3-da6fddd5/`.
- Preparación: un único challenge nuevo; SMS aceptado; `expires_at` observado y primera verificación posterior a la expiración natural.
- Resultado: HTTP `422`, `CODE_EXPIRED`; 4/4 aserciones; ningún otro subcaso A09–A11 fue repetido.
- Cierre: reset oficial `deleted=25`, custodia revocada, credencial vaciada, `ACCESS_STATE=NO`, manifiesto `id=2` activo y redacción validada.
- Evidencia omitió OTP, Bearer, teléfono completo, credenciales, correlation ID y contenido sensible.

A11c queda acreditado como `PASS_QA` sobre este candidato. La corrida parcial
anterior se conserva como antecedente y no se duplica en el conteo canónico.
