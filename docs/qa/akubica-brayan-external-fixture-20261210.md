# Fixture QA externo de aKúbica — Brayan

## Alcance

El flujo crea y retira un único usuario, cuenta, cliente y pedido sintéticos
en `akubica-qa-brayan-external-v1`. Requiere `APP_ENV=testing` o `staging` y
la referencia de aprobación `QA-AKUBICA-BRAYAN-EXTERNAL-20261210`. El ledger
local registra únicamente los IDs creados para que el retiro sea acotado.

No reutiliza identidades, cupones ni recursos de A4 o `INDEPENDENT`.

## Variables de Forge

Configurar solo una identidad dedicada:

- `AKUBICA_UAT_BRAYAN_EXTERNAL_EMAIL`
- `AKUBICA_UAT_BRAYAN_EXTERNAL_PHONE`
- `AKUBICA_UAT_BRAYAN_EXTERNAL_PHONE_COUNTRY` (valor esperado: `MX`)

No se configura un secreto OTP en Forge. El canal OTP debe ser el canal QA
autorizado para esa identidad y permanecer bajo control de QA. El código se
solicita y verifica por el flujo normal de login; el Bearer/PAT se conserva
solo en custodia autorizada y nunca se imprime ni se guarda en el repositorio.

## Procedimiento

Validar sin escrituras:

```sh
php artisan akubica:qa-brayan-external-fixture \
  --namespace=akubica-qa-brayan-external-v1 \
  --dry-run
```

Crear dentro de una ventana QA vigente:

```sh
php artisan akubica:qa-brayan-external-fixture \
  --namespace=akubica-qa-brayan-external-v1 \
  --apply \
  --confirm=akubica-qa-brayan-external-v1 \
  --approval-ref=QA-AKUBICA-BRAYAN-EXTERNAL-20261210
```

Retirar al terminar la prueba, usando la misma referencia:

```sh
php artisan akubica:qa-brayan-external-fixture \
  --namespace=akubica-qa-brayan-external-v1 \
  --reset \
  --confirm=akubica-qa-brayan-external-v1 \
  --approval-ref=QA-AKUBICA-BRAYAN-EXTERNAL-20261210
```

La referencia de aprobación es el vínculo de autorización del ledger del
fixture; si el entorno exige además un folio QA registrado, debe registrarse
por el procedimiento habitual de ventanas QA antes de `--apply` y anotarse en
la evidencia. Este comando no crea ni activa folios.

## Acceso externo

Después del alta y de obtener el PAT por el canal OTP autorizado, Eulalio
ejecuta únicamente el `--dry-run` de `akubica:external-consumer` con el
`OPERATOR_ID`, `QA_USER_ID`, `QA_PAT_ID`, la referencia de aprobación y el
vencimiento de la ventana. La emisión real se hace desde el panel y la
credencial de máquina se entrega por el canal de custodia aprobado.
