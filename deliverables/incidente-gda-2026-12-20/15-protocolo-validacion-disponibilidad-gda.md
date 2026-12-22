# Protocolo de validación de disponibilidad GDA

Este protocolo **no se ejecutó**. Queda sujeto a autorización posterior. No usa compras reales ni datos de pacientes reales. No crea ni modifica pacientes, médicos ni pedidos.

Objetivo: determinar si `/patient` y el resto de la API de órdenes siguen fallando, separando DNS, red, TLS, autenticación y aplicación.

Host observado en logs productivos del 20 dic: `integracionv3.gda.mx`, prefijo `infogda-fullV3`. Confirmar host y prefijo vigentes con operaciones antes de cualquier prueba.

## 0. Condiciones

- Ejecutar desde el mismo entorno de red que producción, o documentar la diferencia.
- Ventana y responsable autorizados.
- No usar tokens en tickets ni en capturas.
- No enviar payloads con datos de personas.
- Detenerse si cualquier paso mutaría datos en GDA.

## 1. Verificaciones no mutantes

### 1.1 Resolución DNS

- Resolver `A`/`AAAA` del host GDA de órdenes.
- Registrar TTL, respuestas y tiempo.
- Comparar con el host de consulta de resultados si `GDA_RESULTS_CONSULT_URL` apunta a otro nombre.
- Criterio: resolución estable, sin timeout. Un fallo aquí explicaría un connect timeout de 10 s.

### 1.2 Conectividad

- TCP 443 al host de órdenes.
- Medir tiempo de handshake TCP.
- Criterio: conexión en menos de 10 s. Si tarda ~10 s y falla, coincide con `connect_timeout` de Laravel.

### 1.3 TLS

- Certificado, cadena, SNI, caducidad, hostname.
- Comparar TLS de `/patient` y del endpoint de resultados.
- Criterio: handshake completo. Un error TLS en Laravel también puede presentarse como `ConnectionException`.

### 1.4 Autenticación no mutante

GDA autentica con `header.token` dentro del JSON de cada recurso. En el código FAMEDIC no hay un endpoint documentado de “ping autenticado” que no envíe un recurso de negocio.

Pasos permitidos solo si GDA documenta una operación de consulta o eco que no cree entidades:

- Llamar esa operación con el token de **una** marca, sin datos de paciente.
- Registrar HTTP status, `GDA_menssage.codeHttp` y duración.
- No registrar el token.

Si GDA no documenta esa operación, **no inventarla**. Dejar la autenticación como pendiente y pedir a GDA un método de healthcheck.

`get` de resultados (`consult`) es de consulta, pero usa folio de una orden existente. No usar folios de pacientes reales en esta fase de disponibilidad. Si se autoriza, usar un folio de laboratorio de prueba acordado con GDA.

### 1.5 Disponibilidad de endpoints de consulta

Orden sugerido, todos de lectura:

1. Endpoint de resultados/`consult` con identificador de prueba, timeout 60 s como `GetGDAResultsAction`.
2. Cualquier consulta de catálogo o estatus que GDA documente como no mutante.

Criterio: HTTP y cuerpo interpretables. Un `consult` exitoso **no** demuestra que `/patient` esté sano. El 20 dic los resultados siguieron llegando mientras las altas de pedido fallaban.

### 1.6 Errores recientes

En FAMEDIC, solo lectura:

- `laravel.log`: `GdaOrderDefinitiveException`, `ConnectionException`, `/patient`
- Nightwatch: mismas ventanas y clases del informe 10
- `laboratory_purchases` con `gda_status` failed/uncertain posteriores al 20 dic
- Fallos consecutivos de checkout de laboratorio

En GDA, pedir extracto de errores de `/patient`, `/practitioner` y `/service-request` desde el 20 dic 10:52.

### 1.7 Timeouts

Medir, sin POST de negocio:

- tiempo DNS
- tiempo TCP
- tiempo TLS

Comparar contra:

- Laravel default connect 10 s / response 30 s usados por `CreatePatientAction`
- 60 s de `GetGDAResultsAction` y `CreateGDAOnlyQuotationAction`

Si el connect real supera 10 s, el checkout de paciente fallará aunque GDA termine aceptando la conexión.

## 2. Limitación de `/patient`

`CreatePatientAction` siempre hace POST de alta con `status: new`. En el código no hay GET de paciente ni búsqueda previa.

**Si la única forma de verificar `/patient` es crear o modificar un paciente, esta fase no debe hacerlo.** Hay que pedir a GDA:

- un healthcheck o consulta de paciente de prueba
- o un paciente sintético de laboratorio, creado por GDA, no por FAMEDIC
- confirmación de idempotencia

No usar una compra real, un carrito real ni datos de un paciente real.

## 3. Lo que este protocolo no hace

- No POST a `/patient`, `/practitioner` ni `/service-request`
- No cobra, no reembolsa, no recupera pedidos
- No cambia timeouts en producción
- No declara el incidente cerrado si solo `consult` responde

## 4. Criterio de salida

Disponibilidad de órdenes solo puede declararse si, con autorización:

1. DNS, TCP y TLS del host de órdenes están sanos.
2. La autenticación de la marca responde en una operación no mutante documentada.
3. `/patient` se verifica sin alta real, o GDA confirma por su lado que el recurso acepta conexiones.
4. Los timeouts medidos caben en los defaults de Laravel o se decide cambiarlos con un cambio controlado posterior.
