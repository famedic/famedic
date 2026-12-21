# Mapeo de datos enviados a ActiveCampaign

Solo se documentan campos verificados en código. Los IDs de custom fields de laboratorio y cupones dependen de variables de entorno.

## Registro web (`newRegistration`)

`POST /contact/sync`:

- `email`
- `firstName`
- `lastName` (apellido paterno)
- `phone`
- field 18 apellido paterno
- field 19 apellido materno
- field 2 sexo
- field 3 fecha de nacimiento
- field 6 fecha de registro
- field 8 país teléfono
- field 10 entidad federativa

Después: `POST /contactLists` con `ACTIVE_CAMPAIGN_LIST_NEW_USERS` y `POST /contactTags` con tag de registro.

## Sync legacy de jobs (`syncContact`)

Los jobs de carrito abandonado y tags de laboratorio reutilizan el mismo payload de perfil: email, nombres, teléfono, sexo, fecha de nacimiento, país y entidad.

## Compras

- Laboratorio: `POST /ecomOrders` + tags + custom fields de `LaboratoryActiveCampaignPayloadBuilder` (paciente, folio, estudios, total, marca, sucursal, cita, etc.).
- Farmacia: `POST /ecomOrders` con `externalid` `PHARM-{id}` + tag 17.

## Pagos

No envía montos a ActiveCampaign. Solo agrega o quita el tag `WA-PagoRechazado`.

## Cupones / saldo / promos

Tags `FM-*` y custom fields `fm_*` (estado, montos, saldos, código promo, ids internos). Los IDs de field se leen de entorno.

## Carritos

- Legacy: sync de perfil + tag 20.
- Outbox: tag configurable, site events opcionales, campos lab opcionales.

## Site tracking

El navegador puede identificar al usuario no admin con email vía `vgo('setEmail')`. Eso no pasa por la bitácora HTTP de Laravel.

## Hallazgo de privacidad independiente

El código actual **sí envía** a ActiveCampaign datos que pueden revelar información personal o de salud:

- sexo y fecha de nacimiento en registro
- nombre de paciente de laboratorio
- nombres de estudios comprados (`estudios_comprados`)
- indicaciones de preparación
- dirección / sucursal / maps de cita

Este desarrollo **no amplía** esos envíos. La bitácora sanitiza y redacta esos valores al persistir.

## Lo que la bitácora guarda

- IDs internos
- nombres de campos enviados
- IDs de tags/listas/fields
- email y teléfono enmascarados
- payload sanitizado y truncado

## Lo que la bitácora no guarda

API keys, tokens, cookies, passwords, OTP, tarjetas, PDFs, base64, resultados clínicos, domicilios completos, nombres de estudios.
