# B18 authentication adapter — sanitized review evidence

## Scope

This change is limited to the B18 QA worker transport. It preserves the
native_b18 alias, its existing capabilities, the candidate guard, the
dedicated namespace, private custody, the ledger, and cleanup/revocation.

## Diagnosis

The deployed QA path binds BackendCredentialSource to
TlsMachinePatCredentialSource. That source accepts the authenticated machine
credential from X-Consumer-Credential on a secure request. The B18 worker
sent only the testing-only X-Synthetic-Machine-Credential header, which is
ignored by the deployed source and resulted in 403 CONSUMER_NOT_AUTHORIZED.

The worker now sends X-Consumer-Credential, matching the operational
integration/Newman path. The synthetic header remains only as isolated
testing compatibility; it is not used by the staging transport.

## Docker evidence

Environment: Docker Compose, Laravel application, MySQL service on the
Compose network (mysql:3306), migrations completed successfully.

- Operational transport tests: 2 passed, 14 assertions. These cover the
  secure X-Consumer-Credential path, rejection when transport is not
  certified or the request is cleartext, duplicate/invalid identity headers,
  and revocation.
- B18 normal run: status=pass; one 201, one 409
  MEMBERSHIP_ALREADY_IN_CART, one persisted row, zero 500,
  cleanup_baseline_zero=true, ledger_completed=true.
- B18 simulated worker failure: status=pass; one 201, one simulated worker
  failure (599), one persisted row, zero 500, failure_path_observed=true,
  cleanup_baseline_zero=true, ledger_completed=true.
- Missing machine credential: 403 CONSUMER_NOT_AUTHORIZED.
- Full worker with TlsMachinePatCredentialSource and the real middleware:
  one focused test passed with 12 assertions. Two concurrent HTTPS requests
  produced one 201 and one 409, one persisted row, zero 500, and the
  baseline was restored; the test ran without the synthetic adapter or
  header.
- The transport guard test also passed: cleartext requests, missing
  certification, duplicate/invalid credentials, and missing credentials are
  rejected.

No credential, OTP, token value, signed URL, or clinical content is included
in this evidence.

## QA follow-up

After merge and deployment, verify the effective Forge release/SHA and the
authorized candidate file before running B18. Re-run the official dry-run,
then execute only within the registered window. B24 remains outside scope.
