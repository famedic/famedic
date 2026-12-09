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

## Emisión manual de contingencia (QA)

La ruta administrativa `admin/akubica/external-consumer` está limitada por la
sesión web autenticada y `api-consumers.manage`. Reutiliza las mismas
validaciones de entorno QA, operador, usuario QA, PAT, capacidades rev7,
referencia de aprobación, vencimiento y duplicado activo del comando.

La respuesta de emisión usa `Cache-Control: no-store`, no tiene endpoint de
lectura posterior y contiene el valor únicamente en la respuesta POST. El
valor no se escribe en logs, archivos ni terminal. El operador debe copiarlo
directamente a Bitwarden Send y cerrar la pestaña. Si no puede confirmar la
entrega, debe usar la acción de revocación de esa misma respuesta; después se
puede emitir una nueva credencial.

Pasos post-deploy:

1. Abrir `/admin/akubica/external-consumer` como operador con
   `api-consumers.manage`.
2. Ejecutar el dry-run del comando con los IDs del operador, usuario QA y PAT,
   la aprobación y el vencimiento aprobados.
3. En el panel introducir esos mismos datos y seleccionar **Emitir y mostrar
   una sola vez**.
4. Copiar el valor directamente al Send privado de Bitwarden dirigido a
   Brayan. No usar portapapeles compartido, terminal, archivo, ticket ni
   Postman.
5. Si la copia se perdió o no se entregó, pulsar **Revocar: no pude
   entregarla** y verificar el estado revocado antes de reintentar.
6. Verificar solo metadatos: consumer/canal, binding, vencimiento, aprobación
   y estado de revocación. Nunca solicitar ni registrar el valor otra vez.

El comando `--apply` conserva su bloqueo cuando no existe un
`ConsumerCredentialCustodian`; la ruta manual es una contingencia explícita y
no habilita el flujo CLI sin custodio.

La credencial conserva además la referencia interna al PAT QA asociado a la
emisión. La revocación usa esa referencia junto con consumer y canal, por lo
que no confunde el PAT de usuario con el PAT de máquina. Al recargar el panel
se muestra únicamente el registro activo y la acción de revocar; el secreto no
se recupera ni se vuelve a mostrar.

## Revalidación local del PR #128

Se integró la rama `prep/akubica-technical-integration-rc11` y se resolvió la
colisión del fixture de bases de prueba conservando ambos nombres. La prueba
focalizada se ejecutó contra MySQL 8.0 desechable y las migraciones completaron,
pero PHPUnit cargó el `APP_BASE_PATH` del worktree principal por el vendor
compartido y no registró las rutas nuevas; terminó con `RouteNotFoundException`
antes de ejecutar el flujo. No se clasifica como PASS. PHP lint, rutas desde
el worktree del PR y `git diff --check` sí pasan.
