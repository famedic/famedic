# Evidencia MySQL — fixture externo Brayan

Evidencia local y sanitizada para el cambio `a0926516`. No contiene correos,
teléfonos, tokens, PATs, SQL ni bindings.

## Entorno

- Base: MySQL desechable del harness local.
- Namespace: `akubica-qa-brayan-external-v1`.
- Referencia: `QA-AKUBICA-BRAYAN-EXTERNAL-20261210`.
- A4 e `INDEPENDENT`: no modificados.

## Secuencia

1. `--dry-run`: `PASS`; `safe_to_apply=true`; colisiones de identidad,
   pedido y ledger: `false`.
2. `--apply`: `PASS`; se creó un solo conjunto de recursos. IDs locales:
   usuario `3`, cliente `3`, pedido `3`.
3. Atribución: el pedido `3` apuntó al cliente `3` y el cliente `3` al
   usuario `3`.
4. `--reset`: `PASS`; retiró exactamente los IDs del ledger y dejó el
   namespace sin fixture.

La corrida funcional se ejecutó con el comando dedicado y el código sin
dependencia de Faker. La prueba PHPUnit focalizada conserva una limitación
del filesystem del harness al comprobar el ledger entre invocaciones Artisan;
los escenarios de aprobación omitida, fallo de ledger con rollback y bloqueo
del namespace genérico pasan por separado.
