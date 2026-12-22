# Plan de correcciones priorizadas

No implementar todavía. Reutilizar mecanismos existentes: `UncertainGdaPaymentGuard`, `GdaOrderResultUncertainException`, `GdaPaymentDiagnostics`, `LaboratoryGdaFailureLogService`, `GdaPayloadSanitizer`, `RefundTransactionAction`, herramientas admin de recover/replace.

## P0 — Protección financiera

### P0.1 Validar respuestas de reembolso EfevooPay

- Archivos: `app/Actions/Transactions/RefundTransactionAction.php`, `app/Services/EfevooPayService.php`, `config/efevoopay.php`
- Alcance: exigir HTTP 2xx **y** cuerpo de éxito. Rechazar `data.error`, mensaje de cancelación imposible y ausencia de código de éxito. Confirmar con EfevooPay el código de `getRefund` antes de codificarlo como único éxito. No asumir `00` si el proveedor documenta otro valor; `00` solo está observado en respuestas históricas almacenadas.
- Riesgos: un código mal confirmado puede bloquear reembolsos legítimos.
- Dependencias: documentación EfevooPay; consulta `searchTransactions` ya existente.
- Pruebas: HTTP 200 + `No se puede cancelar`; HTTP 200 sin `codigo`; HTTP 200 con código de éxito confirmado; timeout cURL.
- Aceptación: 6277/6279 no habrían quedado `refunded` con la respuesta almacenada.

### P0.2 No marcar refunded ante respuesta negativa o ambigua

- Archivos: `RefundTransactionAction.php`, `OrderAction.php` de laboratorio y equivalentes que reembolsan al fallar el fulfillment.
- Alcance: si el proveedor no confirma, dejar la transacción capturada, persistir la respuesta sanitizada y elevar intervención. No relanzar un segundo `getRefund` automático.
- Riesgos: el cliente ve un error después de un cobro; hay que mostrar “pago recibido, en revisión”.
- Dependencias: P0.1
- Pruebas: OrderAction con GDA definitivo y refund Efevoo rechazado.
- Aceptación: `refunded_at` permanece nulo; no hay soft delete.

### P0.3 Preservar trazabilidad

- Archivos: `RefundTransactionAction.php`, consultas admin/reportes que listen `Transaction` sin `withTrashed`.
- Alcance: no hacer soft delete hasta devolución confirmada. Si se conserva el delete histórico, las conciliaciones deben usar `withTrashed`.
- Riesgos: pantallas que asumen que refunded implica deleted.
- Dependencias: inventario de reportes.
- Pruebas: la transacción sigue visible para admin y guardas.
- Aceptación: 6277–6279 serían visibles en consultas por defecto.

### P0.4 Impedir nuevos cobros con cargo previo sin conciliar

- Archivos: `app/Services/Laboratory/UncertainGdaPaymentGuard.php`, `OrderAction.php`, checkout PayPal/Efevoo/Odessa que ya llaman al guard.
- Alcance: tratar `refunded_at` como insuficiente. Bloquear si hay compra del carrito cobrada y no conciliada, aunque esté `failed`. Incluir `withTrashed` en la búsqueda de transacciones. Un `payment_attempt` approved no se resuelve solo porque `refunded_at` exista.
- Riesgos: carritos bloqueados hasta conciliar; hace falta herramienta admin para desbloquear tras evidencia.
- Dependencias: P0.2
- Pruebas: carrito de 3011 no admite segundo cobro; mismo caso Odessa.
- Aceptación: el estado actual de 3011–3013 bloquearía un nuevo pago.

### P0.5 Evitar compensaciones duplicadas

- Archivos: `RecoverUncertainGdaLaboratoryPurchaseAction.php`, `CreateReplacementGdaLaboratoryPurchaseAction.php`, `Transaction::isSuccessfulPayment`
- Alcance: no recuperar ni reemplazar con saldo a favor si el cargo original no está confirmado como devuelto **ni** se va a reutilizar el mismo pago para completar GDA. `isSuccessfulPayment` no debe tratar `gateway_status=refunded` + `reference_id` como pago vivo sin mirar `refunded_at` y la evidencia del proveedor. Mientras el cargo siga vivo, la vía correcta es completar GDA o devolver de verdad, no ambas.
- Riesgos: bloquear recover legítimos de pedidos uncertain antiguos.
- Dependencias: P0.4; criterio operativo de conciliación.
- Pruebas: preview de recover sobre 3011–3013 no elegible para saldo a favor mientras el refund no esté confirmado.
- Aceptación: no se puede compensar dos veces la misma venta.

### P0.6 Odessa: no marcar refunded al notificar

- Archivos: `RefundTransactionAction.php`, `OdessaPaymentRefunded.php`
- Alcance: el correo queda como solicitud. Estado interno `refund_pending`. Confirmación manual con referencia Odessa.
- Riesgos: más trabajo operativo.
- Dependencias: buzón `ODESSA_REFUND_REPORT_EMAILS`; procedimiento con Odessa.
- Pruebas: refund Odessa no pone `refunded_at` ni soft delete.
- Aceptación: 6278 no se habría dado por devuelta.

## P1 — Integración GDA

### P1.1 Conservar la excepción original

