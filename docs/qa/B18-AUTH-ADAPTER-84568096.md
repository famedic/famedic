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

## QA run on candidate 84573926

- Effective release/SHA: 84573926 /
  16fe3a72929c2d3acce89eb08a04296f0fd032ff.
- Authorization reference: QA-B2-B18-20261201-02.
- Preflight: candidate matched, official dry-run passed, and native_b18 was
  provisioned with cart:write.
- Execution: both workers authenticated through the HTTPS transport but
  returned 422 VALIDATION_ERROR. No 201, no 409, no persisted row, and zero
  500 responses.
- Closure: B18 ledger completed, cart baseline restored, custody revoked, and
  the official reset removed 32 access resources.
- Result: B18 remains pending; this run is not PASS_QA. B24 was not touched.

## QA 422 diagnosis and focused correction

The frozen `MembershipCartItemCreate` contract accepts exactly
`service_line`, `item_type`, and `membership_plan_code`; `quantity` is not a
request property. The deployed `AddCartItemRequest` still accepts an optional
`quantity`, and the controller treats `quantity=1` as the default, so
`quantity` was not the field producing the observed 422.

The first failing rule was the deployed idempotency middleware: the worker
sent `Idempotency-Key` values `b18-0` and `b18-1`, while the rule requires a
minimum length of eight characters. Sanitized result: rejected field
`Idempotency-Key`; validation code `VALIDATION_ERROR`. This occurs before the
cart controller and explains why both workers returned 422 with no persisted
row. The worker now uses `b18-worker-0` and `b18-worker-1`, preserving one
unique key per concurrent request and the existing guards.

The follow-up changes use the command's existing 16-hex-character `run_id`
and pass it to both workers. The effective keys are
`b18-{run_id}-0` and `b18-{run_id}-1`: distinct between workers and command
runs, while stable for the same worker request.

Local Docker confirmation: `b18-0` is invalid and `b18-worker-0`/
`b18-worker-1` are valid under the same `IdempotencyKey` implementation. The
isolated harness was also corrected so the Compose override no longer masks
the checkout's `vendor/autoload.php` with an empty named volume. The remaining
stall was a 15-second parent wait for `ready` while each Laravel child took
about 18 seconds to bootstrap. The isolated test wait is now bounded at 60
seconds.

Two consecutive focused runs then passed with the real middleware and
idempotency enabled: each passed 12 assertions, returned one 201 and one 409
`MEMBERSHIP_ALREADY_IN_CART`, persisted one row, returned zero 500 responses,
and restored the baseline. Each command run generates a fresh 16-hex
`run_id`, so its keys are `b18-{run_id}-0/1`; the two runs therefore used
different keys while each worker's key remained stable for its request.

The official Docker command was then executed twice with
`B18_DEBUG_TIMING=1`, without a second migration. Run 1 reached `ready` in
13.584 seconds for both workers; run 2 reached `ready` in 13.644 seconds for
both workers. Both returned `status=pass` with 201/409, one persisted row,
zero 500, `cleanup_baseline_zero=true`, and `ledger_completed=true`. The
diagnostic run identifiers were `bca786a4a528b903` and
`acc482f294080600`; no credentials or fixture values were emitted.

The command and workers now share `B18_BARRIER_TIMEOUT_SECONDS` (60 seconds
by default). The command passes that value to each worker for the `go` wait;
each process timeout is 90 seconds, leaving bounded room beyond the shared
barrier. A focused Docker test delayed worker 1 by 16 seconds after worker 0
started. It passed 13 assertions: both workers completed with 201 and 409,
one row persisted, zero 500 responses, and cleanup restored the baseline.
The two previously documented normal Docker runs remain unchanged evidence.

No credential, OTP, token, signed URL, or clinical content is included.
