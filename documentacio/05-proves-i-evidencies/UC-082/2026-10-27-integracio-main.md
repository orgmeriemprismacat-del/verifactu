# UC082 — candidata reconciliada amb main, 27/10/2026

HEAD provat `9805afbc0f9636ad2bf547508d3fbd4b635a727e`, main `48cd7d634a67a2279645f9f2f78b033a6ce5272c`.
Entorn local PHP8.4/MySQL8.4, fixtures i HTTP loopback.

## MySQL/HTTP/CLI

```text
PASS missing projection classified
PASS run and item committed
PASS equivalent retry and normalized key reuse items
PASS persisted minimal snapshot reconstructs the input hash
PASS requests and terminals audited
PASS personal notes absent from output
PASS permission denied
PASS denial creates no run
PASS untyped scope rejected
PASS changed snapshot conflicts with old key
PASS invoice before payment is not a payment mismatch
PASS legacy paid summary is not verified bank evidence
PASS IDPAG conflict detected
PASS invoice allocation does not invent individual attribution
PASS replay preserves external resolution
PASS audit failure rolls back whole run and items
PASS retry after rollback creates exactly one run
PASS source unavailable never returns zero differences
PASS source failure leaves no completed run
PASS concurrent same-key execution is blocked
PASS diagnostics create no payment or invoice
PASS exact decimal allocation mismatch detected
PASS new payment data cannot reuse old snapshot
PASS sum of allocations is compared with the receipt amount
PASS nontransactional source rejected
PASS absent enrollment in both sources is not a clean match
PASS incomplete foreign run is never falsely completed
PASS inconsistent persisted item count rejected
PASS panel preview creates no run
PASS panel reader cannot execute comparison
PASS panel comparison binds preview to actual captured data
PASS panel confirms and persists comparison
PASS reader can list runs
PASS reader can inspect only a legacy reconciliation run
PASS unconfigured role denied backend
PASS reader cannot resolve an item
PASS repair requires separately enabled writer
PASS unrepaired difference cannot be closed
PASS real UC047 writer repairs and verifies both sources
PASS summary repair persisted in WEB
PASS resolution response loss retry reuses completed command
PASS retry creates no duplicate WEB history
PASS command key cannot bind another decision
PASS failure after independent WEB commit propagated
PASS failed final commit retains durable pending command
PASS durable command is discoverable after session state loss
PASS group repair updates only selected enrollment
PASS interrupted repair resumes from verified WEB result
PASS interrupted repair never duplicates structured history
PASS repair creates no fiscal document or charge
PASS existing canonical ledger proves individual attribution
PASS verification closes externally corrected individual cause
PASS canonical ledger amount mismatch detected exactly
PASS duplicate summary notes detected
PASS HTTP action route rejects GET
PASS HTTP rejects unauthenticated session
PASS HTTP rejects missing CSRF
PASS HTTP rejects malformed JSON safely
PASS authenticated HTTP lists real reconciliation runs
PASS HTTP denies server-side unconfigured role
PASS HTTP expires old panel launch session
PASS authenticated panel renders form and CSRF
PASS HTTP preview executes real comparison safely
PASS HTTP confirmation persists fingerprint-bound run
PASS HTTP verifies and closes a corrected source conflict
PASS HTTP rejects stale comparison fingerprint
PASS private review CLI executes shared workflow
PASS CLI audit identifies process and channel accurately
PASS every request has an exactly linked terminal event
UC082: 69 PASS; disposable MySQL fixtures only
```

## Panell amb DOM/fetch simulats

```text
PASS panel loads current runs
PASS comparison requires a preview
PASS preview enables confirmation and shows differences
PASS all actions send trusted CSRF token
PASS confirmation sends the exact preview fingerprint and scope
PASS completed comparison invalidates old preview
PASS run view displays pending divergence
PASS uncertain repair preserves the command and displays recovery
PASS recovery retries exactly the same command
PASS acknowledged resolution clears local recovery state
PASS editing scope invalidates the preview
PASS read-only actor cannot confirm from the panel
PASS invalid scope is rejected before fetch
UC082 panel: 13 PASS
```

Contracte `uc047-release-manifest-contract.php`: PASS. Cap prova global ni
verificació del hosting atribuïda a aquesta execució.

| Font | SHA-256 |
| --- | --- |
| `sif/src/Service/LegacyReconciliationComparisonService.php` | `21f7fb08f742fa722e9cb214aedb4ec129eb582eb6e874a3b3ea4076a7b4a82c` |
| `sif/src/Service/LegacyReconciliationWorkflow.php` | `502d7801bbde52d9a0caecbf72fac00f079c9fae149ae031f10eb539368492ae` |
| `sif/tests/run-uc082-mysql.php` | `58814c8c2005bd90e1e5684e9e00939be1e88b5762719db08a03f73f9409fda3` |
| `sif/tests/uc082-panel.test.cjs` | `3428fcf8734e924a7f17ef54ecd736574fd918b8a1376a3650a0a4b429848fe0` |
