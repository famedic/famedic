# Diagnóstico profundo del fallo GDA — 20 diciembre 2026

Fase de solo lectura. Horario de Ciudad de México. Fuentes: código FAMEDIC, respaldo local de producción (corte 20 dic 2026 23:49:17) y logs productivos en Descargas. No se consultó GDA, Nightwatch ni ningún servicio externo.

Convención: **hecho**, **hipótesis**, **pendiente de evidencia externa**.

## 1. Qué ocurrió después de “Coding construido”

En las tres compras fallidas el último log de `CreateGDAQuotationAction` es `Coding construido`. No hay dump de paciente, ni de médico, ni POST a `service-request`.

La compra 3010, última exitosa, sí dejó dump de paciente y de médico el mismo segundo del coding.

### Orden real de ejecución

`CreateGDAQuotationAction::__invoke` arma el payload dentro de un `try`. PHP evalúa los valores del arreglo en orden. Después del log `Coding construido` ocurren estas instrucciones:

1. Completar campos locales del payload (`orderdetail`, `quantityQuantity`). Riesgo de excepción: prácticamente nulo.
2. Invocar `CreatePatientAction` para `subject.reference`.
3. Solo si el paciente devolvió un identificador, invocar `CreatePractitionerAction` para `requester.reference`.
4. Cerrar el `try` de preparación.
5. Recién entonces `Http::post` a `service-request`.

Si cualquier `Throwable` ocurre en los pasos 1–3, el `catch (Throwable)` de las líneas 91–92 lanza `GdaOrderDefinitiveException` sin conservar la causa.

**Hecho:** en 3011, 3012 y 3013 el fallo ocurrió dentro de ese `try` de preparación. El POST a `service-request` no se ejecutó.

**Hecho:** no hay dump de paciente. `CreatePatientAction` registra `logger($response->json())` inmediatamente después de `Http::post`. La ausencia del dump implica que la ejecución no llegó a esa línea, o que `Http::post` no retornó.

## 2. CreatePatientAction: instrucciones que pueden fallar

Archivo: `app/Actions/Laboratories/CreatePatientAction.php`.

### Antes del envío

| Instrucción | Qué puede fallar |
|---|---|
| `GdaApiUrl::endpoint('patient')` | `GDA_URL` vacío o mal formado. Produciría URL inválida; el fallo aparecería después, en HTTP. |
| `config('services.gda.brands.{brand}.*')` | Token, marca o convenio nulos. El POST igual se intentaría. |
| `localizedDate(now())->isoFormat(...)` | Excepción de localización, normalmente inmediata. |
| `iconv(..., $contact->full_name / apellidos / name)` | Nombre nulo o encoding inválido. |
| `$contact->phone->getRawNumber()` | Teléfono nulo. |
| `$customer->user->email` | Relación `user` ausente. |
| `$contact->gender->value` | Género nulo. |
| `$contact->birth_date->isoFormat('DD-MM-YYYY')` | Fecha nula. |
| Campos de `$address` | Calle, ciudad, colonia, estado o CP nulos. |

Estas fallas de armado suelen ocurrir en milisegundos. En las tres compras el intervalo coding → inicio de reembolso fue de 10 segundos exactos. Eso hace poco probable un error local de payload, sin descartarlo al 100 % porque la excepción original se perdió.

### Envío HTTP

- Endpoint: `{GDA_URL}/{GDA_API_PATH}/patient`. En el log de 3012 la URL de pedido fue `https://integracionv3.gda.mx/infogda-fullV3/service-request`. El alta de paciente usa el mismo host y prefijo, recurso `patient`.
- Método: `POST`.
- Cliente: facade `Http` de Laravel. No hay clase HTTP propia para GDA.
- Token: va en el cuerpo, `header.token`, leído de configuración por marca. No hay `Authorization` Bearer ni obtención previa de token de sesión.
- Timeout explícito: ninguno. Laravel aplica `connect_timeout = 10` s y `timeout = 30` s (`PendingRequest` opciones por defecto).
- Reintentos: ninguno. `tries` por defecto es 1. No hay `->retry()`.
- El payload incluye datos clínicos y de contacto. `CreatePatientAction` no usa `GdaPayloadSanitizer`.

