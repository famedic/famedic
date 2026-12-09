# A4 aislado — prefijo de cupones

## Cambio

El materializador conserva los prefijos existentes y asigna `AKUATB2A4I` exclusivamente a `akubica-uat-batch2-a4-isolated-v1`:

- A4 original: `AKUATB2A4`
- `INDEPENDENT`: `AKUATB2I`
- A4 aislado: `AKUATB2A4I`

La colisión se evalúa con los códigos derivados del namespace; la limpieza utiliza los mismos códigos registrados en el manifiesto.

## Regresión

Se añadió una prueba que aprovisiona A4 original e `INDEPENDENT`, aprovisiona el aislado, verifica que sus hashes de cupones no intersecten y limpia primero el aislado. Después verifica que los manifiestos original e `INDEPENDENT` permanezcan activos y los retira por su procedimiento.

## Corrida funcional local

La regresión se ejecutó en la base desechable
`famedic_rc2_a4_validation_20261124_testing`, sobre MySQL 8.0.46, dentro del
harness Docker. Los tres namespaces coexistieron en la misma base:

```json
{"status":"ok","action":"apply","namespace":"akubica-uat-batch2-a4-v1","counts":{"created":53,"updated":0,"deleted":0}}
{"status":"ok","action":"apply","namespace":"akubica-uat-batch2-independent-v1","counts":{"created":53,"updated":0,"deleted":0}}
{"status":"ok","action":"apply","namespace":"akubica-uat-batch2-a4-isolated-v1","counts":{"created":53,"updated":0,"deleted":0}}
```

El reset del aislado devolvió:

```json
{"status":"ok","action":"reset","namespace":"akubica-uat-batch2-a4-isolated-v1","counts":{"created":0,"updated":0,"deleted":0}}
```

El contador `deleted=0` no se interpreta por sí solo como prueba del retiro.
El readback posterior confirmó el estado final:

```json
{"db":"famedic_rc2_a4_validation_20261124_testing","manifests":[{"namespace":"akubica-uat-batch2-a4-v1","status":"active"},{"namespace":"akubica-uat-batch2-independent-v1","status":"active"}],"coupon_counts":{"original":3,"independent":3,"isolated":0}}
```

Por tanto, A4 original e `INDEPENDENT` conservaron sus manifiestos y sus tres
cupones, mientras que el aislado quedó retirado sin cupones remanentes.

## Validación local

- PHP lint del materializador: PASS.
- PHP lint de la regresión: PASS.
- `git diff --check`: PASS.
- Corrida funcional del harness contra MySQL 8.0.46: PASS; los tres namespaces
  se aprovisionaron y la limpieza del aislado conservó los otros dos.
- La prueba PHPUnit focalizada se intentó contra el mismo contenedor, pero quedó
  inconclusa por timeout y se detuvo sin resultado PASS/FAIL.

Estado: `PASS_LOCAL_A4_COEXISTENCE_HARNESS`; la prueba PHPUnit focalizada queda
pendiente de una corrida que finalice dentro del tiempo esperado.
