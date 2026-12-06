# Plan selectivo de cierre Batch 2

## Alcance

Plan preparado para `84701921 / da6fddd5d363eaf2dd83f0cc0378fd3374935151`.
No ejecuta staging ni abre una ventana. El corte histórico `39/45` permanece
sin cambios hasta que cada corrida tenga evidencia individual.

## B06 — cambio controlado de precio

- Fixture: estudio B06 aislado, precio inicial `P1`; snapshot de catálogo y
  carrito antes de la consulta.
- Secuencia: lectura de catálogo (`P1`), mutación autorizada del mismo fixture
  a `P2`, alta de carrito, readback y comparación explícita `P1 != P2`.
- Aserciones: consulta HTTP 200 con `P1`; alta HTTP 201; el catálogo se
  cambia de forma controlada a `P2`; el alta y su readback deben conservar
  exactamente `P2`; no se acepta únicamente que consulta y readback devuelvan
  el mismo valor.
- Limpieza: retirar por `cart_item_id`, restaurar el precio original por ID y
  verificar carrito y catálogo contra snapshot. Si falla una fase, conservar
  ledger y no reintentar el POST sin readback.

## R02/R03 — step-up y documento propio

- Fixtures: pedido propio con resultado disponible y factura propia; titular
  `native_primary`; baseline de documentos, ligas y grants.
- R02b: lectura de metadatos propios HTTP 200 y ownership verdadero.
- R02c: descarga previa HTTP 403 con `STEP_UP_REQUIRED`; solicitar OTP sólo
  después de esa aserción; verificar request/verify, grant, liga segura y
  descarga final del resultado propio. Otro titular debe continuar rechazado.
- R03b: lectura de factura propia HTTP 200; step-up de factura separado de R02;
  grant y descarga PDF propia, sin reutilizar liga o grant de resultados.
- Limpieza: revocar PAT, grants y ligas de la ventana; verificar baseline de
  pedidos, resultados, facturas, citas y drafts. OTP, Bearer, ligas y contenido
  clínico quedan fuera de logs y evidencia.

## B19 — condición opcional

Incluir sólo con una alta médica válida HTTP 201. El fixture debe ser
`membership_none`, y el readback debe demostrar que el carrito de laboratorio
conserva sus líneas e IDs originales; el 409 histórico se conserva como
antecedente y no acredita este requisito de cierre.

## B21/B21r — condición opcional

Incluir B21r si no puede vincularse el mismo `medical_item_id` antes y después
del DELETE de la línea de laboratorio. Fixture requerido: línea médica
preexistente `native_medical_line_preexisting`, snapshot de ID/estado, ledger y
carrito cuyo ownership sea del titular. Aserciones: exactamente una línea
médica antes y después, mismo ID y estado; DELETE sólo del `lab_item_id` de la
corrida; baseline restaurado.

## B23 — decisión de QA

No ejecutar como parte de esta ventana. QA debe decidir si acepta la evidencia
funcional histórica sin snapshot individual de capacidades del PAT, o exigir
una nueva corrida con binding, scopes, TTL, ledger y revocación trazables. B24
queda fuera del alcance.

## Gate común antes de staging

Verificar release/SHA, autorización específica, namespace libre, fixture
aislado, custody dry-run, baseline y ventana suficiente para limpieza. Acreditar
una fila sólo con HTTP, aserciones, evidencia de ownership y cierre verificable.

## Checklist canónico previo a la ventana

Las 45 filas se trazan a S01–S16. `LISTO` significa que la evidencia o el
preflight permite ejecutar/cerrar el caso sin resolver una dependencia adicional;
`BLOQUEADO` identifica la condición exacta que impide la corrida. El antecedente
`39/45` no se usa como conteo vigente.

