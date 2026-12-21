# Guía operativa para recuperar con pago original

Esta guía describe el uso previsto. En esta fase no se ejecutó sobre 3011, 3012 ni 3013.

## Quién puede usarla

Solo un usuario con rol Administrador o superadmin y el permiso `laboratory-purchases.manage.recover-gda-original-payment`. El backend rechaza cualquier otro usuario aunque conozca la URL.

## Cuándo usarla

Usar **Recuperar con pago original** cuando:

- el cliente ya fue cobrado;
- GDA no generó un folio válido;
- el proveedor confirma que el cargo sigue aplicado;
- GDA confirma que no existe pedido para esa requisición;
- no se va a devolver el dinero ni a compensar con saldo a favor.

No usar **Recuperar mismo pedido** en estos casos: esa opción consume saldo a favor.

## Pasos

1. Abrir `/admin/laboratory-purchases/{id}`.
2. En Acciones, elegir **Recuperar con pago original**.
3. Revisar compra, marca, método, transacción, referencia, importe, estudios, sucursal y cita.
4. Confirmar que **Nuevo cobro** y **Saldo a favor utilizado** muestran `$0.00 MXN`.
5. Leer la advertencia: se usará el pago original; no habrá nuevo cargo ni saldo a favor.
6. Registrar la conciliación:
   - estado financiero verificado con el proveedor;
   - referencia de esa verificación;
   - motivo;
   - referencia y motivo de la verificación GDA.
7. Si el estado es **Pago original confirmado y vigente**, aplicar la corrección financiera auditada.
8. Capturar el motivo de recuperación, mínimo 10 caracteres.
9. Ejecutar **Recuperar con pago original** solo cuando el modal ya no muestre bloqueos.

## Qué no hacer

- No marcar el pago como vigente solo porque `refunded_at` exista o porque EfevooPay haya rechazado la cancelación.
- No recuperar si la devolución está confirmada, pendiente o incierta.
- No recuperar si GDA ya tiene folio, o si un intento anterior quedó incierto.
- No generar saldo a favor “por si acaso”.
- No pedir al cliente que vuelva a pagar.
- No reintentar de inmediato si el sistema dejó la compra en `uncertain`.

## Si GDA falla

- Fallo antes de enviar: la compra permanece fallida. Se puede corregir la causa y reintentar con la misma conciliación.
- Envío sin confirmación, o GDA exitoso con fallo local: la compra queda `uncertain`. Hay que consultar GDA con la requisición antes de cualquier otro intento.
- En todos los casos el cargo original debe permanecer intacto.

## Historial

La pestaña Historial muestra **Recuperaciones con pago original**, con estado, folio, motivo y correlation ID.
