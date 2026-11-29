# Draft PR — QA temporary phone custody for U12983

## Scope

- Base: `61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa` (`84290049`).
- Target: `users.id=12983` / `customers.id=13611` only.
- Namespace: `akubica-uat-batch2-a4-v1`.
- Temporary destination: configured as a QA secret; only its sanitized suffix is recorded. Original suffix is restored as `0001`.
- Authorization: Leo/QA approval supplied for this task; the exact folio must be passed as `--authorization-ref` and is required before staging use.
- No push, merge, deploy, production, payment, or SMS was performed by this local change.

## Implementation

Adds `TemporaryPhoneCustodyService` and `qa:phone-custody` with operator-controlled release/SHA and temporary-destination configuration (never checkout HEAD) and:

- fail-closed release/SHA, environment, namespace, ownership, and authorization checks;
- normalized MX uniqueness immediately before the write;
- one distributed custody lock and an atomic namespaced ledger;
- encrypted phone, country, and `phone_verified_at` snapshot;
- temporary phone always unverified;
- fingerprint guard that refuses to overwrite a later unrelated change;
- restore retry after a lost session or an interrupted `preparing` state;
- sanitized audit events and TTL-limited state.

## Tests

The focused Pest suite covers conflict, pending verification, exact and idempotent restore, later-change protection, expiry, prepared-ledger recovery, ownership mismatch, authorization/SHA rejection, explicit rejection outside staging/testing, a new configured release/SHA, missing/mismatched expected identity before writes, and restore after release rotation. It uses synthetic data and no real phone or OTP.

Local Docker was used only: **14 tests, 45 assertions, PASS**. The suite covers the configured destination, rejection of another number, missing destination configuration, exact restoration, and the existing release/SHA/ownership guards. The runner emitted legacy bootstrap warnings because the container has no `.env`; no secret or real phone was read.

## Post-deploy revalidation

1. Confirm the deployed release/SHA and authorization covers that exact SHA.
2. Run `--preflight` with the private phone input; record only suffix and counts.
3. Run `--apply` with the approved folio and TTL.
4. The U12983 holder verifies the temporary phone through normal Famedic SMS; never use the admin verify shortcut.
5. Complete `results/step-up`, then R02b/R02c/R03b in one approved window.
6. Run `--restore`; verify suffix `0001`, exact country and verification timestamp, revoked temporary access, and baseline `0` appointments, items `7670/7671`, draft `515`.