### Después de recibir respuesta

1. `logger($response->json())` — en éxitos vuelca el JSON completo, con datos personales.
2. `if ($response->failed()) throw new Exception();` — solo mira HTTP 4xx/5xx. El mensaje de la excepción queda vacío.
3. `return $response->json()['identifier'][0]['infogda_kpaciente'];` — HTTP 200 con JSON incompleto produce `ErrorException` o `TypeError`.
4. No valida `GDA_menssage.codeHttp`, ni `mensaje`, ni que `infogda_kpaciente` sea un entero positivo.

**Hecho:** un HTTP 200 de paciente sí habría dejado log, porque el `logger` ocurre antes de `failed()`. En las tres fallas no hay ese log.

## 3. Otras instrucciones con los mismos síntomas

El fallo **no puede acotarse solo a `CreatePatientAction`** con la evidencia actual, aunque es el primer candidato.

Pueden producir exactamente el mismo rastro (coding log,  sin dump de paciente, `GdaOrderDefinitiveException`):

1. Cualquier excepción al construir el payload de paciente, antes de `Http::post`.
2. `Http::post` a `/patient` que lanza `ConnectionException` (DNS, TLS, connect timeout, timeout de respuesta).
3. Fallo de `logger($response->json())` después de recibir respuesta. Menos probable.
4. En teoría, si el dump de paciente existiera y el de médico no, el fallo estaría en `CreatePractitionerAction`. En este incidente no hay dump de paciente, así que el médico probablemente no se invocó.

`CreatePractitionerAction` es simétrica: POST `{base}/practitioner`, mismo cliente, mismos timeouts por defecto, mismo `Exception()` vacío, retorno `identifier[0].infogda_cmedico`. El médico enviado es un placeholder institucional, no un médico real del pedido.

`CreateGDAQuotationAction` también puede lanzar `GdaOrderDefinitiveException` en `FulfillLaboratoryCartOrderAction` línea 122 si ya hay una transacción de base de datos abierta. Ese camino ocurre **antes** del log de coding, así que no explica estas tres fallas.

## 4. Comparación 3010 contra 3011, 3012 y 3013

| Compra | Coding | Dump paciente | Dump médico | Pedido GDA | Intervalo coding → siguiente evento relevante |
|---|---|---|---|---|---|
| 3010 | sí | sí, 0–1 s | sí | GZ0L000903 | éxito |
| 3011 | sí, 15:52:20 | no | no | no enviado | 10 s hasta inicio de reembolso 15:52:30/32 |
| 3012 | sí, 18:46:39 | no | no | no enviado | 10 s hasta reembolso 18:46:49 |
| 3013 | sí, 23:49:05 | no | no | no enviado | 10 s hasta reembolso |

**Hecho:** las tres fallas posteriores a 3010 comparten el mismo patrón temporal y la misma ausencia de dumps.

**Hecho:** a las 16:00 GDA todavía entregó resultados de la compra 3009. La plataforma de resultados no estaba caída por completo.

**Hecho:** no hubo otra compra de laboratorio confirmada después de 3010 hasta el corte del respaldo.

## 5. El intervalo de 10–12 segundos

**Hecho de código:** `CreatePatientAction` y `CreatePractitionerAction` usan `Http::post` sin timeout propio. Laravel  aplica `connect_timeout` de 10 segundos y `timeout` de 30 segundos. No hay reintentos.

**Hecho de logs:** el hueco observado es de 10 segundos, no de 12. El reembolso EfevooPay de 3011 y 3013 tarda 1–2 segundos adicionales; por eso a veces se percibe 11–12 s hasta el ERROR final.

