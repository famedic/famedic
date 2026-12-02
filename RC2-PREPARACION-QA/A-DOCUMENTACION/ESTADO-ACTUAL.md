# Estado actual — Batch 2

## Candidato QA verificado

- Ambiente: staging.famedic.com.mx
- Release: 84573926
- SHA / REVISION: 16fe3a72929c2d3acce89eb08a04296f0fd032ff
- Inventario identity: coincidente y status=verified
- Autorización: QA-B2-B18-20261201-02
- Ventana: 2026-12-01T18:57:01-06:00 a 2026-12-01T20:57:01-06:00
- TTL máximo: 45 minutos

## B18

- Preflight oficial: aprobado; namespace dedicado y native_b18 con
  cart:write.
- Resultado: FAIL_QA. Ambos workers autenticaron por HTTPS, pero devolvieron
  422 VALIDATION_ERROR; no se obtuvo 201 ni 409
  MEMBERSHIP_ALREADY_IN_CART.
- zero_500=true, ledger_completed=true, cleanup_baseline_zero=true.
- Cierre: reset oficial completado; 32 accesos revocados.
- No registrar como PASS_QA hasta corregir y revalidar el payload/validación.

## Diagnóstico de 422

- El campo rechazado por la regla efectiva fue `Idempotency-Key`, con código
  `VALIDATION_ERROR`: `b18-0` y `b18-1` no alcanzan la longitud mínima de ocho
  caracteres del middleware desplegado.
- `quantity` no fue la causa observada: el `AddCartItemRequest` desplegado lo
  admite opcionalmente y el controlador interpreta `1` como valor válido.
- Corrección local preparada: `b18-worker-0` y `b18-worker-1`, manteniendo
  claves únicas por worker y las guardas existentes. Requiere revisión,
  despliegue y una nueva corrida QA antes de acreditar B18.

## Alcance excluido

B24 no fue tocado y conserva BLOCKED_RECUPERACION.
