# Archivos modificados

No hubo commit, push ni despliegue. La migración no se ejecutó sobre el respaldo restaurado `famedic`.

## Nuevos

- `app/Actions/Laboratories/ApplyOriginalPaymentCorrectionAction.php`
- `app/Actions/Laboratories/RecordOriginalPaymentReconciliationAction.php`
- `app/Actions/Laboratories/RecoverLaboratoryPurchaseWithOriginalPaymentAction.php`
- `app/Enums/OriginalPaymentFinancialStatus.php`
- `app/Enums/OriginalPaymentRecoveryStatus.php`
- `app/Http/Requests/Admin/LaboratoryPurchases/ApplyOriginalPaymentCorrectionRequest.php`
- `app/Http/Requests/Admin/LaboratoryPurchases/RecordOriginalPaymentReconciliationRequest.php`
- `app/Http/Requests/Admin/LaboratoryPurchases/RecoverOriginalPaymentGdaLaboratoryPurchaseRequest.php`
- `app/Models/LaboratoryOriginalPaymentReconciliation.php`
- `app/Models/LaboratoryOriginalPaymentRecovery.php`
- `app/Services/Laboratory/OriginalPaymentRecoveryEligibility.php`
- `database/migrations/2026_12_21_100000_create_original_payment_recovery_tables.php`
- `resources/js/Components/Admin/RecoverOriginalPaymentGdaModal.jsx`
- `tests/Feature/Laboratory/RecoverOriginalPaymentGdaLaboratoryPurchaseTest.php`

## Modificados

- `app/Enums/LaboratoryGdaFailureOperation.php` — operación `admin_recover_original_payment`
- `app/Http/Controllers/Admin/LaboratoryPurchaseController.php` — preview, historial y tres endpoints
- `app/Policies/LaboratoryPurchasePolicy.php` — `recoverGdaWithOriginalPayment`
- `config/famedic.php` — permiso en el catálogo de laboratorio
- `resources/js/Pages/Admin/LaboratoryPurchase.jsx` — menú, modal e historial
- `routes/admin.php` — conciliación, corrección y recuperación

## Entregables

- `deliverables/incidente-gda-2026-12-20/recuperacion-pago-original/01-analisis-recuperacion-existente.md`
- `deliverables/incidente-gda-2026-12-20/recuperacion-pago-original/02-diseno-recuperacion-pago-original.md`
- `deliverables/incidente-gda-2026-12-20/recuperacion-pago-original/03-archivos-modificados.md`
- `deliverables/incidente-gda-2026-12-20/recuperacion-pago-original/04-resultados-pruebas.md`
- `deliverables/incidente-gda-2026-12-20/recuperacion-pago-original/05-guia-operativa-administrador.md`
- `deliverables/incidente-gda-2026-12-20/recuperacion-pago-original/06-plan-recuperacion-compras-3011-3012-3013.md`
- `deliverables/incidente-gda-2026-12-20/recuperacion-pago-original/07-riesgos-y-limitaciones.md`

## Intactos a propósito

- `RecoverUncertainGdaLaboratoryPurchaseAction`
- `RecoverGdaModal.jsx`
- `FulfillLaboratoryCartOrderAction`
- `RefundTransactionAction`
- `OrderAction` de laboratorio