| ID | S | Fixture/precondición | Evidencia esperada | Limpieza | Estado |
|---|---|---|---|---|---|
| A01 | S01 | ATIX teléfono registrado | 202 `recognized_unverified` | ledger ATIX, revocación | LISTO |
| A02 | S02 | ATIX teléfono no registrado | 202, privacidad sin enumeración | ledger ATIX, revocación | LISTO |
| A03 | S01 | firma HMAC inválida | 401 `ATIX_SIGNATURE_INVALID` | sin persistencia | LISTO |
| A04 | S01 | timestamp HMAC vencido | 401 `ATIX_TIMESTAMP_EXPIRED` | sin persistencia | LISTO |
| A05 | S01 | nonce repetido | 202 seguido de 409 `ATIX_NONCE_REPLAY` | ledger/nonce de prueba | LISTO |
| A06 | S01 | mismo evento e Idempotency-Key | 202 sin segundo registro | ledger ATIX | LISTO |
| A07 | S02 | payload ATIX inválido | 422 `VALIDATION_ERROR` | sin persistencia | LISTO |
| A08 | S03 | titular reconocido y challenge | 202, challenge válido | revocar emisor y accesos | LISTO |
| A09 | S03 | teléfono sintético no registrado | 202 uniforme, sin envío al número | revocar emisor | LISTO |
| A10 | S03 | challenge válido y OTP manual | 200, `otp_verified=true`, Bearer | revocar Bearer/emisor | LISTO |
| A11 | S03 | OTP incorrecto/vencido/reutilizado | códigos contractuales `INVALID_CODE`, `CODE_EXPIRED`, `CODE_ALREADY_USED` | revocar challenge/Bearer | LISTO |
| A12 | S03 | Bearer temporal | activo antes y 401 tras expiración/revocación | reset de acceso | LISTO |
| B01 | S04 | catálogo `catalog_available` | listado/detalle 200 y precios | borrar fixture por prefijo | LISTO |
| B02 | S05 | paquete y componentes | detalle 200, composición/precios rev7 | borrar relaciones por ledger | BLOQUEADO: falta fixture QA específico de paquete |
| B03 | S04 | precio sin referencia pública | 200, `public_price_unavailable` | borrar fixture/precio | LISTO |
| B04 | S04 | `no_savings` | 200, ahorro `0` | borrar fixture/precio | LISTO |
| B05 | S04 | `data_inconsistent` | 200, `savings_cents=null` presente | borrar fixture/precio | LISTO |
| B06 | S04 | fixture aislado P1/P2 | consulta P1, cambio controlado, alta/readback P2 | retirar ítem y restaurar P1 | BLOQUEADO: requiere apply autorizado del fixture y ventana activa |
| B07 | S06 | oferta individual | 200, oferta contractual | reset de acceso | LISTO |
| B08 | S06 | `membership_none` | 200, `none`, elegible | reset de acceso | LISTO |
| B09 | S06 | membresía individual activa | 200, `active` | reset de acceso | BLOQUEADO: falta fixture dedicado vigente |
| B10 | S06 | `membership_institutional` patrocinada | 200, `active/sponsored`, no elegible | revocar acceso | LISTO |
| B11 | S06 | membresía expirada | 200, `expired` | reset de acceso | LISTO |
| B12 | S06 | carrito médico vacío | 201 y `membership_item_id` | DELETE por ID, carrito 0 | LISTO |
| B13 | S06 | misma membresía ya agregada | 409 `MEMBERSHIP_ALREADY_IN_CART` | delta cero | LISTO |
| B14 | S06 | membresía individual activa | 409 contractual, sin línea | reset de acceso | BLOQUEADO: falta fixture aislado |
| B15 | S06 | patrocinada activa | 409 `SPONSORED_MEMBERSHIP_ACTIVE` | delta cero y revocación | LISTO |
| B16 | S06 | ítem de membresía creado | DELETE 200 y baja de inventario | carrito 0 | LISTO |
| B17 | S16 | misma intención/idempotencia | 201 replay y mismo ID | DELETE por ledger | LISTO |
| B18 | S16 | carrito médico aislado | 201 + 409, una fila, 0×500 | cleanup y baseline | LISTO |
| B19 | S07 | `membership_none`, laboratorio intacto | alta médica 201, IDs/totales de laboratorio sin cambio | DELETE médico por ID | HISTÓRICO: IT-0061 reporta 201 y cleanup, pero es otro SHA; revalidar/aceptar para 84701921 |
| B20 | S08 | estudio OLAB autorizado | 201 y readback 200 | DELETE sólo `lab_item_id` | LISTO |
| B21 | S08 | línea de laboratorio de corrida | DELETE 200, sin tocar otra línea | ledger por ID | BLOQUEADO: debe revalidarse con fixture trazable |
| B22 | S15 | farmacia suspendida | 503 `PHARMACY_SUSPENDED`, `retryable=false` | delta cero | LISTO |
| B23 | S12 | carrito médico con continuidad | 200, continuidad y `assistant_can_pay=false` | retirar recursos de corrida | BLOQUEADO: decisión QA sobre trazabilidad del PAT |
| B24 | S12 | titular y carrito médico propio | canje, reutilización y expiración contractuales | retirar línea/ligas, sin pagos | LISTO: aceptación histórica aún requiere conciliación integral |
| B25 | S14 | Leo y negativo de pagos autorizado | 403, sin liga/pago/persistencia | delta cero y revocación | LISTO |
| B26 | S06/S12 | carrito no pagado | membresía `none`, sin activación | cleanup de dependencia B12/B23 | BLOQUEADO: depende de la decisión/fixture de su antecedente |
| R01 | S09 | pedido propio | 200, pedido visible | revocar accesos | LISTO |
| R02 | S10 | resultado propio disponible | 200 metadatos; luego step-up/grant/liga/descarga | revocar grants/ligas | BLOQUEADO: EV-0202 no acredita flujo completo |
| R03 | S11 | factura propia disponible | 200 metadatos; step-up/grant/PDF | revocar grants/ligas | BLOQUEADO: falta ejecución OTP y descarga propia |
| R04 | S09 | familiar dedicado | 200, familiar vinculado | retirar sólo familiar creado | LISTO |
| R05 | S13 | estudio que requiere cita | cita confirmada y checkout habilitado | eliminar cita por ID | LISTO |
| R06 | S16 | catálogo/observabilidad | 200 y correlation ID válido | sin recurso persistente | LISTO |
| R07 | S16 | payloads de error oficiales | 422/403/401 contractuales | delta cero y revocación | LISTO |