- Archivos: `CreateGDAQuotationAction.php`, `GdaOrderDefinitiveException.php`, `CreatePatientAction.php`, `CreatePractitionerAction.php`
- Alcance: `throw new GdaOrderDefinitiveException($previous)` o, mejor, no usar definitive cuando el HTTP pudo salir. Mensajes técnicos sin payload.
- Riesgos: logs más grandes; hay que sanitizar.
- Dependencias: ninguna externa.
- Pruebas: timeout simulado de `/patient` deja `previous` ConnectionException.
- Aceptación: Nightwatch/laravel.log muestran la causa.

### P1.2 Identificar la etapa exacta

- Archivos: las tres actions GDA de checkout, `GdaPaymentDiagnostics.php`
- Alcance: log estructurado `stage=patient|practitioner|service-request`, duración, HTTP, clase de error.
- Riesgos: filtrar PII.
- Dependencias: P1.1
- Pruebas: fallo de paciente no se confunde con fallo de médico.
- Aceptación: un incidente igual deja la etapa en el log.

### P1.3 Reclasificar definitivo vs incierto

- Archivos: `CreateGDAQuotationAction.php`, `FulfillLaboratoryCartOrderAction.php`, `OrderAction.php`, `GdaOrderStatus`
- Alcance:
  - error local antes de HTTP: definitive posible
  - timeout o respuesta ambigua de paciente/médico: **uncertain**, sin refund automático
  - `service-request` ya enviado: uncertain, como hoy
- Riesgos: más pedidos en uncertain; recover debe cubrirlos.
- Dependencias: P0.4 para no reabrir cobro.
- Pruebas: timeout de paciente deja compra uncertain y no reembolsa.
- Aceptación: un caso como 3011 ya no dispara refund automático.

### P1.4 Timeouts y sanitización HTTP GDA

- Archivos: `CreatePatientAction.php`, `CreatePractitionerAction.php`, `CreateGDAQuotationAction.php`
- Alcance: timeouts explícitos, alineados con resultados (hoy 60 s) solo después de medir. Dejar de loguear `response->json()` en claro; usar `GdaPayloadSanitizer`.
- Riesgos: subir timeout sin medir puede alargar checkouts.
- Dependencias: protocolo 15.
- Pruebas: fake HTTP con delay.
- Aceptación: cada POST GDA tiene timeout visible en código y logs sin PII.

### P1.5 Circuito de protección si GDA no opera

- Archivos: checkout de laboratorio, posible flag operativo reutilizando configuración `services.gda`
- Alcance: si fallan N altas seguidas, impedir **nuevos cobros** de laboratorio hasta revisión. No cortar consulta de resultados.
- Riesgos: falso positivo deja de vender.
- Dependencias: P1.2 para contar fallos reales.
- Pruebas: tres fallos de paciente bloquean el siguiente cobro.
- Aceptación: no se acumulan ventas cobradas sin pedido.

## P2 — Recuperación operativa

### P2.1 Reutilizar recover/replace solo tras conciliar

- Archivos: acciones admin recover/replace, `LaboratoryPurchaseController.php`
- Alcance: completar GDA de 3011–3013 **sin volver a cobrar**, si GDA confirma que no hay orden y el cargo sigue vivo. Si el cargo ya se devolvió de verdad, no completar.
- Riesgos: duplicar folio si GDA sí creó algo; por eso primero consulta GDA.
- Dependencias: evidencia EfevooPay, Odessa y GDA.
- Pruebas: recover no cobra de nuevo.
- Aceptación: una sola vía por compra.

### P2.2 Consultar estado real antes de reintentar

- Archivos: `EfevooPayService::searchTransactions`, futuro consultor GDA de solo lectura, procedimiento Odessa.
- Alcance: admin ve cargo, refund y folio GDA antes de cualquier botón.
- Dependencias: APIs de consulta autorizadas.
- Aceptación: no hay reintento a ciegas.

### P2.3 Herramientas admin de intervención

- Archivos: admin de compras, `laboratory_gda_failure_logs`
- Alcance: listar failed/uncertain, refunds pendientes, cargos sin folio, Odessa pending. Registrar también fallos hoy clasificados definitive.
- Aceptación: 3011–3013 aparecen como “cobrado, GDA fallido, refund no confirmado”.

## P3 — Monitoreo y prevención

### P3.1 Alertas

- Fallos GDA consecutivos de `/patient` o checkout.
- Cobro sin `gda_status=confirmed` a los N minutos.
- Reembolso con HTTP 200 y cuerpo negativo.
- Odessa refund pending sin confirmación.
- Reutilizar `GdaPaymentDiagnostics` y Nightwatch; no registrar PII.

### P3.2 Pruebas

- Fallo después del cobro, por procesador.
- HTTP 200 con error de negocio EfevooPay.
- Timeout de paciente.
- Guard con `refunded_at` falso.
- Recover que no duplica compensación.

## Corrección mínima segura

1. Dejar de marcar `refunded` si EfevooPay no confirma éxito de negocio.
2. Dejar de marcar `refunded` Odessa al enviar el correo.
3. No soft-delete hasta confirmación.
4. Bloquear nuevo cobro del carrito mientras el cargo original no esté conciliado.
5. Conservar `previous` y la etapa GDA.

Eso no repara GDA, pero detiene la pérdida financiera y el doble cobro.
