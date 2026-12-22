# Diseño de recuperación con pago original

Alcance: recuperar un pedido GDA fallido usando el cargo original ya aplicado. Sin nuevo cobro, sin saldo a favor, sin cupón y sin reembolso automático.

## 1. Flujo administrativo

Tres pasos explícitos, todos auditados:

1. **Conciliar.** El administrador registra el estado financiero verificado con el proveedor y la evidencia de que GDA no tiene pedido para la requisición.
2. **Corregir.** Solo si el estado conciliado es `confirmed_applied`, se restaura la transacción soft-deleted y se limpia `refunded_at`. Se conserva `gateway_response`.
3. **Recuperar.** Se genera el pedido GDA con la compra y el pago originales.

La casilla de verificación GDA no basta: también se exige referencia de proveedor y referencia GDA.

## 2. Estados financieros

| Valor | Etiqueta | ¿Permite recuperar? |
|---|---|---|
| `confirmed_applied` | Pago original confirmado y vigente | Sí, tras corrección |
| `refund_confirmed` | Devolución confirmada | No |
| `refund_rejected` | Devolución rechazada | No por sí sola |
| `refund_pending` | Devolución pendiente | No |
| `refund_uncertain` | Devolución incierta | No |
| `unverified` | Pago no verificado | No |

`refunded_at` no acredita devolución. Una devolución rechazada tampoco acredita por sí sola que el cargo siga aplicado. Solo `confirmed_applied`, respaldado por referencia del proveedor, habilita la corrección y la recuperación.

## 3. Elegibilidad

La recuperación exige:

- compra existente y no cancelada;
- GDA fallido, pendiente o sin folio válido; no `confirmed` ni `uncertain`;
- estudios con `gda_id`, nombre y precio original;
- cliente asociado;
- transacción original localizada con `withTrashed()`;
- evidencia de cargo (`gateway_transaction_id` o `reference_id` distintos de `pending`);
- importe de transacción igual al total o al neto de la compra;
- ausencia de reemplazo o saldo a favor activo sobre esa compra;
- conciliación vigente de la misma transacción;
- corrección financiera ya aplicada;
- transacción restaurada y sin `refunded_at`;
- ausencia de intento previo incierto, con fallo de persistencia o ya confirmado.

La opción de menú se muestra a Administrador o superadmin con permiso `laboratory-purchases.manage.recover-gda-original-payment`, si la compra no está cancelada ni confirmada en GDA. El backend vuelve a autorizar en policy y Form Request.

## 4. Conciliación y corrección

Tabla `laboratory_original_payment_reconciliations`:

- compra, transacción, administrador, fecha;
- estado financiero, proveedor, referencia de verificación, motivo;
- snapshot de la transacción;
- respuesta histórica de devolución sanitizada;
- evidencia GDA;
- fecha, autor y snapshot de la corrección.

La corrección:

- restaura la transacción si estaba soft-deleted;
- pone `refunded_at = null`;
- si `gateway_status` era `refunded`, lo deja `completed`;
- no sobrescribe `gateway_response`.

Cada nueva conciliación inserta una fila. El historial anterior permanece.

## 5. Recuperación técnica

`RecoverLaboratoryPurchaseWithOriginalPaymentAction`:

1. Autoriza `recoverGdaWithOriginalPayment`.
2. Toma lock de caché `gda-recover-original:{id}`.
3. Toma lock MySQL `original-recover:{id}` vía `UncertainGdaPaymentGuard`.
4. Registra el intento con correlation ID, motivo y estados previos.
5. Revalida elegibilidad.
6. Arma ítems no persistidos desde los estudios originales.
7. Llama solo `CreateGDAQuotationAction` con el id de compra original.
8. Valida folio y consecutivo con `GdaOrderConfirmation`.
9. Persiste identificadores y `gda_status = confirmed`.
10. Conserva transacción, cita, estudios, precios y documentos.
11. Libera ambos locks.

No llama:

- `FulfillLaboratoryCartOrderAction`
- `OrderAction`
- actions de cobro EfevooPay, Odessa, PayPal o Hey Banco
- `RefundTransactionAction`
- aplicación o creación de cupones

En entorno `local`, `CreateGDAQuotationAction` simula folio salvo que `GDA_FORCE_REAL_API` esté activo. Las pruebas mockean la acción y no llaman a GDA.

## 6. Errores

| Etapa | Estado del intento | Compra | Reintento |
|---|---|---|---|
| Elegibilidad | `blocked` | intacta | sí, tras corregir bloqueo |
| Preparación GDA / fallo antes de envío | `failed_before_send` | permanece `failed` | sí, misma conciliación |
| Envío sin confirmación | `uncertain_after_send` | `uncertain` | no, hasta nueva conciliación |
| GDA OK y persistencia local fallida | `persistence_failed` | `uncertain`, folio guardado si es posible | no, hasta verificar GDA |
| Éxito | `confirmed` | `confirmed` | no |

En ningún fallo se cobra, se reembolsa ni se genera saldo a favor. Se guarda la clase de excepción, no el payload clínico ni tokens.

## 7. Modal

El modal muestra compra, marca, método, transacción, referencia, importe, estado financiero, estado GDA, verificación GDA, estudios, sucursal, cita, nuevo cobro `$0.00`, saldo `$0.00`, evidencia y motivo obligatorio. Incluye la advertencia pedida. El botón de recuperar permanece deshabilitado mientras haya bloqueos o el motivo tenga menos de 10 caracteres.

## 8. Persistencia nueva

- `laboratory_original_payment_reconciliations`
- `laboratory_original_payment_recoveries`
- permiso `laboratory-purchases.manage.recover-gda-original-payment`

La migración se aplicó solo en bases desechables de testing. No se ejecutó sobre el respaldo restaurado.

## 9. Dependencia P0

No se implementó el plan P0 completo de reembolsos. La protección indispensable de esta fase es no recuperar sin conciliación acreditada. Siguen pendientes, fuera de este alcance:

- validar de verdad las respuestas de `getRefund` EfevooPay;
- no marcar Odessa como refunded al enviar el correo;
- bloquear un nuevo cobro del carrito mientras el cargo no esté conciliado;
- impedir recover con saldo a favor sobre 3011–3013.

Esas correcciones siguen siendo necesarias antes de operar producción, pero no eran requisito para construir la vía de pago original en local.