## Auditoría de evidencia original antes de la ventana

Esta auditoría es de solo lectura. Las evidencias de otros releases no se
promueven automáticamente al candidato `84701921 / da6fddd5d363eaf2dd83f0cc0378fd3374935151`.

| ID | Ruta y folio localizado | Release/SHA | Resultado observado | Limpieza/readback | Falta o decisión |
|---|---|---|---|---|---|
| B02 | `RC2-Control/02-evidencias/IT-0003_20261117-1540/EV-0010_B02-B02r-QA/LEEME.md`; `QA-202611171541-B02-f4ae` | `83267303 / f4ae003773d03bfb4b52625da7dd27fdd911725b` | B02/B02r HTTP 200, `item_type=package`, marca, precios, ahorro y detalle consistentes; 13/13 aserciones | 2 solicitudes, sin escrituras funcionales residuales; exit 0 | `composition_status=incomplete` fue informativo. El contrato rev7 no exige validar componentes; falta sólo decisión de QA sobre reutilización en el SHA vigente. |
| B09 | `RC2-Control/02-evidencias/IT-0061_20261123-functional-window/RESULTADOS-FUNCIONAL-IT0061.md` y `Fase-B-B01-B26.log`; no se ve folio QA individual | `83773099 / e2ff4365cda5df6cbef605e97414d1f071ddf9a5` | HTTP 403 donde se esperaba 200 `active/individual`; el `TypeError` fue derivado del rechazo | No hubo alta; reset de acceso de la ventana reportado y `pat_count=0` | Requiere fixture individual dedicado y revalidación o aceptación formal; no es PASS del candidato. |
| B14 | Misma ruta IT-0061; no se ve folio QA individual | `83773099 / e2ff4365cda5df6cbef605e97414d1f071ddf9a5` | HTTP 403 `CONSUMER_NOT_AUTHORIZED` donde se esperaba 409 `MEMBERSHIP_ALREADY_ACTIVE`; no hubo persistencia | Delta cero por ausencia de POST aceptado; accesos reseteados | Requiere fixture individual aislado y revalidación contractual; no es PASS del candidato. |
| B23 | `RESULTADOS-FUNCIONAL-IT0061.md` (B23 NOT RUN por falta de `bearer_none`/estado) y antecedente histórico citado en matriz `RESULTADOS-RETEST-B23-20261124.md` | Histórico `83906347 / aeb8c58cee8a83dbddc87ac471c99d56e82216c1` | El retest histórico reporta HTTP 200, continuidad y cleanup PASS, pero sin snapshot individual de capacidades del PAT | Cleanup histórico reportado; trazabilidad del PAT incompleta | QA/Leo debe aceptar la limitación o exigir nueva corrida con binding, scopes, TTL, ledger y revocación individual. B24 candidato documentado en la matriz no sustituye esa decisión. |
| B24 | `docs/Akubica/v1.3.0/evidence-b24-medical-continuity-qa-20261203.md` en PR #117; no se localizó el original con ese nombre en `RC2-Control/02-evidencias` | `84701921 / da6fddd5d363eaf2dd83f0cc0378fd3374935151` | HTTP 201 de línea temporal; `checkout/prepare` 200 con `assistant_can_pay=false`; canje, rechazo de reutilización y segunda liga expirada | DELETE 200; carrito 13 `1→0`; carrito 878 intacto; sin compra/pago; custodia revocada | Falta conservar/localizar el artefacto original y cerrar la aceptación integral; la evidencia sanitizada vinculada al PR sí cubre el resultado descrito. |
| B26 | `RESULTADOS-FUNCIONAL-IT0061.md` (NOT RUN por falta de `bearer_none`) | `83773099 / e2ff4365cda5df6cbef605e97414d1f071ddf9a5` | No se obtuvo el readback posterior del mismo titular | Sin recurso funcional ejecutado; reset general de acceso reportado | Falta el readback candidato que muestre `status=none` y `expires_at=null` después de preparar el carrito sin pagar, con vínculo al titular y cleanup por ID. |

