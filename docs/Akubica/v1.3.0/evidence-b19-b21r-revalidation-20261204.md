# B19/B21r revalidación — bloqueo de fixture

Fecha: 2026-12-04 (America/Mexico_City)

## Candidato y autorización

- Host: `staging.famedic.com.mx`
- Release: `84876981`
- SHA: `a249228d258f39f980ba7c6b6803c0b571e3146e`
- Autorización: `QA-B2-B19-B21R-20261204-01`
- Alcance: B19, B21r, B21, `membership_none`, `native_membership_none`, custodia, limpieza y revocación.
- Inventario oficial: `status=verified`; el SHA efectivo coincidió con `REVISION`.
- El SHA incluye el merge del PR #119 (`b1c61aeb`), verificado como ancestro del candidato.

## Preflight y resultado

El JSON de autorización fue leído por Laravel desde la ruta configurada, con
`status=authorized`, el release/SHA anteriores y el alcance indicado. El
`dry-run` de `functional-window-2-memberships` pasó y la custodia se aplicó de
forma idempotente (`created=0`, `active_credentials=6`).

El dry-run de A4 identificó al titular `membership_none`, pero el apply se
detuvo antes de crear la línea médica con:

`A4_SYNTHETIC_SYNC_UNACCREDITED_CONTENT`

La causa verificable fue que el carrito médico del titular ya contenía la línea
`cart_item=10817`, proveniente del fixture B20. Esa línea no pertenece a esta
ventana y B20 no estaba incluido en su alcance; por ello no se retiró ni se
modificó. No se emitió ningún POST de B19, no se registró una membresía nueva y
B21r no se ejecutó.

| Caso | Resultado | Evidencia | Limpieza |
|---|---|---|---|
| B19 | `BLOCKED_PRECONDITION` | A4 rechazó contenido no acreditado antes del POST | Sin recurso creado; custodia revocada |
| B21r | `BLOCKED_DEPENDENCY` | No hubo línea médica creada por B19 para comparar antes/después del retiro de laboratorio | Sin DELETE; custodia revocada |

## Cierre

- `akubica:uat-access --reset` se ejecutó únicamente para
  `functional-window-2-memberships` en `akubica-uat-batch2-a4-v1` y devolvió
  `status=ok`, `deleted=35`.
- El manifiesto legacy `id=2` permaneció `active`.
- El carrito del titular y la línea B20 preexistente permanecieron intactos.
- No se realizaron compras, pagos ni solicitudes POST de membresía.
- B19 y B21r no se suman a `PASS_QA`.

## Acción mínima

QA/Leo debe resolver primero el residuo B20: retirarlo mediante una ventana que
lo cubra explícitamente, o proporcionar un namespace/carrito limpio para
`membership_none`. Después debe repetirse el preflight y comprobar que la línea
de laboratorio de la corrida quede atribuida al ledger antes de ejecutar el
único POST de B19. Solo entonces puede continuar B21r con la comparación del
mismo ID y estado médico antes y después del DELETE de laboratorio.
