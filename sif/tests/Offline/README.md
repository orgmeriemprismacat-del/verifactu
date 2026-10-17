**UC-020c/d · SIF de prova composta (17/10/2026):** `Uc020cStackedSnapshotReaderOfflineTest.php` cobreix ara `loadOptional`; `Uc020cStackedRepositoryRoutingOfflineTest.php` recorre les dues fonts WEB amb PDO simulat; `Uc020cStackedFiscalGuardOfflineTest.php` verifica el guard final i el flag OFF. Incloses al workflow `.github/workflows/uc020c-temporal-offline.yml`, **no executades nativament en aquest tall**. Contracte estàtic `web/tests/uc020c_stacked_fiscal_route_contract_test.cjs` **24/24 PASS V8 simulat**, no substitueix aquestes suites ni MySQL/Redsys/AEAT.

# UC-020c — Proves offline autònomes

Aquests scripts tenen codi executable de primer nivell i, en algun cas,
substituts de classes PHP productives. **No es poden carregar** en el procés
global de `sif/tests/run-tests.php`: aquest executor fa
`require_once` de `Unit/*Test.php` conjuntament i podria provocar
classes duplicades, execucions amb efectes laterals o fallades de la suite.

S'executen **cadascun en un procés PHP nou** mitjançant
`.github/workflows/uc020c-temporal-offline.yml`. L'executor mysqli
simulat de WEB s'ha d'invocar amb `php -n` i manté el seu fitxer WEB.
Els runners aquí no realitzen càrrecs, no escriuen factures, no contacten
AEAT ni utilitzen MySQL.

Les classes de producció continuen en `sif/src`; no s'han substituït
per les classes simulades d'aquest directori a cap desplegament.
