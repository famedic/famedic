# Riesgos y limitaciones

## Limitaciones de esta fase

- No se recuperaron 3011, 3012 ni 3013.
- No se llamó a GDA, EfevooPay, Odessa, producción ni staging.
- No se migró el respaldo restaurado.
- La conciliación registra evidencia capturada por un administrador. Esta fase no consulta en vivo al proveedor ni a GDA.
- En `local`, `CreateGDAQuotationAction` simula el pedido salvo `GDA_FORCE_REAL_API`. Una validación posterior debe saber si está simulando o llamando de verdad.
- El navegador mostró el login local. No se autenticó el panel con cuentas del respaldo. El detalle 3013 se comprobó por request interno de solo lectura.

## Riesgos vigentes

1. **Recover con saldo a favor sigue disponible.** `Recuperar mismo pedido` no se modificó. Sobre 3011–3013 puede seguir apareciendo si hay pago considerado exitoso y saldo. Operación debe bloquearlo hasta conciliar.
2. **Carritos reabiertos.** `refunded_at` sigue desbloqueando un nuevo cobro. P0.4 no se implementó en esta fase.
3. **Alta de paciente no idempotente.** La recuperación vuelve a llamar `CreatePatientAction`. Si GDA ya creó paciente el 20 dic, puede duplicarlo. El pedido no debería duplicarse si la requisición se verifica antes.
4. **Evidencia administrativa.** Un administrador podría capturar una referencia falsa. El sistema exige la referencia, no valida el portal del proveedor.
5. **`refund_rejected` no habilita.** Hay que registrar después `confirmed_applied` con evidencia de vigencia. Es deliberado.
6. **Permiso nuevo.** Hasta migrar el entorno autorizado, la opción no aparece. El detalle admin del respaldo sigue cargando.
7. **Automatización posterior.** Tras confirmar GDA se dispara la automatización normal de pedido. No cobra, pero puede enviar avisos. En una validación real hay que contemplarlo.
8. **Doble vía financiera.** Completar GDA y además devolver, o devolver y compensar, sigue siendo un riesgo operativo si no se elige una sola vía.

## Dependencias P0 no implementadas

Siguen haciendo falta antes de producción:

- validar el cuerpo de `getRefund` EfevooPay;
- no marcar Odessa refunded al notificar;
- no hacer soft delete hasta devolución confirmada;
- bloquear nuevo cobro del carrito con cargo no conciliado;
- impedir compensaciones mientras el cargo original siga vivo.

Esta fase solo añadió la conciliación y la recuperación con pago original.

## Estado de preparación

La funcionalidad está lista para una **validación controlada posterior** en un entorno de testing o staging autorizado, con migración, mocks o GDA de prueba, y sin usar todavía 3011–3013.

No está lista para ejecutarse sobre las compras reales. Faltan:

- evidencia de EfevooPay, Odessa y GDA;
- autorización operativa;
- migración del entorno destino;
- bloqueo temporal del recover con saldo a favor sobre esas tres compras.
