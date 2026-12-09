# A4 aislado — prefijo de cupones

## Cambio

El materializador conserva los prefijos existentes y asigna `AKUATB2A4I` exclusivamente a `akubica-uat-batch2-a4-isolated-v1`:

- A4 original: `AKUATB2A4`
- `INDEPENDENT`: `AKUATB2I`
- A4 aislado: `AKUATB2A4I`

La colisión se evalúa con los códigos derivados del namespace; la limpieza utiliza los mismos códigos registrados en el manifiesto.

## Regresión

Se añadió una prueba que aprovisiona A4 original e `INDEPENDENT`, aprovisiona el aislado, verifica que sus hashes de cupones no intersecten y limpia primero el aislado. Después verifica que los manifiestos original e `INDEPENDENT` permanezcan activos y los retira por su procedimiento.

## Validación local

- PHP lint del materializador: PASS.
- PHP lint de la regresión: PASS.
- `git diff --check`: PASS.
- Ejecución de la regresión contra MySQL: pendiente; el servicio local no acepta la conexión configurada (`127.0.0.1:13307`) y el puerto alterno disponible no acepta las credenciales del harness.

Estado: `READY_FOR_LOCAL_MYSQL_RUN`; no se certifica `PASS_LOCAL` hasta ejecutar la prueba sobre la misma base desechable con A4 original e `INDEPENDENT` presentes.
