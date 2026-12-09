# Consumidor externo aKúbica en QA

## Alcance

El flujo registra el tipo explícito `akubica`, limitado a QA y protegido por
`api-consumers.manage`. La capacidad inicial es únicamente:

`api:operation:api:v1:orders:products`

Las demás operaciones rev7 permanecen denegadas por defecto hasta aprobación
explícita.

## Procedimiento post-deploy

1. Confirmar `APP_ENV` de QA, release/SHA, folio vigente y aprobación externa.
2. Obtener el PAT del usuario QA por el flujo autorizado de usuario; no crear
   ni copiar su valor en el comando.
3. Ejecutar el dry-run sin pasar ningún secreto:

   `php artisan akubica:external-consumer --dry-run --operator-id=<OPERATOR_ID> --qa-user-id=<QA_USER_ID> --qa-pat-id=<QA_PAT_ID> --approval-ref=<APPROVAL_REF> --expires-at=<ISO8601_EXPIRY>`

4. Con el resultado aprobado, ejecutar el mismo comando con `--apply`. El
   comando registra consumidor/canal, los habilita, crea la delegación y el
   binding, emite la credencial de máquina y la entrega únicamente al
   `ConsumerCredentialCustodian`.
5. El custodio de producción debe escribir directamente en el gestor de
   secretos aprobado, con referencia restringida a la cuenta autorizada de
   Brayan. No debe devolver el secreto ni escribirlo en stdout, logs, archivos
   temporales o Postman.
6. Verificar metadatos de consumidor, canal, binding, vencimiento y aprobación;
   nunca recuperar el valor durante esta verificación.

El release incluye un custodio por defecto que responde
`EXTERNAL_CONSUMER_CUSTODY_UNAVAILABLE`. La integración real con el gestor de
secretos debe implementarse y revisarse antes de activar `--apply` en QA.
El único mecanismo localizado en el release es
`functional-window2:custody --private`, limitado a aliases y estado del
namespace interno de functional-window-2; no es un gestor externo ni debe
reutilizarse para aKúbica.

## Prueba de lectura

Con un pedido propio de QA y el PAT obtenido por el flujo autorizado:

```bash
curl --fail-with-body --silent --show-error \
  -H 'Authorization: Bearer <PAT_DEL_USUARIO_QA>' \
  -H 'X-Consumer-Credential: <VALOR_DESDE_GESTOR>' \
  'https://staging.famedic.com.mx/api/v1/orders/<ORDER_ID>/products'
```

Esperado: HTTP 200 para el pedido propio. Un pedido ajeno, PAT sin binding,
credencial vencida o credencial revocada debe rechazarse; no se ejecutan
compras ni pagos.

## Resultado local

- Lint PHP: correcto en los archivos modificados.
- La regresión focalizada pasó en MySQL 8.0.46: `OK (4 tests, 21 assertions)`.
- Resultado: HTTP 200 para pedido propio; pedido ajeno rechazado como
  `ORDER_NOT_FOUND`; binding faltante y credencial expirada rechazados; `leo` y
  `native` conservaron HTTP 200.
- El custodio fallido produjo rollback completo: cero consumidores externos
  activos y cero credenciales activas. Un reintento después de una activación
  exitosa devolvió `EXTERNAL_CONSUMER_ALREADY_ACTIVE` sin duplicar la
  credencial.
- La base usada fue `famedic_external_consumer_testing` sobre el contenedor
  MySQL 8.0.46 del harness. Es desechable y no corresponde a QA/staging.
- No se desplegó QA ni se emitió ninguna credencial.
