# A09–A11 — evidencia QA histórica reutilizable

Esta evidencia está vinculada como antecedente y no acredita el candidato
`84701921 / da6fddd5d363eaf2dd83f0cc0378fd3374935151`.

| Caso | Folio/registro | Release/SHA de la evidencia | Aserciones aprobadas | Estado para el candidato actual |
|---|---|---|---|---|
| A09 | IT-0077 / EV-0157 | `84158829 / 17823d4f` | HTTP 202; forma uniforme comparable con A08; sin SMS real; respuesta pública sin datos protegidos | Revalidar en `84701921` |
| A10 | IT-0077 / EV-0157 | `84158829 / 17823d4f` | HTTP 200; Bearer; `otp_verified=true`; `assurance_level=otp_verified` | Revalidar en `84701921` |
| A10r | IT-0077 / EV-0157 | `84158829 / 17823d4f` | HTTP 200 en `memberships/status` | Observación: el estado no quedó fijado a `none`; revalidar |
| A11a | IT-0077 / EV-0157; soporte IT-0089 / EV-0170 | `84158829 / 17823d4f`; soporte `84232369 / 9af5dfc6` | HTTP 422 `INVALID_CODE`; challenge no consumido antes del intento inválido | Revalidar en `84701921` |
| A11b | IT-0077 / EV-0157 | `84158829 / 17823d4f` | HTTP 422 `CODE_ALREADY_USED`; reutilización rechazada | Revalidar en `84701921` |
| A11c | IT-0089 / EV-0170 | `84232369 / 9af5dfc6` | HTTP 422 `CODE_EXPIRED`; challenge distinto, no consumido y vencido por TTL; 5/5 aserciones | Revalidar en `84701921`; la aserción fue añadida al runner filtrado, no a la colección oficial |

INT-028–INT-032 documentan correcciones del provisioner, emisor OTP,
expiración y arnés; no son por sí mismos folios de ejecución de A09–A11.
No se encontraron resultados sanitizados de esos frentes sobre el SHA actual.

## Requisitos de una ventana mínima nueva

- A09: teléfono QA no registrado y referencia A08 en el mismo candidato; no requiere OTP si solo se compara la forma pública.
- A10/A10r: titular QA, delegación vigente, acceso OTP y lectura de `memberships/status` con el Bearer emitido.
- A11a/A11b: autorización de intento incorrecto y reutilización del mismo challenge.
- A11c: challenge diferente, no consumido, espera de expiración natural y aserción explícita `CODE_EXPIRED`.
- Custodia/revocación y evidencia sanitizada por caso; sin exponer SMS, OTP, Bearer ni teléfonos.
