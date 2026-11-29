# QA phone custody — operation and recovery

## Preflight

Use the isolated staging command only after confirming the exact release/SHA, namespace, user/customer relationship, free window, and the Leo/QA authorization folio. Provide the full temporary number only through the private terminal prompt. The command prints no full number, token, OTP, cookie, or credential.

## Apply

`qa:phone-custody --apply --authorization-ref=<folio> --ttl=30` reads the number from stdin, verifies normalized uniqueness, snapshots the three original values encrypted, and changes only U12983. The temporary number remains unverified. Do not run concurrently or use an admin verification endpoint.

## Interactive verification

The holder completes the normal `Mi cuenta` phone verification and enters the SMS OTP in the visible QA terminal. Then complete `results/step-up`. OTP values stay out of chat, logs, and evidence.

## Restore and recovery

`qa:phone-custody --restore --authorization-ref=<folio>` is retryable. It restores only when the current fingerprint is the temporary value or the original value; a later unrelated phone change causes `RESTORE_CONFLICT` and is preserved. A namespaced `preparing` ledger is recoverable after process/session loss. After restore, verify the exact original country and `phone_verified_at`, the ledger/audit result, no residual temporary access, and the UAT baseline.

TTL expiry does not restore automatically. QA must execute the same `--restore` command with the original authorization folio, then verify the restored suffix, country, verification timestamp, revocation, and baseline. If the current fingerprint is no longer the temporary value, stop on `RESTORE_CONFLICT` and escalate without overwriting the later change.

## Abort conditions

Stop on release/SHA mismatch, missing folio, production environment, ownership mismatch, number conflict, active custody, unexpected current fingerprint, or any request to expose the phone/OTP. Escalate the exact sanitized code and do not overwrite data.
