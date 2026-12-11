# ATIX A01–A07 — evidencia QA sanitizada

- Folio: `QA-B2-ATIX-A01-A07-20261203-01`
- Ambiente: `staging.famedic.com.mx`
- Ventana: `2026-12-03 12:05:54–14:05:54 America/Mexico_City`
- Release/SHA: `84701921 / da6fddd5d363eaf2dd83f0cc0378fd3374935151`
- Newman: `6.2.3`, código de salida `0`
- Guardas: host HTTPS, release/SHA, colección y `qa_writes_authorized=1` verificadas
- Custodia: cuatro insumos privados recibidos en memoria; valores omitidos
- Gate posterior: sin cambios; accesos temporales sin residuos

## Resultado por subcaso

| Subcaso | Resultado | Aserciones relevantes |
|---|---|---|
| A01 | PASS_QA | HTTP 202; `recognized_unverified`; sin Bearer/OTP; correlation ID presente |
| A02 | PASS_QA | HTTP 202; respuesta sin datos protegidos; teléfono no registrado |
| A03 | PASS_QA | HTTP 401; `ATIX_SIGNATURE_INVALID`; respuesta tipada |
| A04 | PASS_QA | HTTP 401; `ATIX_TIMESTAMP_EXPIRED`; respuesta tipada |
| A05a | PASS_QA | HTTP 202; primer uso del nonce |
| A05b | PASS_QA | HTTP 409; `ATIX_NONCE_REPLAY` |
| A06a | PASS_QA | HTTP 202; primera operación idempotente |
| A06b | PASS_QA | HTTP 202; nonce nuevo, sin duplicación contractual |
| A07 | PASS_QA | HTTP 422; error tipado de validación |

Se ejecutaron 9 subcasos y 37 aserciones, todos aprobados. A05 y A06 se
concilian como casos canónicos únicos. A08–A11 quedaron fuera de alcance.
La evidencia sanitizada omitió HMAC, key ID, teléfonos, tokens, OTP y valores
de correlation ID.

Evidencia operativa sanitizada local: `RC2-Control/02-evidencias/IT-0066_20261203-1227_EV-0148-atix-a01-a07-c3a3f0d8/`.
Hash del manifiesto `SHA256SUMS`: `3e514c4bc294148715cfbd101ea27923e41f4a365c784772260f2fdc33a51535`.
