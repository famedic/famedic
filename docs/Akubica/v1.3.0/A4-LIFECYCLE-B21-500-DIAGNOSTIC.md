# A4 lifecycle and B21 laboratory-sync diagnosis

## Staging finding

On release `84805018` / SHA `da6fddd5d363eaf2dd83f0cc0378fd3374935151`, the
sanitized B21 laboratory add returned HTTP 500 with `INTERNAL_ERROR`. The
authorized correlation reference was `7442c263-b49a-4ac4-8582-150145abebb1`
at `2026-12-03 23:08:44 -06:00`. The exception was
`A4_SYNTHETIC_SYNC_UNACCREDITED_CONTENT`, first observed at
`app/Services/Api/V1/Uat/A4SyntheticMonitoringWindow.php:154`, through
`SyncMonitoringCartService.php:58`, `AddItemToCartAction.php:20`, and
`CartController.php:154`.

The A4 manifest for `akubica-uat-batch2-a4-v1` had a completed ledger and no
owned resources. The completed ledger was still selected by the laboratory
observer, so a normal `membership_none` laboratory write was treated as an
A4 synthetic synchronization and rejected. Readback after cleanup showed no
laboratory line for the attempted fixture, revoked custody, and no remaining
fixture resources.

## Correction

- A completed authoritative A4 ledger no longer intercepts normal laboratory
  synchronization.
- The official A4 `--apply` reopens a completed ledger inside its existing
  transaction, before the observer-triggering laboratory operation.
- The prior completed cycle is retained as `previous_completed_ledger`; the
  new cycle receives a fresh active ledger and fresh resource IDs.
- If reopening or materialization fails, the transaction rolls the marker
  back, preserving the completed ledger and its historical IDs.
- The active-window guard for unaccredited content remains unchanged.

## Docker validation

The focused Docker regression covers:

1. completed A4 + normal laboratory add: HTTP 201 and historical ledger
   unchanged;
2. active A4 + unaccredited content: rejection remains enforced;
3. apply after cleanup: completed A4 is reopened with a new complete ledger;
4. failed reopen: the completed ledger remains unchanged and a later retry
   can reopen it.

Final disposable-MySQL run (Docker network `a4testnet`, database
`famedic_rc2_a4_validation_20261124_testing`) passed 4 tests and 25
assertions with exit code 0:

- completed A4 + normal laboratory add: HTTP 201; the completed ledger was
  unchanged;
- active A4 + unaccredited content: rejected before modification;
- apply after cleanup: reopened A4 and produced a new active ledger while
  retaining the prior completed cycle;
- failed reopen: transaction rollback preserved the completed ledger, and a
  subsequent apply reopened it successfully.

The active-content guard test and the lifecycle tests emitted only the
existing PHPUnit warnings; no credentials or production requests were used.

Related diagnostic and follow-up: PR #117.
