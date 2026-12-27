# FAC044 · Productor fiscal natiu i partició històrica exacta
27/12/2026 · base `05a8c2afa0f9d4c21be783f114cbfae02f1bd283` · [decisió](../../../../00-control/01-governanca/DEC-INTRA-FAC044-NATIVE-FISCAL-PRODUCER-PARTICIO-2026-12-27-01.md).

## Proves locals
- PHP WASM/SQLite: `fac044-wallet-native-fiscal-producer-no-db.php` 20 assercions, `historical-receipt-exact-partition-no-db.php` 8 assercions. Validen contractes i scope, reclamació/relectura SQL, canvis de cèntims, partició íntegra, ambigüitat, capacitats i integració del planner del rebut bancari complet (sense escriptura de pagaments).
- `fac044-wallet-fiscal-handoff-no-db.php` 23, `student-wallet-direct-transfer-sqlite.php` 199, `historical-compensation-fiscal-attribution-no-db.php` 16, `run-mixed-historical-receipt-no-db.php` 14 casos, `manual-historical-receipt-family-no-db.php`, `fac044-historical-credit-chain-sqlite.php`, `fac044-course-change-multi-fiscal-handoff-no-db.php`, `fac044-course-change-fiscal-producer-no-db.php`: PASS.
- Lint PHP canviats, node --check, Consulta alumne: seguretat 94, free-transfer, wallet, V12 context, HTML, factura, read-isolation, economic-race i withdrawal-transfer: PASS. No s'ha executat `InvoiceService` ni el propietari UC074 real contra MySQL en aquestes proves; no són evidència HTTP o fiscal viva.
- No DDL, flags, secrets ni dades reals canviats. Pendent validar emissió parcial nativa, duplicats i recuperació del circuit complet a DEV amb els propietaris, rol i autorització configurats. Casos sense partició acreditable continuen REVIEW.
