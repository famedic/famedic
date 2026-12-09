# IT-0061 — preparación native `never-set` para B18

El materializador existente ya crea `membership_none` con suscripción
ausente. B18 requiere un actor native dedicado porque su primera alta médica
necesita `cart:write`; ese permiso no debe ampliarse a los consumidores que
usan el alias histórico `native_membership_none`.

## Corrección local

- Se conserva el binding `native_membership_none` para los consumidores
  existentes de `functional-window-2`.
- Se añade un binding/token separado `native_b18`, también ligado al rol
  `membership_none`, con `cart:write` exclusivamente para B18.
- Ambos bindings apuntan al mismo titular de fixture, pero tienen delegación,
  token y binding distintos; no hay colisión de ownership ni de IDs.
- La custodia acepta ambos aliases por el canal privado y nunca imprime el
  bearer.
- El estado, las delegaciones, bindings, tokens y cleanup siguen siendo parte
  del mismo namespace y reset idempotente.

## Precondiciones de retest QA

1. Dry-run debe mostrar `native_membership_none` sin `cart:write` y
   `native_b18` con `cart:write`, ambos para `membership_none`.
2. Apply debe crear tokens separados para ambos aliases; la BD debe demostrar
   que el customer no tiene suscripción activa y que el carrito médico está
   vacío antes de emitirlos.
3. Dos POST HTTP independientes a `/api/v1/cart/items`, con claves de
   idempotencia distintas por solicitud, deben producir `201 + 409`, una sola
   fila y ningún 500.
4. El cleanup elimina únicamente la fila devuelta por el 201, y el reset
   revoca todos los recursos registrados. Deben quedar cero PAT del namespace
   y ningún `access-state.json`.

## Validación local

PHP lint y `git diff --check` pasan. La validación Docker aislada con la
aplicación Laravel real cubre `apply`, custodia, B18 normal, fallo simulado,
revocación y `reset`, sin publicar puertos.

No se hizo QA, no se emitieron credenciales remotas, no se hizo merge ni
deploy.