**Hecho:** `UncertainGdaPaymentGuard` usa `GET_LOCK(..., 10)`. Ese lock se toma al inicio del cobro/fulfillment, **antes** de persistir la compra y **antes** de `Coding construido`. No explica el hueco posterior al coding.

**Hecho:** no hay en los logs productivos `cURL error`, `Connection timed out` ni `Failed to connect` en las rotaciones del 19–21 dic. Eso es coherente con el `catch (Throwable)` que descarta la causa, no con la ausencia de un timeout.

**Hipótesis principal, no demostrada:** el POST a `/patient` esperó el `connect_timeout` de 10 s y Laravel lanzó `ConnectionException`. Encaja con la duración, con la falta de dump y con tres marcas distintas (Olab, Swisslab, Jenner) fallando igual.

**Otras hipótesis abiertas:**

- Timeout de DNS del resolvedor del servidor, también cercano a 10 s.
- GDA aceptó la conexión y no respondió; en ese caso el default de Laravel sería 30 s, no 10 s. El hueco de 10 s encaja mejor con fallo de conexión que con timeout de respuesta.
- El servidor GDA cerró o rechazó la conexión de `/patient` mientras `/consult` de resultados seguía vivo.

**No se concluye timeout solo por la duración.** Falta la excepción original o un log de Guzzle/Nightwatch.

## 6. Pérdida de la excepción original

```91:93:app/Actions/Laboratories/CreateGDAQuotationAction.php
        } catch (Throwable) {
            throw new GdaOrderDefinitiveException;
        }
```

- La excepción original **se descarta**. No se pasa como `previous`.
- `GdaOrderDefinitiveException` siempre dice: `No fue posible preparar la solicitud GDA antes de enviarla.`
- Laravel sí reporta esa excepción genérica en `laravel.log` como `production.ERROR`. Las tres trazas apuntan a `CreateGDAQuotationAction.php` línea 92 y `FulfillLaboratoryCartOrderAction.php` línea 178.
- `bootstrap/app.php` no silencia esta excepción.
- No hay canal HTTP especializado para GDA.
- `laboratory_gda_failure_logs` solo se escribe para `GdaOrderResultUncertainException`. Las compras 3011–3013 no tienen filas ahí.
- `CreatePatientAction` lanza `Exception()` sin mensaje cuando HTTP falla, lo que ya empobrece el diagnóstico incluso si se conservara `previous`.
- El paquete `laravel/nightwatch` está en `composer.json`. No hay `config/nightwatch.php` publicado. Esta fase no consultó Nightwatch.

### Qué buscar en Nightwatch, sin haberlo consultado

Ventanas (CDMX):

- 2026-12-20 15:52:15–15:52:40, compra 3011, usuario interno de la sesión de checkout.
- 2026-12-20 18:46:35–18:46:55, compra 3012.
- 2026-12-20 23:49:00–23:49:25, compra 3013.
- Control: 2026-12-20 10:52:40–10:52:50, compra 3010.

Filtros:

- Excepción `Illuminate\Http\Client\ConnectionException`
- `GuzzleHttp\Exception\ConnectException`
- `App\Exceptions\GdaOrderDefinitiveException`
- Mensaje `No fue posible preparar la solicitud GDA antes de enviarla.`
- URL que contenga `/infogda-fullV3/patient`
- HTTP client spans con duración ~10000 ms
- Request id / userId de esas sesiones

También revisar si Nightwatch capturó el `previous` aunque Laravel logueara solo la excepción genérica. Si Nightwatch instrumenta el cliente HTTP, el span de `/patient` debería existir aunque el log de aplicación no lo tenga.

Sentry no aparece en `composer.json`.

## 7. Clasificación definitivo vs incierto

El comentario de `GdaOrderDefinitiveException` afirma: “The order request was never submitted”. Eso es cierto para `service-request`. No es cierto para `/patient` ni `/practitioner`, que sí pueden haberse enviado.

