# UC-011 — Lectures SQLSTATE i compatibilitat del preflight amb MigrationRunner

**Data:** 30/10/2026. **Propietari del codi fiscal històric:** PR #870 (DRAFT). **Migracions físiques, backfill i ledger:** PR #1410 (DRAFT), **no modificada**. Aquesta és una correcció tècnica fail-closed, sense alterar cap regla fiscal aprovada.

## 1. Error de lectura fiscal que podia semblar absència de conflicte

`HistoricalInvoiceMigrationPreflight` ja protegia `prepare/execute=false`, però l'estat d'un `fetchAll()` o `fetchColumn()` fallit amb `PDO::ERRMODE_SILENT` no estava acreditat.

- En buscar factures amb el mateix número visible o components canònics, un `fetchAll()` que retornava una llista malgrat SQLSTATE d'error podia deixar passar un conflict com a no detectat.
- En llegir `fiscal_sequence.LAST_NUM`, `fetchColumn() === false` s'interpretava sempre com «no existeix checkpoint». Però `false` també pot indicar error de lectura.
- **Correcció en #870:** després de `fetchAll()`, exigir `PDOStatement::errorCode() === '00000'`; després de `fetchColumn() === false`, distingir EOF net d'error pel mateix SQLSTATE. Si l'estat és error, `null` o ni tan sols es pot consultar, retornar un **503 segur**, mai un fals zero ni una importació autoritzada.
- Es preserven els límits preexistents: col·lisió d'un segon número = 409; `LAST_NUM` fora de límits = 503; absència real de checkpoint en any en curs = 409; antic exercici absent requereix les altres validacions materials abans de qualsevol migració.

**Fitxers editats**: `sif/src/Service/HistoricalInvoiceMigrationPreflight.php` i `sif/tests/run-uc011-number-preflight-collision-no-db.php`. Cap migració SQL ni classe del MigrationRunner s'ha duplicat o copiat.

## 2. Reproducció vermell → verd amb blobs exactes

- **Abans**, preflight Git blob `6dc04a9e589334e25a1d957dc067a09eba811ccc`, executat amb la nova suite de 23 casos: **19 PASS / 4 FAIL, exit 1**. Fallaven precisament les dues lectures de col·lisió amb SQLSTATE HY000, el `fetchColumn(false)` amb HY000 i el `false` amb SQLSTATE no disponible.
- **Després**, preflight Git blob `6c61243ce49240bcf7981dfc7d84a4c87b6f68a5`, runner `35f080afe3fbfdbe25e4be1bf5a55d381eddebdc`: **23 PASS / 0 FAIL, exit 0**, `php -l` als dos fitxers PASS. `git hash-object` de cada fitxer executat coincideix exactament amb GitHub.
- PHP CLI 8.4.24, Linux; **PDO simulat i sense MySQL8 real**. Cap DML, DDL, factura, pagament, hash fiscal o AEAT.

La regressió conjunta **reexecutada** amb les quatre suites econòmiques i de lots del dossier 34 suma **118/118 comprovacions diferents PASS, 0 FAIL**: 21 reconstructor, 34 CLI de lots, 37 publicador, 3 concurrència diferent número de lot i 23 numeració fiscal. No sumar-hi les repeticions del runner de concurrència com a casos nous.

[Evidència JSON, SHA dels logs i red/green](../../05-proves-i-evidencies/UC-011/2026-10-30-numeracio-sqlstate-23-tests-118-regressions.json).

## 3. Bloqueig de les dues PR, amb autoritats separades

**Comparació exacta:** `main@f5a6c36573026dafb2991957c5b0c7aef90c75f9`, `#1410@e772583e63c903dbe23d033b5497d5e587b194e3` mantenen `HistoricalInvoiceLegacyCoveragePreflight.php` blob `220bbc054336b73483418617940f4cfccf70b803` (182 línies). `#870` té blob `3dac92e932abc4332dcb971adc70961e3bdb713d` (299 línies).

L'owner #870 afegeix **tres grups bloquejants** que no existeixen en el classificador carregat actualment per `MigrationRunner::migrate()` ni per `HistoricalInvoiceIdentityMigrationRecoveryGuard::qualify()` de #1410:

1. `historical_line_source_mismatch_present`: línia de factura històrica amb SOURCE_ID absent/invàlid o sense relació fiscal exacta.
2. `historical_r_without_lineage_present`: rectificativa R històrica sense cap original vinculat.
3. `historical_r_lineage_inconsistent_present`: original R inexistent o fiscalment incompatible, mode/motiu, emissor/procedència o altre vincle incoherent.

**Conseqüència:** els PASS de `#1410` sobre el prefix estructural actual **no proven** aquests tres SELECT addicionals, encara que el runner sí valida claus úniques, CHECK, FK, tipus i integritat literal dels claims amb el seu guard propietari. La combinació **requereix** una prova MySQL8 amb totes dues versions conciliades **abans de DDL/backfill o importació real**, no és correcte copiar a cegues el codi de #870 per damunt de #1410 o a l'inrevés.

Handoff verificat al comentari GitHub [#1410 / 6514230699](https://github.com/orgmeriemprismacat-del/verifactu/pull/1410#issuecomment-6514230699). La matriu inicial de **154 paths** (132 nous, 21 divergents i 1 idèntic) és una fotografia pinned anterior a aquesta acta: [matriu tres branques](../../05-proves-i-evidencies/UC-011/2026-10-30-matriu-actual-154-paths-3-branches.json).

## 4. Decisió operativa: NO-GO

- **IMPLEMENTAT EN BRANCA:** control SQLSTATE i prova de regressió.
- **PROVAT LOCALMENT:** 23/23, i 118/118 en bateria conjunta amb fonts sintètiques.
- **PENDENT:** MySQL8, assaig de lectura SQLSTATE amb driver real, adopció coordinada del preflight #870 al MigrationRunner #1410, resolució dels casos materials fiscals (293 R, 495 orígens absents, 49 atribucions ambigües, cinc dates i custòdia dels originals), reconciliació de fitxers de main.
- **NO EXECUTAT:** SQL de migració real, backfill, factures, CHARGE/REFUND, modificació de registres AEAT, FTP, hosting, activació, merge o desplegament. Cap resultat de les suites pures concedeix aprovació fiscal automàtica.

**Continua NO-GO per aplicar la UC-011 a dades reals.** Cal mantenir `ready_for_import=false` fins a la validació material individual, el preflight complet i l'acceptació explícita.

## Actualització de compatibilitat C21 (#1410, 30/10/2026)

La PR estructural ha avançat a **#1410@cfe5eb3ac2688d1285f6f1ac0ca63c5290989ce6**. El seu resum ja indica **148 fonts, 58 migracions registrades i 90 pendents**, inclosa la reconciliació de CHECKs; el prefix 1–90 s'ha exercitat en laboratoris MySQL 8.0.40, no al hosting. Això **supera només** l'estat estructural anterior de 89 pendents C20.

**Contrast nou de blob real:** #1410 C21 encara carrega `HistoricalInvoiceLegacyCoveragePreflight.php@220bbc054336b73483418617940f4cfccf70b803`, sense `historical_line_source_mismatch_present`, `historical_r_without_lineage_present` ni `historical_r_lineage_inconsistent_present`. La classe `HistoricalInvoiceIdentityMigrationRecoveryGuard.php@6c3b4fc7486606a69fa73487784f726710d2bf58` també continua invocant aquest preflight. **La necessitat d'integrar i tornar a provar la versió més estricta de #870 no s'ha resolt** per l'ampliació C21. Cap actuació automàtica de merge/DDL deriva d'aquesta verificació.