### Decisiones de alcance aún no registradas

- `BLQ-A1-01`: se conserva la decisión pendiente sobre los 3,873 candidatos,
  1,301 ambiguos y 5 sin fuente; no se autoriza backfill unilateral.
- `AJ-B`: la decisión sobre `requires_appointment` y su efecto contractual
  sigue pendiente de QA/Leo.
- Los 98 fallos históricos permanecen como hallazgos históricos; no hay una
  decisión registrada que los reclassifique o los cierre para esta entrega.
- Por tanto, `39/45` es sólo antecedente histórico y no un conteo vigente.

## Preflight de solo lectura — 2026-12-03 16:05 America/Mexico_City

- Candidato verificado: `staging.famedic.com.mx`, release `84701921`,
  `REVISION`/inventario `verified` y SHA
  `da6fddd5d363eaf2dd83f0cc0378fd3374935151`.
- Folio preparado: `QA-B2-CIERRE-SELECTIVO-20261203-01`, ventana
  `17:00:00–19:00:00 America/Mexico_City`, TTL máximo 45 minutos. A11c
  conserva el registro activo hasta su cierre; no se emitieron accesos,
  challenges ni SMS durante este preflight.
- B06: el dry-run de precios fue correcto, pero el fixture no existe aún;
  requiere `apply` dentro del folio activo. El runner queda preparado para
  snapshot P1, cambio P2, alta/readback y restauración por ID.
- R02/R03: el plan exige `native_primary`, pedido/resultado y factura propios;
  EV-0202 sólo acredita lecturas. El prompt oculto WSL queda reservado para
  los OTP, pero no se solicita SMS antes de activar el folio y comprobar que
  el operador está frente a la terminal.
- B19: el reporte IT-0061 sí observó alta médica HTTP 201 y eliminación del
  elemento sintético, pero no es el candidato vigente; la ventana debe
  comprobar además que las líneas del carrito de laboratorio permanecen sin
  cambios.
- B21/B21r: el fixture trazable y la comparación de `medical_item_id`/estado
  antes y después del DELETE son obligatorios; el materializador y el ledger
  deben operar sólo en el namespace de la nueva corrida.