| Caso | Qué garantiza el código hoy | Clasificación actual | Clasificación correcta |
|---|---|---|---|
| Error local antes de cualquier HTTP | No hay evidencia de envío | definitive + refund | definitive aceptable |
| Alta de paciente rechazada con HTTP 4xx/5xx | Hubo respuesta; `Exception()` vacío | definitive + refund | definitive de pedido; el paciente no debió crearse si GDA rechazó |
| Alta de paciente con timeout | El POST pudo llegar a GDA | definitive + refund | **incierto de paciente**; el pedido no se envió |
| Alta de médico con respuesta ambigua | Paciente ya creado; médico pudo crearse | definitive + refund | **incierto de preparación**; pedido no enviado |
| Pedido no enviado | Cierto si el fallo fue en el `try` de preparación | definitive | definitive de pedido, no de paciente |
| Pedido rechazado con HTTP no exitoso | POST a `service-request` ocurrió | uncertain, sin refund automático | uncertain correcto |
| Pedido enviado sin confirmación | POST ocurrió, JSON inválido o sin folio | uncertain | uncertain correcto |
| Pedido posiblemente creado | Timeout o 200 sin identificadores en `service-request` | uncertain | uncertain correcto |

**Hecho:** tratar todos los errores de preparación como definitivos es incorrecto cuando el HTTP de paciente o médico pudo haber salido.

**Hecho:** un alta de paciente incierta no implica orden de laboratorio. En este incidente `service-request` no se llamó.

### Riesgo de duplicados

- Paciente: `CreatePatientAction` siempre envía `status: new` e `infogda_kpaciente` vacío. No consulta si el paciente ya existe. Un reintento tras timeout puede crear un segundo paciente.
- Médico: el payload es fijo (`FAMEDIC` / `0001`). Un reintento puede repetir el alta.
- Pedido: `requisition.value` es el id de compra FAMEDIC. Un reintento de `service-request` podría duplicar folio si GDA no es idempotente. En 3011–3013 el pedido no se envió, así que el riesgo de folio duplicado es bajo **salvo** que GDA hubiera recibido un POST que FAMEDIC no registró. Los logs no muestran ese POST.

## 8. Qué pedir a GDA

Por cada intento 3011, 3012 y 3013, sin reenviar pedidos:

1. Si recibieron POST `/infogda-fullV3/patient` el 20 dic a las 15:52, 18:46 y 23:49.
2. Si crearon paciente y qué `infogda_kpaciente` devolvieron.
3. Si recibieron POST `/practitioner` en esas ventanas.
4. Confirmación de que **no** existe `service-request` con `requisition.value` 3011, 3012 o 3013.
5. Errores de aplicación, WAF, TLS o saturación de `/patient` entre 10:52 y 23:49 del 20 dic.
6. Si `/patient` y `/consult` dependen de hosts, pools o certificados distintos.
7. Timeouts recomendados y si un POST de paciente es idempotente por `identifier.value` = customer id.

## 9. Mejora de registro, sin datos sensibles

Registrar, por etapa `patient` / `practitioner` / `service-request`:

- `laboratory_purchase_id`, marca, etapa, duración ms, HTTP status, clase de excepción, código cURL, si hubo timeout de conexión o de respuesta.
- Conservar `previous` al relanzar.
- No registrar token, nombre, teléfono, correo, domicilio, payload ni JSON clínico.
- Reutilizar `GdaPayloadSanitizer` y `GdaPaymentDiagnostics`.
- Dejar de usar `logger($response->json())` en claro.

## 10. Conclusión de esta sección

**Hechos:** el pedido GDA no se envió; el último paso local exitoso fue armar coding; la excepción original se perdió; el cliente HTTP de paciente no define timeout ni reintentos; Laravel trae connect timeout de 10 s; las tres fallas duraron 10 s.

**Hipótesis:** el POST a `/patient` no completó la conexión en 10 s.

**Pendiente:** Nightwatch, logs del servidor, y confirmación de GDA sobre si `/patient` recibió esas tres solicitudes.
