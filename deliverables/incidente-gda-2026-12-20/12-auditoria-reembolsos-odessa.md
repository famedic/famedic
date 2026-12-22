# Auditoría de devolución Odessa — transacción 6278

Fase de solo lectura. No se llamó a Odessa. No se reenviaron correos.

## 1. Cargo original

Compra 3012, Swisslab, cliente interno 156, $574.00.

`ChargeOdessaAction`:

1. Obtiene token privado Odessa.
2. Crea transacción local con `reference_id = pending`.
3. Consulta saldo.
4. POST `{ODESSA_URL}applyCharge` con Bearer token, monto 574.00 e id local de transacción 6278.
5. Exige HTTP exitoso, `response.errorCode = 0` y `response.transactionOds` no vacío.
6. Persiste `reference_id` y `gateway_transaction_id` = `1429857656`, `payment_status = completed`, `gateway_status = completed`.

**Hecho de respaldo:** la transacción 6278 tiene referencia Odessa `1429857656`, se creó el 20 dic 18:46:37 y el cobro quedó `completed`.

**Hecho de logs:** a las 18:46:39 ya existía la compra 3012 y arrancó `CreateGDAQuotationAction`. El extracto de esa ventana no muestra un fallo de `applyCharge`. El cargo se considera capturado.

`gateway_response` de 6278 quedó NULL. El cuerpo original de Odessa no se persistió en esa columna.

No hay `payment_attempts` para el carrito 2690. Odessa no usa el mismo rastro de intentos que EfevooPay en este incidente.

## 2. Qué ocurrió después del fallo GDA

A las 18:46:49, diez segundos después de `Coding construido`:

- `RefundTransactionAction::refund` inició para 6278.
- Gateway determinado: `odessa`.
- `refundOdessaTransactionNew` se ejecutó.
- A las 18:46:50 la compra quedó failed y se registró `GdaOrderDefinitiveException`.
- La transacción quedó `refunded_at = 18:46:50`, `gateway_status = refunded`, `payment_status` siguió `completed`, y se aplicó soft delete.

## 3. Mecanismo real de “devolución”

No existe en `app/Actions/Odessa` ningún método de reversión, cancelación o refund.

`refundOdessaTransactionNew`:

1. Llama `refundOdessaTransactionOld`.
2. Si `services.odessa.refund_report_emails` tiene destinatarios, envía `OdessaPaymentRefunded` por correo.
3. Actualiza la transacción a `refunded_at` + `gateway_status = refunded`.
4. Devuelve `true` aunque el correo no se haya enviado, porque el `if` de destinatarios solo envuelve la notificación.
5. `RefundTransactionAction::__invoke` hace soft delete.

El correo dice textualmente que el reembolso “requiere su procesamiento correspondiente”. Es una **solicitud administrativa**, no una confirmación de Odessa.

Los logs productivos revisados no contienen el asunto `Solicitud de reembolso - Odessa`. Eso no prueba que el correo no saliera: el canal de mail no necesariamente escribe ese asunto en `laravel.log`. Esta fase no leyó bandejas de correo.

## 4. Estados que FAMEDIC no distingue

Hoy Odessa solo tiene, en la práctica:

- cobro `completed`
- marca interna `refunded` después de notificar

No existen estados separados para:

- solicitud de devolución
- devolución pendiente
- devolución ejecutada
- devolución confirmada
- devolución fallida

Tampoco hay webhook ni consulta posterior a Odessa para cerrar el ciclo.

## 5. Histórico Odessa

Hay 7 transacciones Odessa marcadas `refunded`, por **$4,822.29**. Ninguna tiene `gateway_response` de reversión. Todas requieren confirmación de Odessa, incluida 6278.

## 6. Flujo administrativo seguro propuesto

Mientras no exista API de reversión confirmada por Odessa:

1. No marcar `refunded` al enviar el correo.
2. Registrar `refund_requested_at`, destinatarios y referencia Odessa.
3. Dejar la compra en un estado de intervención, sin reabrir el carrito.
4. Un administrador concilia con Odessa usando la referencia `1429857656` y el importe.
5. Solo con acuse verificable (folio Odessa de reversión, estado de cuenta o confirmación escrita del proveedor) marcar `refund_confirmed_at`.
6. Si Odessa rechaza o no responde, dejar `refund_failed` / `refund_pending` y no habilitar un nuevo cobro del mismo carrito.
7. No compensar con saldo a favor hasta saber si el cargo Odessa sigue vivo.

La notificación actual puede conservarse como aviso al proveedor, siempre que deje de disparar el marcado de éxito.
