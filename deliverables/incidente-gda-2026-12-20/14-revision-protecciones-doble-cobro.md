# Revisión de protecciones contra doble cobro

Fase de solo lectura. No se ejecutó checkout ni se llamó a procesadores.

## 1. Por qué las compras quedaron `failed` y no `uncertain`

`FulfillLaboratoryCartOrderAction` trata `GdaOrderDefinitiveException` como fallo definitivo:

- actualiza `gda_status = failed`
- relanza la excepción
- **no** llama `markGdaUncertain`
- **no** escribe `laboratory_gda_failure_logs`

`OrderAction` reembolsa cualquier `Throwable` que no sea `GdaOrderResultUncertainException`.

Las protecciones P0 se diseñaron para el caso **uncertain**: pago capturado y pedido GDA posiblemente creado. El incidente se clasificó como definitivo, así que esas protecciones no se activaron.

## 2. UncertainGdaPaymentGuard

El guard bloquea un nuevo cobro del mismo carrito cuando:

1. Existe compra del carrito con transacción exitosa y `refunded_at` nulo (`capturedUncertainPurchaseForCart`). El nombre habla de uncertain, pero el query **no** filtra `gda_status`. Una compra `failed` con cargo vivo también bloquearía.
2. Hay `payment_attempts` en `pending|processing|approved|error` cuyo `reference` no tiene transacción con `refunded_at`.
3. Hay transacción del carrito con `refunded_at` nulo y marca de captura/cobro iniciado.

`successfulTransactionScope` exige `whereNull('refunded_at')`.

## 3. Efecto del marcado refunded y del soft delete

En 6277, 6278 y 6279:

- `refunded_at` está lleno
- `deleted_at` está lleno
- las compras 3011–3013 **no** están borradas
- los carritos 2665, 2690 y 2691 siguen `active`
- los estudios siguen en el carrito del cliente

Consecuencias:

- El guard **deja de ver** el cobro original porque `refunded_at` ya no es nulo. El soft delete no es la causa principal del desbloqueo; sí oculta la transacción en consultas sin `withTrashed`.
- Un `payment_attempt` `approved` se considera resuelto si existe transacción con el mismo `reference` y `refunded_at`. Los intentos 1188 y 1189 quedan resueltos en local aunque EfevooPay rechazó la cancelación.
- **Sí existe riesgo vigente** de que el cliente vuelva a pagar el mismo carrito, porque el sistema cree que el cargo anterior ya fue devuelto.
- El estado `refunded` habilita de hecho un nuevo intento. Eso sería correcto solo si el dinero hubiera regresado.

Hasta el corte del respaldo no hay compras posteriores de los clientes 17104, 156 y 17176. Los logs llegan al 21 dic 09:11 y no muestran un nuevo `CreateGDAQuotationAction`. El riesgo es de capacidad, no de un segundo cobro ya observado.

## 4. Soft delete y detección del cobro original

`ensureNoUnresolvedCapture` consulta `Transaction::query()` **sin** `withTrashed()`. Una transacción soft-deleted desaparece de esa guarda aunque `refunded_at` fuera nulo.

En este incidente `refunded_at` sí está lleno, así que el guard la ignoraría incluso con `withTrashed()`. El hueco del soft delete importa para las 50 transacciones históricas borradas **sin** `refunded_at`.

`FulfillLaboratoryCartOrderAction` sí busca la compra de la transacción con `withTrashed()`. Eso protege el replay de la **misma** transacción, no un checkout nuevo con otra transacción.

## 5. Recuperación con saldo a favor

`RecoverUncertainGdaLaboratoryPurchaseAction::needsGdaRecovery`:

- rechaza compras borradas o ya confirmadas en GDA
- para `uncertain` exige pago exitoso
- para **cualquier otro** estado sin folio confirmado, también exige pago exitoso

Las compras 3011–3013 están `failed`, no borradas, sin folio. `needsGdaRecovery` puede devolver verdadero.

`Transaction::isSuccessfulPayment()`:

- 6278: `payment_status = completed` → verdadero, aunque `gateway_status = refunded`
- 6277 y 6279: `payment_status` NULL, `gateway_status = refunded`, `reference_id` presente → el fallback `filled(reference_id)` devuelve verdadero

`LaboratoryPurchase::transactions()` usa `withTrashed()`, así que la recuperación ve las transacciones borradas.

La política `recoverGda` muestra la herramienta si `needsGdaRecovery` es verdadero. `canRecover` además pide saldo a favor disponible. No se consultaron cupones de esos clientes para no ampliar datos personales. En el respaldo **no** hay `coupon_transactions` para 3011, 3012 o 3013.

Riesgo: si un administrador recupera con saldo a favor mientras el cargo original sigue vivo, el cliente queda compensado dos veces o FAMEDIC asume un pago que el procesador no devolvió. `CreateReplacementGdaLaboratoryPurchaseAction::canReplace` reutiliza `canRecover`, así que el reemplazo hereda el mismo hueco.

## 6. Equivalencia entre procesadores

| Procesador | Guard de carrito uncertain | Tras “refund” interno del incidente |
|---|---|---|
| EfevooPay | sí, cubierto por pruebas P0 | `refunded_at` desbloquea; el cargo puede seguir vivo |
| Odessa | sí, cubierto por pruebas P0 | igual; además nunca hubo reversión API |
| PayPal | sí, cubierto por pruebas P0 | no participó el 20 dic |

Las protecciones de **uncertain** son equivalentes entre procesadores. Las protecciones **después de un refund mal marcado** fallan igual en EfevooPay y Odessa, porque ambas dependen de `refunded_at`.

Odessa además deja `payment_status = completed`, lo que mantiene `isSuccessfulPayment()` verdadero para recuperación.

## 7. Pruebas automatizadas

`tests/Feature/Laboratory/GdaOrderP0ProtectionTest.php`:

- cubre uncertain, bloqueo de segundo cobro EfevooPay/Odessa/PayPal, y que uncertain no reembolsa
- el test `definitive pre-submission GDA failure preserves the existing refund policy` **exige** el reembolso automático y deja el carrito activo
- el test de payment attempt approved permite el carrito cuando `refunded_at` está lleno, con el comentario `allowed-after-verified-refund`
- el test Odessa de fallo definitivo espera notificación `OdessaPaymentRefunded` y transacción refunded + soft-deleted

No hay prueba de:

- HTTP 200 EfevooPay con `data.error` y sin `codigo`
- timeout de `/patient`
- conservación de `previous`
- `failed` + `refunded` interno sin devolución real
- recovery con saldo a favor sobre compra failed cuyo cargo sigue capturado

Las pruebas actuales consolidan el comportamiento que este incidente demostró inseguro.

## 8. Conclusión

Las protecciones P0 funcionan para el caso uncertain con cargo vivo y `refunded_at` nulo. No funcionan para este incidente, porque el sistema declaró el fallo definitivo, marcó refunded sin evidencia y liberó el carrito.

Hay riesgo vigente de nuevo cobro del mismo carrito y de compensación duplicada por recuperación administrativa, hasta conciliar EfevooPay y Odessa.
