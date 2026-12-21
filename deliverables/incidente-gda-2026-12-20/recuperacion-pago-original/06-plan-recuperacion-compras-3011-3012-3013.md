# Plan de recuperación de las compras 3011, 3012 y 3013

Este plan **no se ejecutó**. Las tres compras siguen `failed` con `gda_order_id = 0` en el respaldo restaurado. Las transacciones 6277, 6278 y 6279 siguen soft-deleted y con `refunded_at`.

No asumir que las tres son recuperables.

## 1. Condición previa común

Antes de tocar cualquiera:

1. Autorizar una validación controlada posterior, distinta de esta fase.
2. Aplicar la migración nueva solo en el entorno autorizado para esa validación. No se aplicó ahora sobre el respaldo restaurado.
3. Confirmar que GDA `/patient` y `service-request` están disponibles, con el protocolo 15 o equivalente, sin usar estas compras como prueba de humo.
4. Congelar **Recuperar mismo pedido** y **Crear pedido de reemplazo** sobre 3011–3013.
5. Impedir un nuevo checkout de los carritos asociados mientras el cargo no esté conciliado.

## 2. Evidencia mínima por compra

### Compra 3011 — OLAB — transacción 6277 — EfevooPay 652041 — $2,064.29

Pedir a EfevooPay el estado actual del cargo 652041. La respuesta histórica de devolución fue `No se puede cancelar la transaccion: Sin información`. Eso no acredita devolución ni vigencia.

Pedir a GDA:

- si existe `service-request` con requisición 3011;
- si se creó paciente el 20 dic hacia las 15:52.

### Compra 3012 — Swisslab — transacción 6278 — Odessa 1429857656 — $574.00

Pedir a Odessa el estado de la referencia 1429857656. El marcado interno `refunded` solo prueba que FAMEDIC notificó o intentó notificar; no prueba reversión.

Pedir a GDA requisición 3012 y alta de paciente hacia las 18:46.

### Compra 3013 — Jenner — transacción 6279 — EfevooPay 652053 — $460.00

Igual que 3011, con cargo 652053 y ventana cercana a las 23:49.

## 3. Decisión por compra

Para cada una, elegir una sola vía:

| Evidencia | Vía |
|---|---|
| Cargo vigente y GDA sin pedido | Conciliar `confirmed_applied`, corregir, recuperar con pago original |
| Devolución realmente ejecutada | No recuperar. Completar la devolución en libros y no generar pedido |
| Devolución pendiente o incierta | No recuperar. Esperar al proveedor |
| GDA ya tiene folio | No recuperar. Conciliar el folio existente |
| GDA no responde sobre la requisición | No recuperar |

Si una compra no es recuperable, no compensar con saldo a favor hasta cerrar el estado del cargo.

## 4. Orden sugerido cuando exista autorización

1. 3013, importe menor, EfevooPay.
2. 3012, Odessa, mecanismo de devolución distinto.
3. 3011, importe mayor.

Después de cada éxito:

- verificar folio y consecutivo en FAMEDIC y en GDA;
- verificar que no hubo nuevo cobro ni cupón;
- verificar que la cita, estudios y precios originales siguen iguales;
- revisar Historial y correlation ID.

Si una queda `uncertain`, detener las siguientes.

## 5. Qué no hacer en la validación posterior

- No usar datos de esta fase para afirmar que el dinero ya fue devuelto.
- No reintentar GDA si el primer POST pudo haber salido.
- No migrar ni recuperar sobre el respaldo de investigación; usar el entorno que se autorice.
