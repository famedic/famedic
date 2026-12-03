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
