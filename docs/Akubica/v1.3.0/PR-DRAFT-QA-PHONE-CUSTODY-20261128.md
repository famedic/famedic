# Draft PR — QA temporary phone custody for U12983

## Scope

- Base: `61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa` (`84290049`).
- Target: `users.id=12983` / `customers.id=13611` only.
- Namespace: `akubica-uat-batch2-a4-v1`.
- Temporary suffix: `2470`; original suffix is recorded and restored as `0001`.
- Authorization: Leo/QA approval supplied for this task; the exact folio must be passed as `--authorization-ref` and is required before staging use.
- No push, merge, deploy, production, payment, or SMS was performed by this local change.

## Implementation

Adds `TemporaryPhoneCustodyService` and `qa:phone-custody` with:

- fail-closed release/SHA, environment, namespace, ownership, and authorization checks;
- normalized MX uniqueness immediately before the write;
- one distributed custody lock and an atomic namespaced ledger;
- encrypted phone, country, and `phone_verified_at` snapshot;
- temporary phone always unverified;
- fingerprint guard that refuses to overwrite a later unrelated change;
- restore retry after a lost session or an interrupted `preparing` state;
- sanitized audit events and TTL-limited state.

## Tests

The focused Pest feature suite covers conflict, pending verification, exact and idempotent restore, later-change protection, expiry, prepared-ledger recovery, ownership mismatch, and authorization/SHA rejection. It uses synthetic data and no real phone or OTP.

Local Docker was used only. The first run was blocked by the project's MySQL bootstrap taking longer than the bounded runner; the implementation passed PHP syntax/autoload checks. A final bounded test result must be attached before opening a PR.

## Post-deploy revalidation

1. Confirm the deployed release/SHA and authorization covers that exact SHA.
2. Run `--preflight` with the private phone input; record only suffix and counts.
3. Run `--apply` with the approved folio and TTL.
4. The U12983 holder verifies the temporary phone through normal Famedic SMS; never use the admin verify shortcut.
5. Complete `results/step-up`, then R02b/R02c/R03b in one approved window.
6. Run `--restore`; verify suffix `0001`, exact country and verification timestamp, revoked temporary access, and baseline `0` appointments, items `7670/7671`, draft `515`.
