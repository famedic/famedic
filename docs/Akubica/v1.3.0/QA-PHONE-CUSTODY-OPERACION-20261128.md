# QA phone custody — operation and recovery

## Preflight

Use the isolated staging command only after confirming the exact release/SHA, namespace, user/customer relationship, free window, and the Leo/QA authorization folio. Provide the full temporary number only through the private terminal prompt. The command prints no full number, token, OTP, cookie, or credential.

The expected identity is operator-controlled and must be supplied by deployment configuration or a QA manifest, never inferred from the checkout HEAD:

```dotenv
AKUBICA_UAT_PHONE_CUSTODY_EXPECTED_RELEASE=84293643
AKUBICA_UAT_PHONE_CUSTODY_EXPECTED_SHA=01d6e550236235c72ad437eb1e3464522f0abc23
AKUBICA_UAT_PHONE_CUSTODY_TEMPORARY_PHONE=<QA-secret-value>
# Alternative: JSON manifest with {"release":"...","sha":"..."}
AKUBICA_UAT_PHONE_CUSTODY_RELEASE_METADATA_PATH=/srv/famedic/qa/phone-custody-release.json
```

The operator must pass the same declared pair through `--release` and `--sha`, and the stdin phone must equal the configured normalized destination. Missing destination configuration returns `TEMPORARY_PHONE_NOT_CONFIGURED`; a different number returns `TEMPORARY_PHONE_MISMATCH`, both before any ledger/database write.

## Apply

`qa:phone-custody --apply --authorization-ref=<folio> --ttl=30` reads the number from stdin, verifies normalized uniqueness, snapshots the three original values encrypted, and changes only U12983. The temporary number remains unverified. Do not run concurrently or use an admin verification endpoint.

## Interactive verification

The holder completes the normal `Mi cuenta` phone verification and enters the SMS OTP in the visible QA terminal. Then complete `results/step-up`. OTP values stay out of chat, logs, and evidence.

## Restore and recovery

`qa:phone-custody --restore --authorization-ref=<folio>` is retryable. After `lockForUpdate()`, it recomputes the temporary fingerprint from the phone and country recorded in the ledger with `phone_verified_at=null`; it never consults the current configured destination. If the locked row already matches the original snapshot, restore is idempotent. A different phone or country causes `RESTORE_CONFLICT` and is preserved. A namespaced `preparing` ledger is recoverable after process/session loss. After restore, verify the exact original country and `phone_verified_at`, the ledger/audit result, no residual temporary access, and the UAT baseline. The encrypted ISO snapshot is converted to the application timezone before persistence so the original timestamp is recovered exactly.

Restoration does not depend on the currently configured release/SHA. If a pending custody survives a release rotation, QA must use the same authorization folio with `--restore`; the encrypted ledger retains the original snapshot and the release/SHA used for apply. `--restore` remains QA-only, even when it recovers a ledger created by an earlier release.

TTL expiry does not restore automatically. QA must execute the same `--restore` command with the original authorization folio, then verify the restored suffix, country, verification timestamp, revocation, and baseline. If the current fingerprint is no longer the temporary value, stop on `RESTORE_CONFLICT` and escalate without overwriting the later change.

## Abort conditions

Stop on release/SHA mismatch, missing folio, production environment, ownership mismatch, number conflict, active custody, unexpected current fingerprint, or any request to expose the phone/OTP. Escalate the exact sanitized code and do not overwrite data.
