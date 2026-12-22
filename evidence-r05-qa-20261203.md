# R05 / IT-0005 — evidencia sanitizada

- Ambiente: `staging.famedic.com.mx`
- Release/SHA: `84701921 / da6fddd5d363eaf2dd83f0cc0378fd3374935151`
- Folio: `QA-B2-R05-20261203-01`
- Consumidor: C13611
- Estudio: OLAB 2432
- Concierge: Laliyo

## Resultado funcional

- Baseline previo: 0 citas; líneas `7670`, `7671`; borrador `515`.
- Cita creada por la corrida: `1003`.
- Confirmación concierge: completada para la cita `1003`.
- Checkout consumidor: «Confirmar compra» habilitado.
- Compra y pago: no ejecutados.

## Cierre

- Limpieza: cita `1003` eliminada por la política de eliminación de citas del
  concierge; no se ejecutó reset general.
- Readback posterior: `1003` ausente; `1001` intacta.
- Líneas posteriores: `7670` y `7671` presentes, sin cambios.
- Borrador posterior: `515` presente, sin cambios.
- Compras nuevas atribuibles a la ventana: `0`.
- Credenciales, OTP, tokens y datos sensibles: omitidos.

Veredicto: `PASS_QA`.
