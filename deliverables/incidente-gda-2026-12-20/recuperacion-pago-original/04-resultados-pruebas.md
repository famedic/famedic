# Resultados de pruebas

Entorno: `scripts/run-isolated-pest.sh`. Base desechable `famedic_test_description_ia_*`. `FAMEDIC_ISOLATED_TEST_RUN=1`. GDA y procesadores mockeados. Sin llamadas reales.

Comando:

```bash
bash scripts/run-isolated-pest.sh tests/Feature/Laboratory/RecoverOriginalPaymentGdaLaboratoryPurchaseTest.php tests/Feature/Laboratory/RecoverUncertainGdaLaboratoryPurchaseTest.php
```

Resultado final: **22 passed (117 assertions)**. Duración: 89.12 s.

La migración nueva corrió solo en la base de testing. El respaldo `famedic` siguió sin tablas `laboratory_original_payment_*` y sin la migración `2026_12_21_100000_create_original_payment_recovery_tables`.

## Cobertura pedida

| # | Caso | Prueba | Resultado |
|---|---|---|---|
| 1 | EfevooPay confirmado | `efevoopay original payment recovery succeeds after confirmed charge` | Pasa |
| 2 | Odessa confirmado | `odessa original payment recovery succeeds after confirmed charge` | Pasa |
| 3 | Transacción soft-deleted conciliada | `soft deleted reconciled transaction can be recovered` | Pasa |
| 4 | Devolución confirmada | `recovery is blocked when refund is confirmed` | Pasa |
| 5 | Devolución pendiente | `recovery is blocked when refund is pending` | Pasa |
| 6 | Sin evidencia de pago | `recovery is blocked when charge evidence is missing` | Pasa |
| 7 | Pedido GDA ya confirmado | `recovery is blocked when gda order is already confirmed` | Pasa |
| 8 | Compensación incompatible | `recovery is blocked when incompatible compensation exists` | Pasa |
| 9 | Solicitudes simultáneas | `simultaneous recovery requests are blocked by lock` | Pasa |
| 10 | Usuario no autorizado | `unauthorized users cannot recover with original payment` | Pasa |
| 11 | Fallo GDA antes de enviar | `gda failure before sending the order does not refund or charge` | Pasa |
| 12 | Timeout después de enviar | `timeout after sending the order marks uncertain and blocks retry` | Pasa |
| 13 | Persistencia local fallida | `persistence failure after successful gda response blocks a second post` | Pasa |
| 14 | Cita original | `original appointment studies prices and folio are preserved` | Pasa |
| 15 | Estudios y precios originales | misma prueba; el catálogo de fixture tiene otro precio y nombre | Pasa |
| 16 | Folio GDA persistido | pruebas de éxito EfevooPay y cita | Pasa |
| 17 | Sin transacciones nuevas | `recovery does not create charges refunds coupons or extra transactions` | Pasa |
| 18 | Sin saldo a favor | misma prueba y éxito EfevooPay | Pasa |
| 19 | Sin nuevo cobro | mocks de `ChargeEfevooPaymentMethodAction` y `ChargeOdessaAction` no invocados | Pasa |
| 20 | Sin devolución automática | mock de `RefundTransactionAction` no invocado | Pasa |
| 21 | Historial de transacción | soft-deleted conserva `gateway_response` de rechazo | Pasa |
| 22 | No regresión de saldo a favor | `existing balance coupon recovery still works` y `RecoverUncertainGdaLaboratoryPurchaseTest` | Pasa |

Los fixtures usan marcas OLAB, Swisslab y Jenner, importes 206429, 57400 y 46000, y referencias de cargo de prueba. No usan datos personales de los clientes reales.

## Recuperación existente

`RecoverUncertainGdaLaboratoryPurchaseTest`: 6 passed.

- superadmin recupera con cupón de saldo
- clona cita
- saldo mayor al total es elegible
- compra histórica sin folio es elegible
- no recupera si GDA ya está confirmado
- admin sin permiso no recupera

## Verificación adicional

- El detalle admin de la compra 3013 en el respaldo restaurado respondió HTTP 200 en una consulta autenticada interna de solo lectura.
- `canRecoverGdaWithOriginalPayment` quedó `false` en ese entorno porque las tablas nuevas no existen ahí, a propósito.
- La compra 3013 siguió `failed` / `gda_order_id = 0`.
- Vite aplicó HMR sobre `LaboratoryPurchase.jsx` sin error de compilación.
- No se inició sesión en el navegador: no hay credencial local autorizada y no se usaron cuentas del respaldo restaurado.
- No se abrió el modal contra 3013, porque esta fase no autoriza migrar ese respaldo ni recuperar compras reales.
