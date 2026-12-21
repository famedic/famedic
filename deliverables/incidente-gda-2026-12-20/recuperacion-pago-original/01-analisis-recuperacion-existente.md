# Análisis de la recuperación GDA existente

Fase local. No se recuperó ninguna compra real. No se llamó a GDA ni a procesadores de pago. El respaldo restaurado `famedic` se consultó solo en lectura.

## 1. Superficie administrativa

Ruta: `/admin/laboratory-purchases/{id}`.

| Pieza | Ubicación | Rol |
|---|---|---|
| Detalle React | `resources/js/Pages/Admin/LaboratoryPurchase.jsx` | Menú de acciones, pestaña Historial |
| Modal actual | `resources/js/Components/Admin/RecoverGdaModal.jsx` | Recuperación con saldo a favor |
| Controlador | `app/Http/Controllers/Admin/LaboratoryPurchaseController.php` | `show`, `recoverGda`, `replaceGda` |
| Rutas | `routes/admin.php` | `POST .../recover-gda`, `POST .../replace-gda` |
| Política | `app/Policies/LaboratoryPurchasePolicy.php` | `recoverGda`, `replaceGda` |
| Request | `RecoverUncertainGdaLaboratoryPurchaseRequest` | Exige `coupon_id` |
| Acción | `RecoverUncertainGdaLaboratoryPurchaseAction` | Recupera el mismo pedido |
| Reemplazo | `CreateReplacementGdaLaboratoryPurchaseAction` | Crea otra compra |
| Pedido GDA | `CreateGDAQuotationAction` | Alta de paciente, médico y `service-request` |
| Confirmación | `GdaOrderConfirmation` | Folio y consecutivo válidos |
| Auditoría GDA | `LaboratoryGdaFailureLogService` | Solo resultados inciertos |

Referencia visual usada: detalle de la compra 3013 en el respaldo restaurado. Esa compra sigue `gda_status = failed` y `gda_order_id = 0`. La consulta autenticada interna del detalle respondió HTTP 200. No se modificó el registro.

## 2. Cómo funciona hoy `Recuperar mismo pedido`

La opción aparece si el usuario tiene `laboratory-purchases.manage.recover-gda` o es superadmin, y si `needsGdaRecovery()` es verdadero:

- la compra no está cancelada;
- no hay folio y consecutivo GDA confirmados;
- existe una transacción que `isSuccessfulPayment()` considera exitosa.

`canRecover()` añade:

- que no haya un `coupon_transaction` de laboratorio activo;
- que existan estudios;
- que cada `gda_id` siga en el catálogo actual;
- que el cliente tenga usuario;
- que exista al menos un cupón de saldo a favor aplicable al total actual de la compra.

El modal pide elegir un cupón de saldo. Al confirmar, la acción:

1. Toma el lock de caché `gda-recover:{id}`.
2. Valida y consume saldo a favor.
3. Reconstruye ítems de carrito desde el **catálogo actual**, no desde los precios originales de la compra.
4. Clona la cita si el catálogo actual exige cita.
5. Llama `CreateGDAQuotationAction` con el id de la compra original como requisición.
6. Persiste folio, consecutivo y `gda_status = confirmed`.
7. Aplica el cupón, marca el carrito de monitoreo y dispara automatización de pedido.

Si GDA queda incierto, marca la compra `uncertain` y registra `laboratory_gda_failure_logs` con operación `admin_recover`.

## 3. Por qué ese mecanismo no sirve para 3011, 3012 y 3013

Las tres compras se cobraron y no obtuvieron folio. FAMEDIC marcó devolución interna y soft delete, sin confirmación del proveedor.

| Compra | Marca | Transacción | Procesador | Referencia | Importe |
|---|---|---|---|---|---|
| 3011 | OLAB | 6277 | EfevooPay | cargo 652041 | $2,064.29 |
| 3012 | Swisslab | 6278 | Odessa | 1429857656 | $574.00 |
| 3013 | Jenner | 6279 | EfevooPay | cargo 652053 | $460.00 |

Problemas del recover actual frente a este incidente:

- Exige saldo a favor. El objetivo de esta fase es reutilizar el cargo original, no compensar.
- `isSuccessfulPayment()` puede seguir verdadero aunque `gateway_status = refunded`.
- Recalcula estudios y precios desde el catálogo vigente.
- Clona la cita en lugar de conservar la original.
- No exige evidencia del proveedor de que el cargo sigue aplicado.
- No distingue devolución confirmada, rechazada, pendiente o incierta.

La investigación previa ya advirtió el riesgo de compensar con saldo a favor mientras el cargo original sigue vivo.

## 4. Qué sí se puede reutilizar

Reutilizable sin pasar por saldo a favor:

- `CreateGDAQuotationAction`, que arma el pedido con `requisition.value` = id de compra.
- Construcción de contacto y domicilio desde los campos persistidos de la compra.
- `GdaOrderConfirmation` para validar folio y consecutivo.
- `GdaOrderResultUncertainException` y `GdaOrderDefinitiveException`.
- `LaboratoryGdaFailureLogService` para incertidumbre posterior al envío.
- `UncertainGdaPaymentGuard::withLock()` como lock MySQL compartido.
- Relación `LaboratoryPurchase::transactions()`, que ya usa `withTrashed()`.
- Política, requests, flash messages y menú Catalyst del detalle admin.
- Automatización posterior al pedido confirmado, sin cobro.

No reutilizable tal cual:

- `RecoverUncertainGdaLaboratoryPurchaseAction` completo, porque consume saldo, repricing de catálogo y clona citas.
- `FulfillLaboratoryCartOrderAction` y `OrderAction`, porque mezclan cobro, fulfillment y la política de reembolso automático.
- `RefundTransactionAction`.
- `CreateReplacementGdaLaboratoryPurchaseAction`.

## 5. Requisición GDA

`CreateGDAQuotationAction` envía `requisition.value` igual al id de la compra FAMEDIC. Reutilizar el mismo id es coherente con el pedido original, siempre que GDA confirme que esa requisición no tiene orden. Si GDA ya hubiera creado un folio, un segundo POST podría duplicar. Por eso la nueva vía exige evidencia de inexistencia antes de recuperar.

El coding de estudios usa `gda_id` y nombre. El precio de catálogo no viaja como importe de cobro en esa acción. Aun así, la nueva recuperación arma los ítems desde `laboratory_purchase_items` para no depender del catálogo actual.

## 6. Autorización existente

Las rutas admin usan `auth`, `admin` y `password.confirm`. Un cliente autenticado puede recibir 404 por el middleware admin, además del 403 de política.

`recoverGda` no exige rol `Administrador` de forma explícita: basta el permiso o superadmin. La nueva opción sí exige rol Administrador o superadmin, más el permiso nuevo, y vuelve a validarlo en backend.

## 7. Conclusión

La recuperación actual resuelve pedidos inciertos compensando con saldo a favor. El incidente del 20 de diciembre necesita otra vía: conservar compra, pago, estudios, precios y cita, y solo generar el pedido GDA pendiente. Esa vía no debe llamar a `FulfillLaboratoryCartOrderAction` ni a ningún action de cobro o reembolso.
