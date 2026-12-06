# IT-0061 — matriz consolidada por escenario

Conciliación focalizada de una ventana QA autorizada; sin cambios de código,
permisos o deploy.

## Revalidación R02c y R03b del 5 de diciembre de 2026

| Caso | Estado QA | Resultado |
|---|---|---|
| R02c | PASS_QA | Descarga del resultado propio con HTTP `200`. |
| R03b | PASS_QA | Descarga de la factura propia con HTTP `200 application/pdf`. Leo recibió `403 CONSUMER_NOT_AUTHORIZED`. |

Se restauró el teléfono original con su verificación. Se revocaron 32 accesos temporales, 3 grants y 2 ligas. El cierre dejó 0 grants y 0 ligas activos. El reset de fixtures se mantiene como seguimiento separado.

[Resultado publicado en el PR #117](https://github.com/famedic/famedic/pull/117#issuecomment-7447993160).
Queda pendiente adjuntar `r02c-r03b-staging-20261205-04.md` y registrar el folio, release y SHA del reporte.

## Decisiones de Leo para la entrega de Batch 2

| Punto | Decisión comunicada por QA | Seguimiento |
|---|---|---|
| B02 | Leo acepta la evidencia histórica para la entrega. | Leo revisará la evidencia y se repetirá la corrida si la revisión lo requiere. |
| B23 | Leo acepta la documentación para evaluación. | Conserva `PASS_QA_FUNCTIONAL / PAT_TRACEABILITY_LIMITED`. Se hará una corrida si la evaluación lo requiere. |
| BLQ-A1-01 | Eulalio Medina Barragán queda como responsable. Leo autorizó iniciar el seguimiento cuanto antes. | Conciliar los registros con su fuente y documentar la disposición de los ambiguos y sin fuente. El bloqueo sigue abierto hasta su resolución. |

AJ-B y los 98 fallos históricos siguen pendientes de decisión. B02 y B23 conservan la trazabilidad a sus releases originales.

## Alcance canónico y corte pendiente

La clasificación canónica de 45 filas es `A01–A12`, `B01–B26` y
`R01–R07`; `R08` y `X01` quedan fuera de este conteo. El corte histórico
El antecedente histórico `39/45 PASS_QA` se conserva sin recalcular ni promover automáticamente al

### Revalidación B19/B21r — candidato 84942952

La corrida conjunta de staging queda registrada como `PASS_QA` para ambos casos sobre el
release `84942952`, SHA `d145caf48812a28218fbf320aa6fdc2c565813e7`, bajo el folio
`QA-B2-B19-B21R-20261205-01` y el namespace `akubica-uat-batch2-independent-v1`.
La evidencia sanitizada está publicada en el
[comentario 7443698595](https://github.com/famedic/famedic/pull/117#issuecomment-7443698595).

| Caso | Estado | Resultado |
|---|---|---|
| B19 | PASS_QA | Alta médica HTTP `201`; la línea OLAB conserva el mismo ID en los snapshots anterior y posterior. |
| B21r | PASS_QA | DELETE de laboratorio HTTP `200`; la línea médica conserva el mismo ID y estado antes y después; cleanup por ID y revocación verificados. |

SHA vigente. La conciliación actual separa evidencia del candidato
`84701921 / da6fddd5d363eaf2dd83f0cc0378fd3374935151` de antecedentes de
otros releases.

### Revalidación B09/B14/B26 — candidato 84876981

La evidencia consolidada está en
[`evidence-b09-b14-b26-20261204.md`](evidence-b09-b14-b26-20261204.md).
Para el candidato `84876981 / a249228d258f39f980ba7c6b6803c0b571e3146e`,
los tres casos quedan registrados como `PASS_QA`: B09 HTTP `200`
`active/individual`; B14 HTTP `409 MEMBERSHIP_ALREADY_ACTIVE` sin cambio
en carrito; y B26 HTTP `200` posterior a `checkout/prepare`, con
`status=none` y `expires_at=null`. La custodia fue revocada y el baseline
quedó verificado; B26 además conserva el registro/desregistro del ID de la
línea médica y cleanup por B16.

## Estado de cierre — revalidación del 2 de diciembre de 2026

La ventana QA independiente del PR #116 acreditó B04, B05 y B21r sobre
release `84693744`, SHA `4acb21d1dc604538244fedd9ce90229b0cb36894`, en
`staging.famedic.com.mx`. Autorización
`QA-B2-PR116-INDEPENDENT-20261202-02`, de 19:28:33 a 21:28:33
`America/Mexico_City`, con TTL máximo de 45 minutos. Base del runner:
`https://staging.famedic.com.mx/api/v1`.

| Caso | Estado en este release | Resultado |
|---|---|---|
| B04 | PASS_QA | HTTP 200, `comparison_status=no_savings`, `savings_cents=0` |
| B05 | PASS_QA | HTTP 200, `comparison_status=data_inconsistent`, `savings_cents` presente con valor `null` |
| B21r | PENDING_REVALIDATION | La evidencia previa no acredita una línea médica preexistente conservada antes y después del DELETE; requiere fixture oficial y readback por ID. |

Runner con código de salida 0. Custodia revocada y accesos reseteados.
El namespace `akubica-uat-batch2-independent-v1` terminó sin manifiesto
activo, catálogo ni carrito residual. El manifiesto dedicado `id=2`
permaneció activo con sus 53 registros.

Evidencia reportada desde staging:
`evidence-pr116-b04-b05-b21r-qa-20261202-retry.json`. La ventana anterior
`QA-B2-PR116-INDEPENDENT-20261202-01` conserva por separado su resultado
`BLOCKED_RUNNER_PATH` y su limpieza registrada en
`evidence-pr116-b04-b05-b21r-qa-20261202.json`.

Esta revalidación prevalece para B04, B05 y B21r sobre los estados de
preparación históricos. El resto de la matriz conserva la trazabilidad
por release. Batch 2 sigue abierto.

### ATIX — revalidación A01–A07 del 3 de diciembre de 2026

| Caso | Estado | Resultado |
|---|---|---|
| A01–A07 | PASS_QA | Folio `QA-B2-ATIX-A01-A07-20261203-01`; release `84701921` / SHA `da6fddd5d363eaf2dd83f0cc0378fd3374935151`; Newman 9/9 subcasos y 37/37 aserciones; HTTP 202/401/409/422 según contrato; custodia revocada y gate posterior sin cambios. Evidencia: [`evidence-atix-a01-a07-qa-20261203.md`](evidence-atix-a01-a07-qa-20261203.md). |

A05 y A06 se cuentan una sola vez en la matriz canónica. A08–A11 no forman
parte de esta ventana.

### A09–A11 — revalidación del candidato vigente

La evidencia histórica de A09–A11 queda vinculada en
[`evidence-a09-a11-historical-qa.md`](evidence-a09-a11-historical-qa.md).

La revalidación del candidato vigente queda vinculada en
[`evidence-a09-a11-qa-20261203-partial.md`](evidence-a09-a11-qa-20261203-partial.md).
A09, A11a, A10, A10r y A11b conservan sus resultados individuales de la
corrida previa; A11c se acreditó posteriormente en una ventana selectiva
separada, con challenge distinto y expiración natural. La corrida parcial y
su `429 OTP_COOLDOWN` se conservan como antecedente, sin duplicar subcasos.

| Caso | Estado | Evidencia vigente |
|---|---|---|
| A11c | PASS_QA | Folio `QA-B2-A11C-20261203-01`; release `84701921` / SHA `da6fddd5d363eaf2dd83f0cc0378fd3374935151`; HTTP `422 CODE_EXPIRED`, 4/4 aserciones, un SMS, reset `deleted=25`, `ACCESS_STATE=NO` y manifiesto `id=2` activo. |

El antecedente histórico queda en **39/45 `PASS_QA`**; no es el estado vigente
de cierre. A11c se cuenta una sola vez;
A08, A09, A11a, A10, A10r y A11b no se vuelven a sumar por esta corrida.

A08 queda vinculado a la evidencia `IT-0076_20261203-1513_EV-20261203-A11c-v3-da6fddd5`:
HTTP `202`, challenge válido y expiración registrada. B11 conserva su evidencia
de membresía expirada como antecedente; no se promueve al candidato vigente
sin un reporte individual que muestre `native_membership_expired`, readback
contractual y limpieza.

En R02/R03, `EV-0202` acredita únicamente lecturas/metadatos que el reporte
expone. El flujo completo de step-up, grant, liga segura y acceso al documento
propio permanece pendiente mientras no exista el reporte final correspondiente.
La matriz conserva el pase de las lecturas sin convertirlo en PASS del flujo
completo.

Addendum específico de R02c: [`evidence-r02c-addendum-20261203.md`](evidence-r02c-addendum-20261203.md).
Sobre `84701921 / da6fddd5d363eaf2dd83f0cc0378fd3374935151`, R02c queda
`PASS_LOCAL / BLOCKED_STAGING_OTP`; el resultado Docker fue 34 pruebas y 168
aserciones con código 0. No se suma a `PASS_QA`. La custodia remota y su
readback final quedaron sin confirmación verificable, por lo que la limpieza
de staging no se presenta como cerrada.

El cierre posterior de esa custodia quedó documentado en
[`evidence-r02c-custody-closeout-20261204.md`](evidence-r02c-custody-closeout-20261204.md):
la custodia activa se atribuyó por folio e IDs y se restauró únicamente con
`qa:phone-custody --restore`; el readback final fue `status=restored`. Esto
cierra la custodia, pero no cambia el estado funcional ni el conteo QA de R02c.

El plan selectivo para cerrar estas brechas está en
[`PLAN-CIERRE-SELECTIVO-B06-R02-R03-B19-B21-B23.md`](PLAN-CIERRE-SELECTIVO-B06-R02-R03-B19-B21-B23.md).

### Cierre selectivo B06/B19/B21/B21r — 3 de diciembre de 2026

La ventana `QA-B2-B06-B19-B21-B21R-20261203-01` se ejecutó sobre
`84805018 / da6fddd5d363eaf2dd83f0cc0378fd3374935151` en el namespace
`akubica-uat-batch2-a4-v1`. Evidencia sanitizada:
[`evidence-b06-b19-b21-qa-20261203.md`](evidence-b06-b19-b21-qa-20261203.md).

| Caso | Estado en el candidato | Resultado |
|---|---|---|
| B06 | PASS_QA | Catálogo P2 `31500`, alta `201`, readback `200`, DELETE `200`; P1 restaurado y fixture de precio retirado. |
| B19 | PASS_QA_CONDITIONAL | Alta médica `201`; no hay ID recuperable en el envelope/ledger sanitizado ni snapshot del carrito de laboratorio antes/después. El carrito vacío final no basta; corregir el adaptador y conservar ambos snapshots antes de promover. |
| B21 | PASS_QA | Alta de laboratorio `201`, retiro `200`, readback `200`, custodia revocada y baseline restaurado. |
| B21r | BLOCKED_MISSING_BEFORE_AFTER_READBACK | Rev7 espera una línea médica de membresía preexistente; el fixture con `medical_item_id=28` es compatible. Falta comparar ID/estado antes y después del DELETE de laboratorio en una nueva corrida de solo lectura. La incidencia `B21R_CART_CHANGED` y el reset final `completed` se conservan por separado. |

### Reintento diagnóstico B19/B21r — mismo folio

El reintento sobre `84805018 / da6fddd5d363eaf2dd83f0cc0378fd3374935151`,
folio `QA-B2-B06-B19-B21-B21R-20261203-01`, no suma PASS_QA. El POST único
de B19 devolvió HTTP `409`; el `error.code` no quedó conservado en el
envelope sanitizado ni en los logs autorizados. El titular usado fue
`membership_regular` (cliente 13614), cuyo estado era `active` y
`purchase_eligible=false`, por lo que no cumplía la precondición de alta
`201`. El perfil separado `membership_none` (cliente 13613) sí devolvió en
solo lectura `status=none`, `purchase_eligible=true` y `basic_annual`.

La línea de laboratorio `7709` recibió HTTP `403` al DELETE; tampoco se
conservó su `error.code`. El alias tenía `cart:laboratory:write`; el cleanup
oficial posterior y el readback dejaron ambos carritos vacíos y la custodia
revocada. B21r no se ejecutó y permanece pendiente de una corrida autorizada
con el titular/perfil correcto y comparación de ID/estado antes y después.

No se suman R02c ni R03: permanecen pendientes del canal OTP QA. El manifiesto
legacy `id=2` y los casos fuera de esta ventana no fueron objeto de reset.

### Carrito médico — revalidación del 2 de diciembre de 2026

Ventana `QA-B2-MEMBERSHIPS-CART-20261202-01`, ID `QA-B2-MC-20261202-01`,
sobre release `84693744`, SHA `4acb21d1dc604538244fedd9ce90229b0cb36894`.
Base del runner `https://staging.famedic.com.mx`, con código de salida 0.

| Caso | Estado | Resultado |
|---|---|---|
| B12 | PASS_QA | HTTP 201, ítem `23` registrado en inventario |
| B12r | PASS_QA | HTTP 200, mismo ítem `23` |
| B13 | PASS_QA | HTTP 409, `MEMBERSHIP_ALREADY_IN_CART` |
| B17 | PASS_QA | HTTP 201, `Idempotency-Replayed=true`, mismo ítem `23` |
| B16 | PASS_QA | HTTP 200, borrado únicamente del ítem registrado y baja de inventario |

Comparaciones B12/B12r y B12/B17 con `equal=true`. Custodia revocada y
acceso reseteado. El carrito médico volvió a 0 líneas y el manifiesto
dedicado `id=2` permaneció activo. No se ejecutó `uat-fixtures --apply`
ni `uat-fixtures --reset`.

Evidencia reportada desde staging:
`evidence-membership-cart-b12-b17-qa-20261202.json`. Esta corrida acredita
B12, B12r, B13, B17 y B16 en este release. Los resultados anteriores
se conservan en su contexto histórico.

### Pendientes de conciliación y siguiente ventana

| Caso | Última evidencia identificada | Estado para el cierre | Requisito faltante |
|---|---|---|---|
| B07, B08, B10, B11 | Ventana memberships, release `83916495`, SHA `55fecce9` | PASS_QA histórico | Vincular la corrida existente en la matriz final y verificar su aplicabilidad al build de cierre. |
| B12, B12r, B13, B17 | Ventana `QA-B2-MC-20261202-01`, release `84693744` | PASS_QA | Resultado y limpieza acreditados en la revalidación de carrito médico. |
| B16 | Misma ventana, DELETE del ítem registrado por B12 | PASS_QA | HTTP 200, baja de inventario y carrito de vuelta a 0 líneas. |
| B15 | Folio `QA-B2-B15-20261202-01`, release `84701921` / SHA `da6fddd5d363eaf2dd83f0cc0378fd3374935151` | PASS_QA | HTTP 409 `SPONSORED_MEMBERSHIP_ACTIVE`; Newman 5/5; carrito `0→0`; custodia revocada y reset de accesos verificados. |
| B22 | `evidence-b22-pharmacy-suspended-qa-20261202.json`, ventana `QA-B2-B22-20261202-01`, release `84693744` / SHA `4acb21d1dc604538244fedd9ce90229b0cb36894` | PASS_QA | HTTP 503 `PHARMACY_SUSPENDED`, `retryable=false`; Newman 6/6; delta cero en líneas médicas y de farmacia; custodia revocada; manifiesto `id=2` activo. La colección validó el correlation ID y la evidencia sanitizada omitió su valor. |
| B24 | `evidence-b24-medical-continuity-qa-20261203.md`, ventana `QA-B2-B24-20261203-01`, release `84701921` / SHA `da6fddd5d363eaf2dd83f0cc0378fd3374935151` | PASS_QA | HTTP 201 para la línea temporal `25`; `checkout/prepare` HTTP 200 con `assistant_can_pay=false`; primer canje correcto; reutilización y segunda liga expirada rechazadas; DELETE 200; carrito 13 `1→0`; carrito 878 intacto; custodia revocada y sin compra/pago. |
| R01/R01b/R04 | Folio `QA-B2-R01-R01B-R04-20261202-01`, release `84701921` / SHA `da6fddd5d363eaf2dd83f0cc0378fd3374935151` | PASS_QA | Newman 14/14: R01 HTTP 200 sin pedido ajeno; R01b HTTP 403 para pedido ajeno; R04 HTTP 200 con familiar mínimo. Pedidos de la corrida eliminados; familiar preexistente conservado; accesos revocados y baseline verificado. |
| R02/R03 | Folio `QA-B2-R02-R03-20261203-01`, release `84701921` / SHA `da6fddd5d363eaf2dd83f0cc0378fd3374935151` | READS_PASS / FLOW_PENDING | EV-0202 acredita lecturas y metadatos propios, incluido el rechazo previo sin step-up; queda pendiente el flujo completo de OTP, grant, liga segura, descarga del documento propio y limpieza final verificable. |
| R06 | Folio `QA-B2-R06-R07A-20261202-01`, release `84701921` / SHA `da6fddd5d363eaf2dd83f0cc0378fd3374935151` | PASS_QA | GET `/api/v1/catalog/laboratory-brands` HTTP 200; correlation ID validado por Newman; 3/3 aserciones, sin datos protegidos; custodia revocada y carrito `0→0`. |
| R07 | Folios `QA-B2-R06-R07A-20261202-01` y `QA-B2-R07A2-R07B-20261203-01`, release `84701921` / SHA `da6fddd5d363eaf2dd83f0cc0378fd3374935151` | PASS_QA | R07a PASS_QA: HTTP 422 `VALIDATION_ERROR`; R07a2 HTTP 403 `CONSUMER_NOT_AUTHORIZED`; R07b HTTP 401; corrida selectiva 9/9 aserciones, delta cero del carrito, accesos revocados y manifiesto `id=2` activo. Subcasos contados una sola vez. |
| R05 | Folio `QA-B2-R05-20261203-01`, `evidence-r05-qa-20261203.md`, release `84701921` / SHA `da6fddd5d363eaf2dd83f0cc0378fd3374935151` | PASS_QA | Cita nueva `1003` confirmada por concierge; checkout habilitado sin compra ni pago; limpieza por ID verificada. Readback final: `1003` ausente, `1001` intacta, líneas `7670`/`7671` y borrador `515` conservados; cero compras nuevas. |
| R05 histórico | IT-0113 / EV-0194, `EV-0194-R05.md`, release `84248285` / SHA `d3ce015e855db98f58362268b5ccf959bad52f8a` | PASS_QA histórico | Confirmación concierge; checkout habilitado sin compra ni pago; limpieza final reportada con 0 citas, 0 ítems y 0 drafts. Se conserva como antecedente y no sustituye la revalidación sobre `84701921`. |
| R08 | [Clasificación RC2](RC2-MATRIZ-ESCENARIOS-CLASIFICACION.md) | Batch 3 | Programar la UAT conversacional en su batch. |

El próximo bloque de conciliación es B24 y los escenarios de resultados que aún
requieren vinculación de evidencia.
Los pendientes BLQ-A1-01, AJ-B y la línea base de fallos históricos requieren
conciliación separada para el cierre integral.

## Resultados conservados

| Escenario | Estado | Release/SHA | Evidencia | Observación |
|---|---|---|---|---|
| B01 | PASS_QA | release `83882430`, SHA `49c72de20a53a9a4864b2ab9262d26db7f186e73` | `RESULTADOS-VENTANA-B01-B05-20261124.md` | HTTP 200; estudio disponible, ahorro positivo consistente |
| B01r | PASS_QA | release `83882430`, SHA `49c72de20a53a9a4864b2ab9262d26db7f186e73` | misma evidencia | HTTP 200; listado, paginación e ID 5010 consistentes |
| B02 | PASS_QA | release `83882430`, SHA `49c72de20a53a9a4864b2ab9262d26db7f186e73` | misma evidencia | HTTP 200; paquete 5012, marca, tipo y precios contractuales |
| B02r | PASS_QA | release `83882430`, SHA `49c72de20a53a9a4864b2ab9262d26db7f186e73` | misma evidencia | HTTP 200; readback del paquete y ahorro consistente |
| B04 | PASS_QA | release `83882430`, SHA `49c72de20a53a9a4864b2ab9262d26db7f186e73` | misma evidencia | HTTP 200; `no_savings`, ahorro 0 |
| B05 | PASS_QA | release `83882430`, SHA `49c72de20a53a9a4864b2ab9262d26db7f186e73` | misma evidencia | HTTP 200; `data_inconsistent`, ahorro nulo |
| B03 | PASS_QA | release `83882430`, SHA `49c72de20a53a9a4864b2ab9262d26db7f186e73` | `RESULTADOS-VENTANA-A12-B03-20261124.md` | HTTP 200; `public_price_unavailable`, `public_price_cents=0`, `savings_cents=null`; ID dinámico 5008 |
| B03r | PASS_QA | release `83882430`, SHA `49c72de20a53a9a4864b2ab9262d26db7f186e73` | `RESULTADOS-VENTANA-A12-B03-20261124.md` | HTTP 200; filtro `RC2 B03`, paginación e identificación por ID; cleanup PASS |
| B06b | PASS_QA | release `83820733`, SHA `17313693ec1f48f4de0663a7bf8a67c615b3673a` | retest QA sanitizado | POST 201; ID dinámico verificado por inventory helper |
| B06r | PASS_QA | release `83820733`, SHA `17313693ec1f48f4de0663a7bf8a67c615b3673a` | retest QA sanitizado | Lectura 200; cleanup posterior |
| B19 | PASS_QA_HISTORICAL_409 | release `83820733`, SHA `17313693ec1f48f4de0663a7bf8a67c615b3673a` | retest QA sanitizado | 409 `MEMBERSHIP_ALREADY_ACTIVE`; no sustituye la corrida requerida con alta médica válida `201` y carrito de laboratorio intacto |
| B20 | PASS_QA | release `83820733`, SHA `17313693ec1f48f4de0663a7bf8a67c615b3673a` | retest QA sanitizado | POST 201; ownership/inventory verificados |
| B21 | PASS_QA | release `83820733`, SHA `17313693ec1f48f4de0663a7bf8a67c615b3673a` | retest QA sanitizado | DELETE 200; unregister verificado |
| B21r | PENDING_REVALIDATION | release `83820733`, SHA `17313693ec1f48f4de0663a7bf8a67c615b3673a` | retest QA sanitizado | Lectura 200 sin prueba suficiente de línea médica preexistente conservada; requiere fixture y comparación de ID/estado antes y después |
| B18 | PASS_QA | release `83882430`, SHA `49c72de20a53a9a4864b2ab9262d26db7f186e73` | evidencia QA B18 sanitizada | Dos POST HTTPS concurrentes: 201 + 409 `MEMBERSHIP_ALREADY_IN_CART`, una fila persistida, 0 HTTP 500; cleanup y revocación verificados |
| B21x | PASS_QA_NEGATIVE | release `83820733`, SHA `17313693ec1f48f4de0663a7bf8a67c615b3673a` | retest QA sanitizado | 403 `CONSUMER_NOT_AUTHORIZED` |
| B23 | PASS_QA_FUNCTIONAL / PAT_TRACEABILITY_LIMITED | release `83906347`, SHA `aeb8c58cee8a83dbddc87ac471c99d56e82216c1` | `RESULTADOS-RETEST-B23-20261124.md`; FAIL histórico conservado aparte | HTTP 200; continuidad y cleanup PASS; snapshot individual de capacidad del PAT no conservado |
| B25 | FAIL_HISTORICAL | release `83820733`, SHA `17313693ec1f48f4de0663a7bf8a67c615b3673a` | corrida QA histórica | 403 genérico; se conserva sin sobrescribir |
| B25 | PASS_QA | release `83820733`, SHA `17313693ec1f48f4de0663a7bf8a67c615b3673a` | revalidación QA separada | 403 `LEO_PAYMENT_LINK_FORBIDDEN`; 0 ligas/pagos; cleanup PASS |
| B22 | PASS_QA | release `84693744`, SHA `4acb21d1dc604538244fedd9ce90229b0cb36894` | `evidence-b22-pharmacy-suspended-qa-20261202.json`, ventana `QA-B2-B22-20261202-01` | HTTP 503 `PHARMACY_SUSPENDED`; `retryable=false`; Newman 6/6; delta cero en ambas líneas de servicio; custodia revocada y manifiesto `id=2` activo. La colección validó el correlation ID, cuyo valor se omitió de la evidencia sanitizada |
| A12 | PASS_QA | release `83882430`, SHA `49c72de20a53a9a4864b2ab9262d26db7f186e73` | `RESULTADOS-VENTANA-A12-B03-20261124.md` | Antes de expirar 200/active; después de `expires_at` natural 401 `UNAUTHENTICATED`; reset separado |

La revalidación de B25 no convierte ni borra el FAIL histórico: son corridas
distintas sobre el mismo SHA.

## Ventana memberships — release 83916495

La corrida `functional-window-2-memberships` sobre
`55fecce944a5cc2c20e08d061f862cd21809af5a` acreditó `PASS_QA` para B07,
B08, B10 y B11, con cuatro requests HTTP reales, assertions contractuales,
custody privado, revocación y reset verificados. B12, B12r, B13, B16 y B17
quedan `BLOCKED` porque el inventory helper desplegado no admite el tipo de
recurso dinámico de carrito de membresía necesario para acreditar ownership y
cleanup antes de escribir. Evidencia: `RESULTADOS-VENTANA-MEMBERSHIPS-55fecce9-20261124.md`.

Preparación local posterior: el candidato añade validación específica para
`MedicalServiceCartItem` y el plan `functional-window-2-memberships-cart-qa-plan.json`.
Los cinco casos siguen bloqueados en QA hasta publicación/despliegue y una
corrida autorizada; no se reclasifican por pruebas locales.

## Próximo bloque priorizado — preparación histórica

| Escenario | Estado actual | Precondición faltante | Escrituras necesarias | Preparación soportada | Cleanup |
|---|---|---|---|---|---|
| B01 | READY_LOCAL / BLOCKED_QA | Variante dedicada `catalog_available` con estudio y precio verificables | Crear estudio namespace-scoped mediante `akubica:rc2-catalog-fixtures` | Comando local validado; requiere publicación/despliegue para QA | Cleanup del prefijo `RC2-CATALOG-FIX-<namespace>-` |
| B01r | READY_LOCAL / BLOCKED_QA | B01 aplicado; mismo ID, precio, filtro y paginación | Ninguna adicional; depende de B01 | Mismo comando y lectura HTTP Laravel local | Igual que B01 |
| B02 | READY_LOCAL / BLOCKED_QA | Paquete explícito, componente, composición y precios | Crear paquete/componente namespace-scoped | Comando local validado con `item_type=package`; requiere publicación/despliegue para QA | Eliminar relación, paquete y tests sólo por prefijo |
| B04 | READY_LOCAL / BLOCKED_QA | Variante dedicada `no_savings` | Crear estudio namespace-scoped con precios iguales | Comando local validado; requiere publicación/despliegue para QA | Cleanup namespace-scoped de catálogo |
| B05 | READY_LOCAL / BLOCKED_QA | Variante dedicada `data_inconsistent` | Crear estudio namespace-scoped con precio público menor | Comando local validado; requiere publicación/despliegue para QA | Cleanup namespace-scoped de catálogo |
| A12 | BLOCKED_LOCAL | Enrolamiento/operator local para emitir bearer temporal con TTL soportado | Emitir token y leer antes/después de expiración natural | La prueba de expiración existente no pudo emitir token: `AuthorizationException` en `RegisteredOtpConsumerEnrollment`; no se acortó TTL ni se simuló PASS | Revocar al final y verificar cero PAT; no confundir revocación con expiración |

### Clasificación de ejecución

La ventana focalizada emitió y revocó accesos sólo dentro del namespace
dedicado. El estado queda:

- `PASS_QA`: B01, B01r, B02, B04 y B05 en la corrida focalizada del release `83882430`; la alegación histórica de `83825089` / `b5c828c87d99a595df6d9959449f0202cfede7dc` se conserva sin sustituirla.
- `PASS_QA`: B18. La corrida QA del release `83882430` queda registrada por separado de las corridas locales; no se repite.
- `PASS_QA`: A12, B03 y B03r, en la corrida focalizada del release `83882430`; A12 acredita expiración natural, no sólo revocación.
- Los PASS anteriores no se repiten.

La preparación B01/B02/B04/B05 usa la interfaz local nueva
`akubica:rc2-catalog-fixtures` y sólo crea recursos con el prefijo dedicado;
no sustituye la acreditación QA. B18 no debe ejecutarse en serie. A12 no debe
declararse PASS por revocación: la variante pendiente es expiración natural.

## Trabajo local de esta iteración

- `Rc2CatalogFixturesCommand`: dry-run/apply/cleanup, namespace dedicado,
  paquete explícito B02 y variantes de precio B04/B05. No toca catálogo legacy.
- `MedicalServiceCartService`: reintento transaccional MySQL limitado a tres
  intentos para convertir el deadlock concurrente en el conflicto contractual.
- B18 Laravel/MySQL: antes `201/500` por deadlock; después `201/409`, una fila
  persistida y cleanup explícito. Código de salida de la prueba: 0.
- Preparación de catálogo: 3 pruebas, 24 assertions, código 0; incluye
  dry-run sin escrituras, apply idempotente, lecturas B01/B02/B04/B05,
  cleanup aislado y rechazo de namespace legacy.
- A12: el bloqueo histórico queda superado únicamente para la variante QA de
  expiración natural descrita en la evidencia nueva; la corrida histórica de
  revocación se conserva sin mezclarla.

## Integridad de la evidencia

- SHA QA histórico conservado: `17313693ec1f48f4de0663a7bf8a67c615b3673a`.
- B18 QA verificado: release `83882430`, SHA `49c72de20a53a9a4864b2ab9262d26db7f186e73`.
- A12/B03/B03r QA verificados en la misma release/SHA; evidencia nueva en
  `RESULTADOS-VENTANA-A12-B03-20261124.md`.
- B03 conserva la assertion congelada de rev7: `savings_cents` debe ser
  `null` cuando `comparison_status=public_price_unavailable`; la propiedad no
  tiene que estar ausente.
- La incidencia histórica del primer reset con exit 1 queda documentada por
  separado; el reset final de esta corrida fue PASS y confirmó cero temporales.
- Identity QA de B18: release y SHA coincidentes mediante `REVISION`/`inventory identity`.
- Las evidencias locales se distinguen explícitamente de las QA.
- Fixtures base, manifest legacy, A4, OpenAPI y rev7 permanecen intactos.
- Batch 2 continúa abierto; BLQ-A1-01, AJ-B y los 98 fallos históricos no se
  cierran por esta matriz.

## Conciliación de seguridad y siguiente bloque — 2026-11-24

- La conciliación de los nueve PAT de B18 es **LIMITADA**: la consulta
  independiente actual acredita cero PAT del conjunto dedicado y el reset
  posterior reportó `status=ok/deleted=29`, pero no se conservaron los nueve
  IDs individuales. Por ello no se puede demostrar la ausencia de cada ID ni
  atribuir qué operación eliminó cada uno. La primera ejecución del reset
  terminó con exit `1` después de retirar el state file mientras aún se
  observaban nueve PAT; el fallo histórico se conserva.
- La revisión local del aprovisionador confirma que la secuencia prevista
  elimina PAT antes de `assertCleanupComplete` y elimina `access-state.json`
  después de la aserción. La observación QA no es reproducible por evidencia
  individual suficiente; no se cambia runtime ni se despliega en esta
  conciliación. La emisión de nuevos accesos queda detenida únicamente por
  esta limitación.
- Siguiente bloque preparado, sin ejecución: B09, B14, B23 y B26. B09/B14
  usan `machine_native` + `native_membership_regular` sobre customer/binding
  dedicado; B23/B26 usan `machine_credential` + `bearer_none` en el customer
  dedicado `membership_none`. B14 depende de la membresía activa de B09;
  B26 depende de B12+B23 y no es aislable como prueba independiente.
- Rutas contractuales: B09 y B26 `GET /api/v1/memberships/status`; B14
  `POST /api/v1/cart/items` y espera `409/MEMBERSHIP_ALREADY_ACTIVE`; B23
  `GET /api/v1/checkout/prepare?service_line=medical_services` y exige
  `200`, `assistant_can_pay=false`, sin `payment_url`, sin gateway y sin
  efectos externos.
- Estado: `PAT_RECONCILIATION_LIMITED / ACCESS_ISSUANCE_BLOCKED`; B09/B14/B23/B26
  permanecen BLOCKED hasta disponer de trazabilidad por PAT y precondiciones
  verificables. R02b/R03b siguen siendo incidentales. B24, OTP/step-up,
  ATIX, R05 y R08 requieren intervención externa y permanecen separados.
- Evidencia detallada: `RESULTADOS-CONCILIACION-PAT-B09-B26-20261124.md`.
- Corrección local de recuperabilidad preparada en `AkubicaUatAccessProvisioner`
  y `FunctionalWindow2CustodyCommand`; valida pérdida de state con inventario
  durable sanitizado en MySQL sintético. B09/B14/B23/B26 siguen BLOCKED en QA
  hasta publicar/desplegarla.
### IT-0061 — ledger recuperable y pruebas focalizadas

El candidato local `7be558b4` amplía el inventario durable para registrar IDs
durante apply, validar coherencia de referencias y conservar el ledger cuando
cleanup falla. La prueba local aislada cubre pérdida de state, apply parcial,
eliminación interrumpida, retry idempotente y rechazo de namespace/ID ajeno:
4 tests / 43 assertions / exit 0. No modifica A4, OpenAPI, rev7, fixtures
base ni legacy. Requiere publicación y deploy antes de emitir accesos QA para
B09/B14/B23/B26; no constituye PASS QA.

### Corrección posterior a c46f8067

El checkout publicado no contenía la inicialización de `inventoryUserIds` que
sí estaba presente en el worktree usado para la validación anterior. El
candidato `9b7ffb24` corrige esa discrepancia y define la transición de
inventarios `active`/`completed`. Validación exacta: 6 tests / 60 assertions /
exit 0, sin acceso QA. B09/B14/B23/B26 permanecen pendientes de deploy y
verificación; los nueve PAT históricos continúan `LIMITED`.

### Conciliación de pendientes independientes — 2026-11-24

La matriz detallada y los conteos lógico/variante de esta conciliación están en
`RESULTADOS-PENDIENTES-INDEPENDIENTES-IT0061-20261124.md`. Ese documento
prevalece sobre las tablas históricas que todavía describen B09/B14/B23/B26
como bloqueados: B09/B14/B26 conservan el `PASS_QA` de su evidencia original y
B23 conserva `PASS_QA_FUNCTIONAL / PAT_TRACEABILITY_LIMITED`; ningún PASS fue
repetido.

El precheck read-only del release activo confirmó `83906347 /
aeb8c58cee8a83dbddc87ac471c99d56e82216c1` mediante
`functional-window2:inventory`. El dry-run dedicado de acceso confirmó el
operador y las relaciones previstas sin escribir. El comando `akubica:uat`
requiere una fuente SHA verificable y, una vez proporcionada, sólo pudo
planear `akubica-uat-v1` y quedó `bearer_flow=blocked_without_approved_synthetic_otp`;
no se adoptó ni modificó el namespace legacy.

Resultado de esta iteración: 0 accesos emitidos, 0 fixtures aplicados, 0
requests nuevos y 0 cambios remotos. B07/B08/B10/B11, B12/B12r, B13/B15/B16/B17,
B22 y R01/R01b/R02/R03/R04/R06/R07 permanecen pendientes o bloqueados por las
precondiciones concretas registradas en el informe nuevo. B24/A4 sigue
separado por sesión first-party y bandera staging; R05, R08, OTP/step-up y ATIX
requieren intervención externa. Batch 2 no está certificado.

### Actualización custody memberships — 2026-11-24

| Componente | Resultado | Evidencia |
|---|---|---|
| Allowlist `functional-window-2-memberships` | PASS local | 1 test / 14 assertions / exit 0 |
| Custody privado → Laravel/MySQL → revoke → reset | PASS local | MySQL sintético, sin efectos externos |
| Escenario/alias ajeno | PASS rechazo | exit no cero, sin entrega ni escritura |
| Recuperación afectada | PASS con warnings | 1 test / 46 assertions / exit 0 |
| Suite Feature combinada | No se usa como PASS | `UAT_FIXTURE_UNEXPECTED_ERROR` por arnés |

El escenario requiere publicación/despliegue antes de cualquier ejecución QA.
Se conservan los resultados históricos. A4, OpenAPI, rev7, fixtures base y
legacy permanecen sin cambios.

### Assertions y transporte memberships — 2026-11-24

| Validación | Resultado |
|---|---|
| `membership_none` contractual | PASS: `none`, elegible, sin plan ni motivo |
| `membership_regular` contractual | PASS: `active/individual`, no elegible, `membership_already_active`, plan básico |
| `membership_institutional` contractual | PASS: `active/sponsored`, no elegible, `sponsored_membership_active`, sin plan |
| `membership_expired` contractual | PASS: `expired`, elegible, plan básico |
| Custody CLI real → endpoint Laravel/MySQL → revoke/reset | PASS, 41 assertions, exit 0 |
| Runner read/revoke con escenario explícito | PASS, 14 tests Python, exit 0 |
| Inventario y cleanup | PASS: PAT sin incremento, state ausente, inventory completed |

El plan operativo requiere `credential_scenario=functional-window-2-memberships`
para este bloque y no puede reutilizar aliases Leo del escenario general. R08
permanece pendiente por falta de decisión de alcance aprobada.

### Reintento B19/B21r con `membership_none`

La ventana `QA-B2-B19-B21R-20261203-02` se activó para `84805018 /
da6fddd5d363eaf2dd83f0cc0378fd3374935151`, con `native_membership_none` y
cliente `13613`. El preflight pasó: `status=none`,
`purchase_eligible=true`, `basic_annual` y carrito médico vacío.

La línea de laboratorio `7710` se creó con HTTP `201`, pero el registro en
ledger falló antes del POST de B19 (`LAB_LEDGER_REGISTER_FAILED`, salida 1).
B19 quedó `BLOCKED_BEFORE_B19_POST`; B21r quedó `NOT_RUN`. Cleanup de
fixtures y revocación terminaron con código 0 y el carrito médico quedó en
0 líneas/total 0. No se suma `PASS_QA`.

La ampliación posterior del mismo folio incorporó B12/B12r/B16/B21. El
fixture de laboratorio usó el origen admitido de B21 (`purpose=cart-item-
created-by-B21`, `source_case=B21`) y el prefijo de ventana correspondiente,
pero su alta devolvió `422 VALIDATION_ERROR`. El POST único de membresía no
se envió; B19 permanece `BLOCKED_BEFORE_B19_POST` y B21r `NOT_RUN`. Custodia,
limpieza de fixtures y baseline finalizaron correctamente. No se suma
`PASS_QA`.