- B23 queda fuera de ejecución hasta decisión de QA/Leo sobre la trazabilidad
  individual del PAT. B24 no se repite en esta ventana; su evidencia del
  candidato permanece separada y no resuelve la decisión de B23.

## Preparación de solo lectura B09–B14 y B23–B26

Preflight remoto ejecutado el `2026-12-03 16:05 America/Mexico_City`, sin
`apply`, custodia, POST, reset ni emisión de SMS:

- Sitio activo: `/home/forge/famedic-otp.on-forge.com/releases/84701921`.
- `REVISION` e inventario: `da6fddd5d363eaf2dd83f0cc0378fd3374935151`,
  `status=verified`.
- `uat-access --dry-run` para `functional-window-2-memberships` y
  `functional-window-2`: `status=ok`, `operator_authorized=true`, sin llamadas
  externas, SMS, correo, pagos ni credenciales en salida. El cálculo de
  expiración queda dentro del máximo de 45 minutos.
- El dry-run de `uat-fixtures-r04r05` para el namespace dedicado devuelve
  `status=ok` y sólo describe appointments para primary/foreign; no creó
  registros. La limpieza prevista es por IDs del inventario/manifiesto y debe
  retirar únicamente recursos de la ventana.

| Bloque | Estado de preparación | Bloqueo exacto | Limpieza preparada |
|---|---|---|---|
| B09→B14 | `READY_FOR_WINDOW / BLOCKED_CONTRACT_STATE` | El dry-run entrega `native_membership_regular` y bindings, pero no prueba `active/individual` ni el 409 `MEMBERSHIP_ALREADY_ACTIVE`; el reporte histórico observó 403. B09 y B14 deben ejecutarse juntos o con un fixture individual vigente. | B09: revocar sólo el alias temporal. B14: comprobar delta cero y eliminar únicamente un ID del ledger si existiera; no usar reset general de fixtures. |
| B23 | `READY_FOR_DECISION / BLOCKED_PAT_TRACEABILITY` | Falta decisión QA/Leo sobre aceptar el pase histórico sin snapshot individual de scopes/binding/PAT. | Retirar sólo recursos inventariados, revocar alias y verificar checkout/baseline; B24 queda fuera del cleanup de B23. |
| B24 | `EVIDENCE_AVAILABLE / ACCEPTANCE_PENDING` | La evidencia del candidato está vinculada en el PR, pero el original no fue localizado bajo `RC2-Control/02-evidencias`; no repetir mientras no se requiera aceptación formal. | La evidencia reporta DELETE de la línea temporal, carrito 13 restaurado, carrito 878 intacto y revocación. |
| B25 | `PASS_QA_HISTORICAL` | Sin bloqueo funcional conocido; no repetir en esta ventana selectiva. | Delta cero y revocación ya verificados por su folio histórico. |
| B26 | `BLOCKED_READBACK` | Falta el readback del mismo titular que demuestre `status=none` y `expires_at=null` después de preparar el carrito sin pagar. | Sólo cleanup por IDs de la dependencia B12/B23; conservar cualquier manifiesto hasta readback final. |

La ejecución de las 17:00 conserva exclusivamente el alcance del folio
`QA-B2-CIERRE-SELECTIVO-20261203-01`; estos dry-runs no lo amplían ni abren
accesos anticipadamente.

### Aceptaciones y decisiones pendientes

- Las evidencias de releases anteriores sólo pueden reutilizarse como
  `PASS_QA histórico` hasta que QA confirme su aplicabilidad al candidato
  `84701921 / da6fddd5d363eaf2dd83f0cc0378fd3374935151`; no incrementan el
  conteo vigente automáticamente.
- B23 requiere una decisión explícita de QA/Leo: aceptar la evidencia funcional
  sin snapshot individual de capacidades del PAT, o exigir una nueva corrida con
  binding, scopes, TTL, ledger y revocación trazables.
- El cierre integral aún requiere B06, B19, B21/B21r y el flujo completo R02/R03;
  B02, B09, B14 y B26 conservan sus dependencias documentadas. B24 permanece
  separado de la ventana selectiva y no se usa para cerrar el incidente histórico.
