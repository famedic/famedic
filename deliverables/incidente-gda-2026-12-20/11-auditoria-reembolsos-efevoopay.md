# Auditoría de reembolsos EfevooPay

Fase de solo lectura. No se llamó a EfevooPay. Los códigos de éxito se toman únicamente de respuestas almacenadas y de `config/efevoopay.php`. Cualquier código no documentado queda pendiente de confirmación con el proveedor.

## 1. Flujo que se ejecutó tras el fallo GDA

1. `CreateGDAQuotationAction` lanza `GdaOrderDefinitiveException`.
2. `FulfillLaboratoryCartOrderAction` marca la compra `gda_status = failed`.
3. `OrderAction::__invoke` captura cualquier `Throwable` que no sea `GdaOrderResultUncertainException` y llama `RefundTransactionAction::__invoke`.
4. `RefundTransactionAction::refund` elige gateway `efevoopay`.
5. `refundEfevooPayTransaction` llama `EfevooPayService::refundTransaction`.
6. Si el método devuelve `true`, `__invoke` hace `$transaction->delete()` (soft delete).

El mismo `RefundTransactionAction` se usa en cancelación administrativa (`DeleteLaboratoryPurchaseAction`) y en otros productos. La deficiencia no es exclusiva del checkout de laboratorio.

## 2. Transacciones 6277 y 6279

| Campo | 6277 / compra 3011 | 6279 / compra 3013 |
|---|---|---|
| Cargo EfevooPay | 652041 | 652053 |
| Importe | $2,064.29 | $460.00 |
| Cobro | 20 dic 15:52:19 | 20 dic 23:49:04 |
| Reembolso interno | 20 dic 15:52:32 | 20 dic 23:49:17 |
| `gateway_status` | refunded | refunded |
| `payment_status` | NULL | NULL |
| Soft delete | sí | sí |
| Compra | failed, folio 0 | failed, folio 0 |

Respuesta almacenada en ambos casos, también presente en logs:

- `success`: true
- `status`: 200
- `data.error`: `Error`
- `data.mensaje`: `No se puede cancelar la transaccion: Sin información`
- `data.codigo`: ausente

## 3. Endpoint y validaciones

`EfevooPayService::refundTransaction`:

- Obtiene token con `getClientToken('refund')`. El token de cliente exige `data.codigo === '100'`.
- POST a `config('efevoopay.api_url')` (por defecto `https://intgapi.efevoopay.com/v1/apiservice`).
- Cuerpo: `method = getRefund`, `payload.id =` cargo, `payload.token`.
- Timeout cURL: 30 s. Sin reintentos.
- `request()` marca `success = true` si HTTP está entre 200 y 299. No interpreta el cuerpo.

`RefundTransactionAction::refundEfevooPayTransaction` valida:

1. Que exista `gateway_transaction_id`.
2. Que `response['success']` sea verdadero. Un HTTP 200 pasa.
3. Que **si** existe `data.codigo`, sea `'00'`. Si `codigo` no viene, no rechaza.
4. No revisa `data.error`, `data.mensaje` ni la ausencia de `codigo`.

**Hecho:** HTTP 200 + cuerpo de rechazo de negocio + `codigo` ausente hizo que el método devolviera `true`.

**Hecho:** el log `Refund response EfevooPay` guardó el rechazo. No hubo `Refund rechazado por EfevooPay` ni `Refund falló por HTTP`.

`config/efevoopay.php` documenta `'00' => 'Aprobado o completado con éxito'` para respuestas reales del comercio. Esta fase **no** confirma con el proveedor que `getRefund` use exactamente el mismo código, aunque las 25 devoluciones EfevooPay no rechazadas del histórico sí almacenaron `data.codigo = 00` junto con `id`, `numref`, `numtxn` y `descripcion`.

## 4. Por qué se marcó refunded y se hizo soft delete

Condición que permitió el marcado:

