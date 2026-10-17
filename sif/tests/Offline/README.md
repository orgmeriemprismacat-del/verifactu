**UC-020c · barrera fiscal de rebuts fraccionats (17/10/2026, #1089):** el test nou `Uc020cStackedReceiptCoverageGuardOfflineTest.php` (blob `7af59c92f3564b02a3cf7889280b6546f051e3cd`) s'executa contra el guard real de #978 `TemporalCourseInvoiceSnapshotGuard.php` (blob `59ba2ae17ef1d43b268d4928d2fb8d1cc3ca24b6`), **16/16 PASS amb PHP 8.4.24 i `php -n`**, imports sintètics i flags restaurats. Inclòs a preflight/workflow.

**FAIL de codi pendent del propietari, prova deliberadament NO convocada al preflight:** `Uc020cStackedLedgerCoveragePendingOwnerTest.php` (blob `d5150717a9a2525a7a1bd2cf1852f236378f9507`) retorna **FAIL exit 1** perquè el guard actual accepta cinc valors invàlids de `paid_before` amb contracte present. No confondre 16 PASS amb contracte de ledger complet ni activar facturació. [Evidència, cinc reproduccions i fitxer propietari](../../../documentacio/05-proves-i-evidencies/UC-020/2026-10-17-uc020c-stacked-receipt-coverage-native.md).

**ESTAT VIGENT UC-020c — 17/10/2026, PR #1089 (proves complementàries):** el recorregut de checkout acumulat és propietat de la [PR d'integració #1097](https://github.com/orgmeriemprismacat-del/verifactu/pull/1097), encara DRAFT i sense merge. Els helpers de tiquet/quote preparats inicialment a #1089 i les seves tres suites s'han **retirat del HEAD de #1089 per haver quedat SUPERATS PER #1097**; es conserven els blobs i resultats històrics als commits i al dossier, no són runners actuals. No reintroduir-los ni proclamar la suma dels seus asserts com a proves actuals del HEAD.

**Prova nova executable i independent:** `web/tests/uc020c_coupon_amount_fixed_property_offline_test.php` (blob `160a7d5382379f6d160d57da823806311714c0b1`) invoca la classe de producció `CoursePromotionSequentialQuote.php` (blob `f6741feec6675bfd846b310fa14b742205ae68d6`) per als codis `TIPUS_CALC=1/2` i `ACUM=0/1`, imports límit, components fiscals candidats i reconfirmació quan un codi substitueix una oferta millor. **PHP 8.4.24: 23.103/23.103 PASS en 2.100 parelles de quotes**, 2 lints PASS, `git hash-object` dels dos fitxers idèntic a GitHub. Dades sintètiques, **sense DB, claim, factura, Redsys ni AEAT**. Incorporada al preflight i workflow com a procés separat.

**Evidència:** [23.103 proves natives i SHA exactes](../../../documentacio/05-proves-i-evidencies/UC-020/2026-10-17-uc020c-amount-fixed-property-native.md).\n\n**Preflight #1089:** corregida la coma absent que el feia sintàcticament invàlid, eliminada una invocació duplicada del lector PDO i afegit `DUPLICATE_OFFLINE_EXECUTOR` com a fallada explícita si una mateixa ordre es repeteix. Conserva les suites de #978 i el nou `CourseTemporalStackedCheckoutPlan` del front propietari. **La suite global i GitHub Actions continuen NO EXECUTADES/NO VERIFICABLES**, i la instal·lació física i flags NO estan autoritzats.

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
