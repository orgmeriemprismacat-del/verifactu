**Tiquet de la mateixa transacció UC-107 (17/10/2026, PR #1089):** `web/inc/CourseTemporalStackedClaimTicket.php` i `web/tests/uc020c_claim_ticket_transaction_offline_test.php` (PHP 8.4.24, `php -n` **55/55 PASS**, lints PASS, blobs exactes GitHub `d852bfaab5f011ce444308c4df146e1944500cb2` i `fd21138b881cffbc01d8e7612b90c60f7d8be205`). L'objectiu és preservar una sola crida al `claimUnique` existent de #1052, al mateix `mysqli` que les dues escriptures de #978, amb preflight abans d'IDPAG/SMTP i rebuig de reintents. Els dobles de `mysqli` i CAS/INSERT són **sintètics**: això NO verifica una transacció MySQL real ni el rollback físic, ni activa el circuit. El POST real segueix bloquejat. Test aïllat també a preflight/workflow, sense tocar `sif/tests/run-tests.php`.

**Pont UC-020c/020d (17/10/2026, PR #1089):** `web/tests/uc020c_claimed_quote_bridge_offline_test.php` comprova el nou adaptador WEB `CourseTemporalClaimedCouponQuote.php` sobre dades sintètiques amb les classes reals de la #978: **27/27 PASS PHP 8.4.24**, dos lints PASS i SHA dels dos fitxers coincidents amb GitHub. El test és independent, invocat amb PHP nou des del preflight i el workflow. L'adaptador només construeix un pressupost des d'un resultat ja validat; la reserva CAS, el bloqueig de fila i l'alta UC107 continuen propietat de #1052. No s'habilita el checkout ni un resultat fiscal signat.

**Ampliació UC-020c (17/10/2026; PR complementària #1089 apilada sobre #978):** `Uc020cStackedFixedAndAmountParityOfflineTest.php` afegeix el flux pur WEB→SIF per TIPUS_CALC=1 (100→80→75, components 20+5) i TIPUS_CALC=2 (100→80→70, components 20+10), alteracions de snapshot i substitució ACUM0 amb reconfirmació. El runner és una prova PHP offline separada, mai a Unit/*, incorporada a CI i al preflight. **Test PHP natiu 19/19 PASS** en un conjunt exacte de 7 fitxers amb blobs GitHub comprovats per `git hash-object` i `php -l` 7/7 PASS. La sintaxi del preflight es compila amb V8 (PASS), però les suites integrades i GitHub Actions continuen sense execució acreditada en aquest tall. El preflight anterior tenia una coma omesa que el feia invàlid; s'ha corregit a #1089. Ni els tests ni el preflight autoritzen DDL, flags, cobrament o desplegament.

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
