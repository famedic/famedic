# Riesgos y decisiones pendientes

## Hechos confirmados

- Tres compras del 20 dic se cobraron y no obtuvieron folio GDA: 3011, 3012, 3013. Total $3,098.29.
- El último pedido GDA confirmado fue 3010 a las 10:52:43.
- Tras `Coding construido`, las tres fallas esperaron 10 s y no dejaron dump de paciente ni de médico.
- `service-request` no se envió.
- La excepción original se descartó.
- EfevooPay respondió HTTP 200 con rechazo de cancelación; FAMEDIC marcó 6277 y 6279 como refunded y las borró en lógico.
- Odessa 6278 se marcó refunded sin API de reversión.
- El mismo rechazo EfevooPay aparece en 12 transacciones históricas por $13,732.05.
- Hay 7 refunds Odessa históricos por $4,822.29 sin evidencia de reversión.
- Los carritos de las tres compras siguen activos.
- No hay segundo cobro observado de esos clientes hasta el corte del respaldo.
- Las protecciones P0 no se activaron porque el estado quedó `failed` + `refunded`.

## Hipótesis

- El POST a `/patient` falló por connect timeout de 10 s de Laravel.
- GDA pudo haber recibido o no esas altas de paciente.
- El correo Odessa de 6278 pudo haberse enviado; no está en `laravel.log`.

## Pendiente de evidencia externa

- Nightwatch en las tres ventanas del 20 dic.
- GDA: si recibió `/patient` y si existen requisitions 3011–3013.
- EfevooPay: estado real de cargos 652041, 652053 y de las otras 10 cancelaciones rechazadas.
- EfevooPay: códigos oficiales de `getRefund`, diferencia cancelación/devolución, operaciones liquidadas.
- Odessa: si procesó la devolución de `1429857656` y de las otras 6 referencias.
- PayPal: confirmación de las 13 devoluciones internas, hoy no verificables aquí.
- Si `ODESSA_REFUND_REPORT_EMAILS` estaba configurado en producción el 20 dic.

## Importes de conciliación

| Rubro | Operaciones | Importe | Criterio |
|---|---|---|---|
| Incidente 20 dic | 3 | $3,098.29 | cobrado, sin folio, refund interno no confirmado |
| EfevooPay rechazo explícito histórico | 12 | $13,732.05 | incluye 6277 y 6279 |
| Odessa marcado refunded | 7 | $4,822.29 | incluye 6278 |
| **Conciliación obligatoria (Efevoo rechazo + Odessa)** | **19** | **$18,554.34** | evidencia negativa o ausente |
| EfevooPay con `codigo=00` almacenado | 25 | $49,709.28 | no se declaran incorrectos; confirmación de fondos recomendable |
| PayPal refunded interno | 13 | $18,377.65 | no verificable sin PayPal |

No sumar otra vez el incidente encima de los $18,554.34: ya está incluido.

Ventanas:

- Desde 1 dic 2026: 4 refunds, $5,840.88 (6252 + incidente).
- Últimos 90 días desde 22 sep 2026: 22 refunds, $36,549.52.
- Histórico: 57 refunds, $86,641.27.

## Riesgos vigentes

1. Nuevo cobro de los carritos 2665, 2690 y 2691.
2. Recuperación admin con saldo a favor sobre 3011–3013 porque `isSuccessfulPayment()` sigue verdadero.
3. Reintentar GDA y duplicar paciente si `/patient` sí creó registro.
4. Seguir marcando refunds EfevooPay rechazados: el defecto es histórico.
5. Reportes que omiten soft-deleted y dan por cerrado un cargo vivo.
6. Completar GDA y además devolver, o devolver y además compensar con saldo.

## Decisiones que debe tomar operación

1. Por cada venta del incidente: ¿completar pedido GDA o devolver de verdad? Una sola vía.
2. ¿Congelar checkout de laboratorio hasta validar `/patient`?
3. ¿Contactar ya a los tres clientes, sin afirmar que el dinero fue devuelto?
4. ¿Auditar con EfevooPay las 12 cancelaciones rechazadas, incluidas compras con folio GDA confirmado como 2988?
5. ¿Pedir a Odessa el estado de las 7 referencias?
6. ¿Autorizar el protocolo 15, sin altas reales?
7. ¿Tratar recover/replace de estas compras como bloqueado hasta conciliar?

## Medidas temporales, sin cambiar código todavía

- No usar recover con saldo a favor en 3011–3013.
- No pedir a los clientes que vuelvan a pagar.
- Revisar a mano si esos carritos reciben un nuevo checkout.
- Conciliar cargos en los portales de EfevooPay y Odessa.
- Pedir a GDA las tres requisitions y las altas de paciente.
- Buscar en Nightwatch las ConnectionException de `/patient`.
- Tratar cualquier nuevo `GdaOrderDefinitiveException` como incidente financiero, no como fallo local inocuo.
- En cancelaciones admin, no dar por bueno un refund EfevooPay solo porque FAMEDIC muestre refunded.

## Confirmación de esta fase

No se modificó código de aplicación, configuración ni base de datos. No se ejecutaron reembolsos, cobros, pedidos ni llamadas a GDA, Odessa, EfevooPay, producción, staging o Nightwatch. Los únicos archivos nuevos son estos entregables de diagnóstico y el CSV de conciliación. El canvas del incidente se actualizó como artefacto de análisis.