```216:228:app/Actions/Transactions/RefundTransactionAction.php
            if (!$response['success']) {
                Log::error('Refund falló por HTTP');
                return false;
            }

            $data = $response['data'] ?? [];

            // Validar código de negocio
            if (isset($data['codigo']) && $data['codigo'] !== '00') {
                Log::error('Refund rechazado por EfevooPay', $data);
                return false;
            }

            $transaction->update([
                'refunded_at' => now(),
                'gateway_status' => 'refunded',
                'gateway_response' => $response,
            ]);
```

Después, `__invoke` borra en lógico toda transacción cuyo `refund()` devolvió `true`. El soft delete es el camino normal de un reembolso considerado exitoso, no un paso extra del incidente.

Impacto del soft delete:

- `Transaction` usa `SoftDeletes`. Consultas por defecto ocultan 6277 y 6279.
- `LaboratoryPurchase::transactions()` usa `withTrashed()`, así que el detalle de compra administrativa todavía puede verlas.
- Reportes o conciliaciones que consulten `transactions` sin `withTrashed()` las omiten.
- `UncertainGdaPaymentGuard` exige `refunded_at` nulo; el soft delete refuerza la ocultación, pero el desbloqueo del carrito lo causa `refunded_at`, no el borrado.
- Quedan 50 transacciones soft-deleted **sin** `refunded_at` en el histórico. Esas sí pueden desaparecer de guardas que no usan `withTrashed`.

## 5. Cancelación, devolución y operaciones liquidadas

En el código, EfevooPay solo expone `getRefund`. No hay un método separado de cancelación versus devolución. El mensaje del proveedor habla de “cancelar”. FAMEDIC trata esa llamada como reembolso.

El código **no** distingue:

- cargo del mismo día aún cancelable
- cargo ya liquidado que requeriría devolución
- cargo inexistente o no encontrado (`Sin información`)

Tampoco consulta `getTransactions` / `getTranSearch` antes ni después de `getRefund`. Esos métodos existen en `EfevooPayService::searchTransactions` y no se usan en el flujo de reembolso.

No se inventan códigos de éxito de `getRefund`. Pendiente con el proveedor:

- código de cancelación aceptada
- código de devolución aceptada
- diferencia entre cancelación y refund si el cargo ya se liquidó
- significado exacto de `Sin información`
- si HTTP 200 puede acompañar un rechazo de negocio de forma habitual

## 6. Otros flujos con la misma deficiencia

Cualquier llamada a `RefundTransactionAction` sobre EfevooPay pasa por la misma validación:

- checkout de laboratorio (`OrderAction`)
- cancelación administrativa de compra
- farmacia en línea
- suscripción de atención médica
- replay de PayPal no aplica a Efevoo, pero el action es compartido

No hay pruebas automatizadas que envíen HTTP 200 con `data.error` y `codigo` ausente.

## 7. Hallazgo histórico

El respaldo contiene **12** transacciones EfevooPay marcadas `refunded` cuya respuesta almacenada es el mismo rechazo `No se puede cancelar la transaccion: Sin información`. Suman **$13,732.05**. Incluyen 6277 y 6279.

Las otras 10 son anteriores al 20 de diciembre; varias corresponden a compras con folio GDA confirmado. Eso indica un defecto preexistente: FAMEDIC ha estado marcando reembolsos EfevooPay rechazados como exitosos al menos desde febrero de 2026.

Las 25 devoluciones EfevooPay restantes tienen `data.codigo = 00` en la respuesta almacenada. No se clasifican automáticamente como incorrectas.

## 8. Evidencia mínima para dar una devolución por completada

Antes de marcar `refunded` y antes de soft-delete:

1. HTTP 2xx.
2. Cuerpo JSON interpretable.
3. Ausencia de `data.error` de negocio.
4. Presencia de un código de éxito **confirmado por EfevooPay para `getRefund`**. Hoy el código local asume `00` solo cuando el campo existe.
5. Identificadores de la operación de devolución (`numref` / `numtxn` u equivalentes documentados).
6. Consulta posterior `getTransactions`/`getTranSearch` que muestre el cargo cancelado o devuelto.
7. Si el cargo ya estaba liquidado, evidencia de devolución, no solo de intento de cancelación.

Mientras falte esa evidencia, el estado interno debe permanecer cobrado / reembolso pendiente, y el carrito no debe reabrirse para un nuevo cobro.
