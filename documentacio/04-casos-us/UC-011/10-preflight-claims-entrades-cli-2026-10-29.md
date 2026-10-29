# UC-011 — Preflight global, entrada CLI i prova d'execució controlada — 29/10/2026

**Propietari:** PR [#870](https://github.com/orgmeriemprismacat-del/verifactu/pull/870). **Coordinació** amb PR [#1410](https://github.com/orgmeriemprismacat-del/verifactu/pull/1410), observada a `5c825384824a3de37816dfe52697b1067e5ad8fa`. **Baseline** `main@bb95be488c51ab96be01252af434f083fad696b6`. Cap SQL executat sobre les quatre bases reals, cap `main` merge.

## Codi real incorporat

1. `HistoricalInvoiceLegacyCoveragePreflight::readyForControlledImport()`: decisió pura **fail-closed** a partir de l'inspector canònic. Requereix `ok=true`, `read_only=true`, `schema_state=APPLIED`, `already_applied=true`, `blocking_count=0` numèric, tots els `blocking_group_counts` estrictament enters zero i un mapa no buit. La simple existència de `historical_invoice_legacy_coverage` **no és prova de migració completada**.
2. `HistoricalInvoiceMigrationService::importHistoricalInvoice()`: executa **dins de la transacció** el preflight de schema/ledger, procedència i claims abans del preflight de numeració i abans de qualsevol INSERT en factura. Un error de backfill/ledger rebutja amb 503; no depèn d'escollir un CLI concret. Això protegeix també el script de procés directe.
3. `uc011-historical-dev-trial.php`: el preview continua possible, però exposa `claim_schema_state`, `claim_blocking_count` i `claim_import_prerequisites_met`; `--execute-dev` rebutja si no és `APPLIED` i net. Conserva max. 10 documents, DSN `sif_dev`, confirmació expressa, ID origen/UUID abans de número.
4. `process-historical-invoice-migration.php`: el script directe no admet PRE/PROD/test, ni DSN diferent de `sif_dev`, ni confirmació absent/divergent; comprova `DATABASE()` contra `sif_dev`. Payload únic privat (no symlink, màxim 8MiB, fora de Git/DocumentRoot), arguments estrictes. Errors públics sense dades fiscals, NIF, paths ni SQL. Servei canònic preservat.

No es crea cap nova taula, migrador, actor, sèrie, factura, `payment_transaction`, `payment_allocation`, document, hash fiscal, cua AEAT o registre AEAT.

## Proves realment executades

| Test | Resultat | Nivell |
|---|---:|---|
| `sif/tests/run-uc011-exact-decimal-pure.php` | **43/43 PASS** | Classes reals amb SHA blob GitHub idèntic, PHP 8.4.24 |
| `sif/tests/run-uc011-coverage-readiness-no-db.php` | **17/17 PASS** | Inspector real, valors sintètics; PHP 8.4.24 |
| `sif/tests/run-uc011-coverage-inspect-fake-pdo.php` | **8/8 PASS** | Inspector complet, PDO simulat; migració SQL de hash **sintètica local** |
| `scripts/migration/tests/test_uc011_direct_cli_negative.py` | **9/9 PASS** | Còpia exacta del CLI GitHub i configuració sintètica, subprocess PHP |
| `php -l` | **PASS** | Decimal, inspector, script CLI i runner de FakePDO |

**Total 77 PASS de casos locals específics.** Proves de les classes/CLI copiades amb `git hash-object` igual al blob GitHub, aïllades, sense xarxa ni MySQL, amb config fake. Els altres runners existents a #870 i les 3/4 regressions de `HistoricalInvoiceMigrationServiceTest` **no s'han executat al HEAD final** perquè el checkout complet amb `mbstring`, `pdo_mysql`, esquema i entorn MySQL8 descarregable no està disponible aquí. No confondre PDO simulat amb MySQL real ni test sintètic amb E2E.

## Conjunt de proves pendents

- `php sif/tests/run-uc011-decimal-idempotency-no-db.php` sobre checkout complet, test del builder i suite `sif/tests/Integration/HistoricalInvoiceMigrationServiceTest.php`, inclosa la nova regressió que destrueix un claim en una BD `sif_test*` efímera i comprova 503/no nous INSERT.
- Assaig MySQL8 de migració canònica UC011: migració original i hash `2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql`, `sif_schema_migration`, origen/UUID/claim únics, duplicats/col·lacions, rollback i dos workers.
- Benchmark del preflight agregat dins transacció amb 63.977 orígens, repetit en lots, i proves d'error d'operació/commit incert.
- Verificació material de les 293 R, 495 documents sense vincle, cinc dates divergents, 49 assignacions sense origen individual, custòdia PDF reconstruït vs original i rol d'accés a la consulta alumne.
- Test E2E de WEB↔SIF i consumidor d'Intranet; no marcar saldos exigibles a partir de `PAGAMENT`, `DATA PAG` o `SOURCE_CHANNEL=MIGRACIO`.

## Dependència exacta #1410

El CREATE de `historical_invoice_legacy_coverage` al paquet estructural de #1410, per si sol, no configura el ledger/backfill canònic. La via actual de #1410 **ja considera superada l'aplicació directa dels quatre SQL independents** i preserva `MigrationRunner` i el seu inventari; no s'ha de fer ni backfill manual ni marcar el ledger directament. Si la BD és parcial, bloquejar i documentar la recuperació. En aquesta PR no es canvia cap fitxer propietari de #1410. El handoff #1410 encara fixa un perfil de #870 anterior; cal requalificar un nou SHA exacte del propietari abans d'atribuir-ne capacitats verificades, mai actualitzar el pin a cegues.

**Estat de lliurament:** IMPLEMENTAT en PR #870, PROVAT localment dins dels límits descrits, PENDENT de MySQL8, acceptació fiscal i dades reals, **NO DESPLEGAT / NO MERGE**. La PR continua DRAFT i la comparació amb `main` actual requereix conciliació abans d'un merge (no autoritzat).
