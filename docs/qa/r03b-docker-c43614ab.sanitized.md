# R03b — Docker middleware QA

- Candidate: `c43614ab`
- Route: `GET /api/v1/orders/{order_id}/invoices/{invoice_id}/download`
- Capability: `api:operation:api:v1:orders:invoices:download`
- Stack: disposable Docker, MySQL/Redis, Laravel middleware real, HTTPS request context
- Assertions: 8 passed

## Results

| Check | Result |
|---|---|
| Native owner without step-up grant | HTTP 403 `STEP_UP_REQUIRED` |
| Native owner with invoice-bound grant | HTTP 200, `application/pdf` |
| Leo, even with the literal download capability | HTTP 403 `CONSUMER_NOT_AUTHORIZED` |
| Grant/token binding and owner isolation | PASS |
| Revocation/fixture baseline after test | PASS |

No OTP, access token, grant identifier, usable link, document content, or credential was retained.

The disposable stack was removed with its MySQL volume and network. Final database counts for step-up grants, consumers, and PATs were all zero before teardown.
