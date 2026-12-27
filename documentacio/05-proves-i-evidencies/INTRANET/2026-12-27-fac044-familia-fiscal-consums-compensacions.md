# FAC044 · famílies fiscals individuals i conciliació de consums històrics
27/12/2026 · [Decisió](../../../../00-control/01-governanca/DEC-INTRA-FAC044-FAMILIA-FISCAL-CONSUMS-2026-12-27-01.md).

## Proves locals (PHP WASM amb SQLite de fixtures; sense efectes remots)
- Sintaxi 4 serveis PASS.
- fac044-wallet-native-fiscal-producer-no-db.php: 29 assertions PASS, inclou PACK/GRUP, IDPAG/relacions/línies, destí amb factura existent, F1 aliena, mateix àmbit familiar i exclusió USOC.
- historical-compensation-fiscal-attribution-no-db.php: 22 assertions PASS; atribució global, consum que resol ambigüitat, capacitat, cronologia/membre i consumidor contradictori.
- manual-historical-consumption-graph-no-db.php: PASS; proves de línia absent identificable i rebuig d'àmbit ambigu/sense scope/import excessiu.
- fac044-historical-credit-chain-sqlite.php: PASS; graf existent, particions de rebuts externs, arrel compensada, identificació contextual i prova que el punter físic continua NULL.
- manual-historical-external-transfer-sqlite.php: PASS.
- Regressions: fac044-wallet-fiscal-handoff-no-db.php (23), student-wallet-direct-transfer-sqlite.php (199), historical-receipt-exact-partition-no-db.php (8), fac044-course-change-multi-fiscal-handoff-no-db.php, manual-historical-receipt-family-no-db.php, manual-workspace-historical-receipt-no-db.php, run-mixed-historical-receipt-no-db.php PASS.
- Node: consulta-alumne-free-transfer, wallet, incoming-transfer (static; sense Chromium), dev-seguretat (94/0) PASS.

No s'ha executat MySQL8 de DEV, HTTP, AEAT, Moodle, una factura real ni un moviment real. Estat QA/hosting/desplegament NV. No s'ha modificat cap flag ni secret. No s'han modificat migracions ni el manifest: els quatre serveis ja hi eren inclosos. Pendents legítims: factura comuna de diversos membres, finançament USOC/REGAL especialista, procedència sense assignació ni partició acreditable, persistència de scope antic de les porcions consumides. NO GO operatiu fins validació.
