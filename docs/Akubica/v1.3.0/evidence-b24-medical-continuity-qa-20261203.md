# B24 — evidencia QA sanitizada

- Candidato: release `84701921`, SHA `da6fddd5d363eaf2dd83f0cc0378fd3374935151`.
- Ventana: `QA-B2-B24-20261203-01`, `America/Mexico_City`, TTL máximo 45 minutos.
- Namespace: `akubica-uat-batch2-a4-v1`.
- Titular: `U12985 / C13613`; carrito médico: `13`.
- Carrito de laboratorio de control: `878`.

## Preflight y ejecución

- `functional-window2:inventory` reportó `status=verified` y coincidió con el candidato.
- La bandera efectiva de continuidad médica fue `enabled=true`, `certified=true`.
- El carrito 13 inició vacío; el carrito 878 inició activo con sus líneas preexistentes.
- La custodia privada entregó los perfiles autorizados sin registrar credenciales.
- La alta temporal creó únicamente `cart_item_id=25` con `HTTP 201`.
- `checkout/prepare` devolvió `HTTP 200`, `assistant_can_pay=false` y
  `can_continue_on_platform=true`. La liga fue HTTPS first-party y se entregó por
  el canal privado local; su valor no se conserva.

## Continuidad

- Primer canje: abrió el checkout médico del titular.
- Reutilización de la primera liga: rechazada; la sesión volvió a inicio y no abrió
  checkout.
- Segunda liga: se dejó vencer sin canje. Después de su expiración, el intento de
  apertura fue rechazado y volvió a inicio.
- No se seleccionó método de pago y no se pulsó compra; no se emitió una solicitud
  de pago.

## Limpieza y baseline

- DELETE de `cart_item_id=25`: `HTTP 200`.
- Readback final del carrito 13: `0` líneas.
- El carrito 878 permaneció `active` y conservó las líneas
  `7668, 7669, 7670, 7671, 7672, 7673, 7674`.
- La custodia fue revocada para `machine_leo` y `leo_membership_none`; una lectura
  posterior no devolvió valores activos.
- No se ejecutó `uat-fixtures --reset` ni se tocó el carrito 878.

Resultado: `PASS_QA` para B24; evidencia sanitizada, sin ligas firmadas, tokens,
credenciales ni valores de correlación.
