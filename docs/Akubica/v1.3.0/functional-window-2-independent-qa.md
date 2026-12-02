# Functional Window 2 — independent Batch 2 flow

This flow is restricted to the QA namespace
`akubica-uat-batch2-independent-v1`. It is deliberately separate from the
legacy namespace and its active manifest (`id=2`). It is intended only for
B04, B05 and B21r.

## Preconditions

1. Verify the candidate with `functional-window2:inventory` using the official
   `{"action":"identity"}` request. Do not run `apply` if release, SHA or
   `REVISION` differ.
2. Run the fixture dry-run and confirm that the independent namespace has no
   active manifest. The legacy manifest must remain active and is read-only
   evidence for this flow.
3. Use `functional-window-2-independent` for fixture access. The only native
   profile required by this flow is `native_membership_regular`; the machine
   credential is `machine_native`. No membership-none, sponsored, Leo or B24
   records are in scope.

## Execution order

Run the official commands with the namespace and confirmation value supplied
explicitly. Capture their sanitized JSON output before continuing:

```text
php artisan akubica:uat-fixtures --dry-run --namespace=akubica-uat-batch2-independent-v1 --confirm=akubica-uat-batch2-independent-v1
php artisan akubica:uat-fixtures --apply --namespace=akubica-uat-batch2-independent-v1 --confirm=akubica-uat-batch2-independent-v1
php artisan akubica:uat-access --dry-run --namespace=akubica-uat-batch2-independent-v1 --scenario=functional-window-2-independent --confirm=akubica-uat-batch2-independent-v1
php artisan akubica:uat-access --apply --namespace=akubica-uat-batch2-independent-v1 --scenario=functional-window-2-independent --confirm=akubica-uat-batch2-independent-v1
php artisan functional-window2:custody --private --no-ansi
```

Run `akubica:uat-access --apply` only after its dry-run has been captured and
before reading credentials through custody. The apply and every other write
in this flow require QA authorization tied to the effective release/SHA;
the local plan or a prior release does not authorize a staging write.

The custody request must contain `scenario=functional-window-2-independent`,
the independent namespace, and exactly the aliases required by the plan. The
runner can pass `credential_namespace` in its plan so the provider cannot
silently read the legacy namespace.

Generate the read-only plan from the runtime fixture output with
`scripts/functional_window2_independent_plan.py`. The plan asserts:

- B04: HTTP 200, `comparison_status=no_savings`, `savings_cents=0`.
- B05: HTTP 200, `comparison_status=data_inconsistent`, `savings_cents=null`.
- B21r: HTTP 200 and the expected medical-line count/ID from the isolated
  fixture.

Use the official HTTP runner only after the release source and authorization
JSON match the active candidate. It must run over HTTPS in QA and use the
private custody command; credentials, signed links and clinical values are
never written to evidence.

## Closure

In a `finally` path, reset B21r by ledger ID, remove only price/catalog
fixtures created in this namespace, revoke custody, reset the independent
fixture manifest, and read back the independent baseline. A reset must reject
an ID not present in the run ledger. The legacy manifest `id=2`, its records
and hashes are read back and must remain unchanged. Repeat closure after a
simulated assertion/worker failure; an incomplete ledger remains open and is
not reported as `PASS_QA`.

This flow does not authorize B10/B15, B18, B23 or B24.
