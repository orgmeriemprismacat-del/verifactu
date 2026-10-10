# UC-011 · Primera extracció executable de la PR #222: identitat d'origen

**Tall:** `main@9691409823372435639b9878806d495a508a0d1f`. **Branca:** `fix/uc-011-legacy-origin-unique-2026-10-09`. **Abast únic:** el claim transaccional que vincula exactament un `web.factures.id` amb una única factura SIF.

## Fonts contrastades
- PR #132 (ja integrada a main), PR #222 (draft divergent) i PR #305 (documentació general de la UC).
- Reutilitzats de #222 els conceptes `historical_invoice_legacy_coverage`, el repository `HistoricalInvoiceLegacyCoverageRepository` i la crida transaccional `reconcileLegacyIdentity`; no s'importen ni les seves rutes documentals desfasades ni els gates productius.
- **Correcció nova sobre #222:** `assertLegacySourceBinding` valida abans de la transacció que `legacy_id` és un enter positiu i que existeix **exactament una** relació `HISTORIC_WEB_FACTURES/HISTORIC_LINK` amb el mateix ID. A #222 el claim podia existir sense una relació equivalent quan el JSON aportava `relations` explícites.

## Fitxers modificats
- `sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql`: tabla `historical_invoice_legacy_coverage`, 3 UNIQUE, CHECK, FK i backfill fail-closed de `fact_rels`.
- `sif/src/Repository/HistoricalInvoiceLegacyCoverageRepository.php`: `claim` + `findClaim FOR UPDATE`.
- `sif/src/Service/HistoricalInvoiceMigrationService.php`: verificació de binding abans de mutar i claim dins la transacció abans d'`E_FACT`/audit.
- `sif/tests/Integration/HistoricalInvoiceLegacyIdentityTest.php`: tests de reintent, col·lisió/rollback, mismatch, absència o duplicació de relació històrica.

## Garanties i limitacions
- Mateix `legacy_id` amb nova clau/numero → 409, rollback; mateix UUID/key en reintent → REUSED.
- Relació històrica absent, duplicada o amb ID divergent → 422 sense INSERT.
- Es conserva el `HistoricalInvoiceMigrationRepository` actual de main i el hash de payload; no es reescriuen altres peces compartides.
- **Migració no aplicada en aquesta revisió:** abans d'executar cal preflight read-only dels orígens i de possibles duplicats en dades reals. Els UNIQUE tenen intenció de fallar davant dades ambigües. `MigrationRunner::migrate` pot deixar DDL parcialment creat per commits implícits de MySQL; cal procediment de recuperació, no executar a cegues. 
- `TestDatabase::fresh` trunca taules en BD `sif_test*` i està protegit amb SIF_ENV=test: **mai executar contra una base que contingui dades a conservar**.
- **NO EXECUTATS:** php -l, integració MySQL 8, prova concurrent, regressió general i preproducció. GitHub Actions actualment no proporciona evidència runner completa.
- **NO-GO** per activar migracions productives o fer merge de codi sense CI/validació MySQL.
- Els UML de la PR #305 descriuen aquests elements com a candidats fins al merge; després actualitzar els estats i la traçabilitat sense copiar documentació històrica.

## Criteris d'acceptació d'aquesta PR
1. PHP lint de fitxers canviats.
2. Aplicar migració a MySQL 8 de test i executar suite UC-011 + regressió SIF dirigida.
3. Provar existent/reused, col·lisió concurrent i doble origen (409), JSON inconsistent (422), orígens sense relació i coherència E_FACT.
4. Abans de migrar dades reals: inventari/duplicats, còpia i retorn segur si el backfill falla.
5. Comparar amb main i altres PR d'UC-004/007/010. Aprovar revisió de seguretat.
6. Deixar `production_enabled=false`; cap desplegament inclòs.

## Preflight de migració de només lectura

Nou `sif/scripts/preflight-uc011-legacy-coverage.php` i `HistoricalInvoiceLegacyCoveragePreflight::inspect`: analitza, sense modificar dades, els orígens SIF inconsistents o duplicats, el tipus `HISTORIC_LINK`, la correspondència amb factures `HISTORICAL/MIGRACIO`, les claus idempotents amb múltiples orígens i el ledger de migracions. Retorna només comptadors agregats, sense NIF ni identificadors de factures. Rebutja execució en producció i detecta `PARTIAL_TABLE_WITHOUT_LEDGER` o `LEDGER_WITHOUT_TABLE`.

`ready_for_schema_migration` només pot ser cert si encara no existeix la migració i tots els comptadors bloquejants són zero. **No substitueix** l'inventari de la BD `web.factures`, la prova amb MySQL 8, l'auditoria d'originals ni cap aprovació de producció. S'afegeixen dues proves d'integració de diagnòstic **NO EXECUTADES**. La suite `TestDatabase::fresh()` és destructiva sobre `sif_test*`.

## Segona revisió del 09/10/2026 — hardening i compatibilitat

**Diferències implementades en aquesta branca respecte de #222:**

- `HistoricalInvoiceMigrationService::assertLegacySourceBinding` també admet els àlies de la capa històrica (`legacy_id`, `source_id`, `id_factura_web`). Un origen representat per múltiples àlies contradictoris retorna 422. Es normalitzen cadenes numèriques vàlides incloses les que tenen zeros a l'esquerra, i es rebutgen ID no positius o superiors al màxim de la columna `BIGINT` que admet l'API actual (límit de servei 2147483647).
- `HistoricalInvoiceLegacyCoveragePreflight::inspect` valida el SHA-256 de `sif_schema_migration` contra el fitxer SQL real a `sif/database/migrations/`: `LEDGER_HASH_MISMATCH` és NO-GO. Detecta també claims absents per a orígens històrics persistits i claims presents amb UUID/relació/idempotency key incoherents.
- Per a l'estat `APPLIED`, `read_only=true` i `already_applied=true` **no volen dir que els claims siguin coherents**: cal `blocking_count=0`. El resultat `ready_for_schema_migration` queda sempre fals si ja s'ha aplicat el DDL.
- S'han incorporat cinc escenaris addicionals a `HistoricalInvoiceLegacyIdentityTest`: àlies equivalent, àlies contradictoris, absència de claim, claim adulterat i hash del ledger adulterat (restaurat amb `finally`). Total: **12 mètodes test definits, no executats**.

**Límit de validació:** cap suite PHP/MySQL executada. GitHub Actions [run 37923014324](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37923014324) té job `sif-tests` sense passos i no es poden obtenir logs de job (`BlobNotFound`). No es dedueix cap èxit ni cap fallada funcional. Aquests canvis no habiliten producció, no executen migracions, no alteren `original/` ni representen un desplegament.

**Conflicte amb main:** les fonts base compartides (builder, MigrationRepository, MigrationRunner, TestDatabase i MigrationService) es mantenien amb els mateixos SHA de blob a `main` durant aquesta revisió, però `main` avança amb altres PR i cal refrescar el diff abans del merge.

**Propera validació executable:** recuperar les comandes documentades a `sif/tests/README.md` i executar `sif/scripts/local-test.ps1` en entorn PHP/MySQL 8 amb BD sintètica `sif_test*`. El runner reinicialitza/trunca taules de negoci de test. No utilitzar mai dades a conservar. Provar duplicats intercalats des de dues connexions, E_FACT, SQL DDL i recompte d'efectes fiscals nuls.

## Suite selectiva i prova local reproduïble

- Afegit `sif/tests/run-uc011-tests.php`, que aplica el protocol de bloqueig MySQL de les suites per UC ja existents i exigeix `SIF_ENV=test` + `sif_test*`. Abans de crear o truncar dades, passa pels controls `TestDatabase::connect/fresh`. Inclou 11 classes de prova: builder, servei, idempotència/governança, inventari, custòdia, tall de mutacions llegades, accés privat documental i scripts de preproducció. **La suite no s'ha executat** perquè no hi ha MySQL amb `pdo_mysql` i base sintètica disponible a l'entorn d'aquesta revisió.
- **Comprovació local real (2026-10-09):** s'ha recuperat el blob de GitHub del runner, s'ha reconstruït una còpia byte a byte, s'ha verificat amb `git hash-object` = `702b39fdbd47c208277e4cc313ad8200798a8ad2`, i s'ha executat `php -l` amb PHP CLI 8.4.24: `No syntax errors detected`. **Abast de l'evidència:** només sintaxi de `run-uc011-tests.php`, no de tota la UC ni del servei.
- **Comanda de suite per entorn equipat:** `php sif/tests/run-uc011-tests.php` des de l'arrel amb les variables/connexions segures de `sif/tests/README.md`. Aquest executor és **destructiu sobre la BD de proves**; el responsable de l'entorn ha de validar prèviament que `TestDatabase` apunta només a dades descartables. Conservar recompte PASS/FAIL, hash del commit i logs abans d'acceptar la PR.

**Validació pendent no substituïble:** sintaxi dels altres PHP, MySQL 8 (backfill/migracions), proves concurrents, efectes fiscals nuls, integracions amb UC-004/007/010 i preproducció; cap merge ni desplegament.

- **Segona comprovació local de sintaxi PHP:** blob `sif/scripts/preflight-uc011-legacy-coverage.php` SHA `3795ef392ffdc8b464194194241d84abc6d25a25`, reconstruït i verificat bit a bit amb `git hash-object`, `php -l` amb PHP 8.4.24 → `No syntax errors detected`. Comprovació de sintaxi únicament, **no valida la connexió a BD ni la consulta SQL**.

## Tercera revisió del 09/10 — migració fail-closed i integritat de claims

- **SQL corregit:** `2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql` ja no usa `SELECT DISTINCT` al backfill. Una fila origen repetida (incloent repeticions idèntiques de `SOURCE_ID + UUID_FACTURA`) ha de generar violació `UNIQUE`, no desaparèixer silenciosament. El preflight read-only detecta duplicats abans de DDL; el runner general de migracions **no imposa per si sol aquest preflight**, per això no es pot autoritzar una aplicació productiva encara.
- **Preflight reforçat:** consulta de claims amb `LEFT JOIN factura` i `f.UUID_FACTURA IS NULL`, per detectar claims orfes encara que un entorn amb FK temporalment deshabilitada hagi introduït inconsistències.
- **Proves afegides:** `testPreflightDetectsPartialTableWithoutMigrationLedger`, `testMigrationSqlDoesNotHideDuplicateLegacyRows` (contracte estàtic) i `testPreflightDetectsOrphanLegacyClaim` (fixture sintètica amb restauració de `FOREIGN_KEY_CHECKS` i UUID en `finally`). El total és **15 tests d'integració definits**, encara **NO EXECUTATS**.
- **Risc operatiu de DDL parcial:** `MigrationRunner::migrate` registra el ledger després d'executar el fitxer SQL, i els DDL MySQL fan implicit commit. Si el backfill falla, la taula pot quedar creada i sense ledger. Es tracta com a **NO-GO** i requereix inspecció/recuperació abans d'un nou intent.
- **No canvia:** cap codi `original/`, `web/`, altres UC ni cap estat de producció. No s'ha executat cap migració real, ni cap test contra MySQL, ni hi ha evidència de desplegament.

## Evidència de lint del servei de preflight (09/10, nova)

S'ha recuperat el contingut exacte de `sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php` del GitHub commit vigent de la PR #338, reconstruït a l'entorn local i comprovat amb `git hash-object`, resultat `7c6cb702aac446d7e53c9740adcc02050603d695` (coincideix amb el SHA de blob de GitHub). `php -l` amb PHP 8.4.24: `No syntax errors detected`. **És només comprovació de sintaxi del servei**, no execució d'`inspect()`, ni prova SQL/MySQL, ni autorització productiva.

## Evidència nova executada — estats de preflight sense MySQL (09/10/2026)

S'ha incorporat al repositori `sif/tests/run-uc011-preflight-state-tests.php` per provar l'arbre de decisions de `HistoricalInvoiceLegacyCoveragePreflight` sense connexions reals. Utilitza subclasses de `PDO` i `PDOStatement` amb respostes sintètiques deterministes; no toca dades reals i falla si el servei emet SQL de mutació dins de les consultes simulades.

**Prova reproduïble real:** s'ha reconstruït des de GitHub i verificat amb `git hash-object` el blob exacte del runner `0bccbc87879e0fea0a67a5ff6a3f726b9fabed31`; blob exacte del servei `7c6cb702aac446d7e53c9740adcc02050603d695`; i SQL de migració `8a6f02ed7005ee111e77c5996ef39981dbe39ffd`. PHP CLI 8.4.24: `php -l` sense errors i execució de `php sif/tests/run-uc011-preflight-state-tests.php` amb **8 PASS / 0 FAIL** en els estats `NOT_APPLIED`, `APPLIED`, `LEDGER_HASH_MISMATCH`, `PARTIAL_TABLE_WITHOUT_LEDGER`, `LEDGER_WITHOUT_TABLE`, `MISSING_MIGRATION_LEDGER`, duplicats de relació i claims orfes.

**Límit obligatori:** aquestes 8 proves exerciten lògica PHP real sobre dades retornades per un doble de PDO. **No validen** sintaxi SQL en MySQL, comportament transaccional, migració amb dades, col·lisions reals ni concurrència. Les 15 proves d'integració MySQL de `HistoricalInvoiceLegacyIdentityTest` romanen **NO EXECUTADES**, així com la suite general `run-uc011-tests.php`. Cap GO de preproducció ni producció es dedueix d'aquesta prova.

**Execució independent:** `php sif/tests/run-uc011-preflight-state-tests.php`; no requereix `SIF_ENV=test` perquè només treballa amb PDO simulada i fitxers versionats. La suite `run-uc011-tests.php` sí que requereix test DB destructiva i `SIF_ENV=test`.

## Revisió del 10/10/2026 — evitar omissions silencioses en el backfill

El SQL del *backfill* s'ha reforçat amb dos canvis addicionals respecte del primer tall de #338:
- `FROM fact_rels AS fr LEFT JOIN factura AS f`: una relació històrica amb UUID orfe no desapareix per un `INNER JOIN`; la destinació manté `FOREIGN KEY` i `IDEMPOTENCY_KEY NOT NULL`, de manera que aquesta inconsistència ha de generar error de migració.
- S'ha suprimit `AND fr.SOURCE_ID IS NOT NULL`: una relació històrica amb ID nul tampoc no és descartada. `SOURCE_ID BIGINT NOT NULL` i `CHECK (SOURCE_ID > 0)` obliguen a tractar aquest cas com a error, no com a origen no importat.
- El SQL continua sense `SELECT DISTINCT` ni `INSERT IGNORE`, de manera que els duplicats no han de quedar amagats.

**Prova estàtica executable, amb resultats reals:** nou `sif/tests/run-uc011-sql-contract-tests.php`, sense connexió a BD ni efectes laterals. El SQL reconstruït localment de GitHub té SHA de blob `60f5281411f27442afe8833560b9d01886fac6db`. L'executor PHP validat per `php -l` té SHA `8ad34181b9b091a317223a5cd0d5a2ed8dffa8e1`, idèntic al fitxer nou a GitHub. S'han executat **8/8 comprovacions del contracte SQL amb PASS**: tres `UNIQUE`, `CHECK` positiu, `LEFT JOIN`, cap filtre dels ID nuls, sense `DISTINCT` ni `INSERT IGNORE`.

**Traçabilitat d'aquest canvi:** migració `2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql`; `HistoricalInvoiceLegacyIdentityTest::testMigrationSqlDoesNotHideDuplicateLegacyRows` amplia comprovacions per impedir regressions de `LEFT JOIN` i filtratge; runner pur `run-uc011-sql-contract-tests.php`. No ha estat necessari modificar els endpoints ni els components compartits.

**Aclariment d'abast:** aquests PASS acrediten la correspondència exacta de fitxers i les invariants textuals del SQL, **NO** la semàntica de MySQL 8, una migració aplicada, el *rollback* efectiu o la concurrència de dues connexions. S'han de provar en `sif_test*` amb motor i extensions PHP reals abans d'integrar el codi funcional. Com que el runner general de migracions no aplica automàticament el preflight UC-011, una autorització humana de lot i entorn continua sent obligatòria. **NO-GO PROD i cap desplegament.**

## Continuació 10/10/2026 — gate automàtic del MigrationRunner

**Defecte resolt en la proposta de la PR #338:** el `MigrationRunner::migrate` genèric aplicava el DDL de la UC-011 sense consumir el preflight read-only de cobertura, que fins ara només era invocable com a script separat. Ara `MigrationRunner` introdueix un *hook* restringit exactament al fitxer `2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql`. Abans de `$db->exec($sql)`, consulta `HistoricalInvoiceLegacyCoveragePreflight::inspect($db)` i interromp la migració amb error agregat si `ready_for_schema_migration !== true`. No afegeix hooks a la resta de migracions ni activa producció.

El preflight també compta `historic_invoice_missing_legacy_origin`: factures `HISTORICAL/MIGRACIO` que **no tenen cap** `fact_rels` vàlida amb `SOURCE_TYPE=HISTORIC_WEB_FACTURES`, `RELATION_TYPE=HISTORIC_LINK` i `SOURCE_ID>0`. Sense aquesta comprovació, un backfill que només llegeix `fact_rels` podria considerar-se complet mentre deixa factures històriques sense reclamar. Aquest recompte és bloquejant.

**Nous tests de la proposta:** una prova d'integració a `HistoricalInvoiceLegacyIdentityTest` per a una factura que ha perdut el seu origen (**16 casos MySQL definits**, encara no executats); una novena prova d'estat a `run-uc011-preflight-state-tests.php` (pendent de reexecució després de l'ampliació); i el runner nou `run-uc011-migration-gate-tests.php` amb 4 escenaris sense MySQL: duplicat, factura sense origen, DDL parcial i aplicació permesa en estat net. Aquest últim verifica, amb una PDO simulada, que **no es lliura el SQL UC-011 a `exec()` ni se n'escriu el registre de ledger** en els casos bloquejats. El codi de la prova s'ha versionat, però no hi ha cap resultat executat acreditat d'aquests quatre escenaris encara.

**Impacte transversal explícit:** s'ha modificat `sif/src/Database/MigrationRunner.php`, component compartit. El canvi s'aplica només per coincidència exacta del nom del fitxer SQL UC-011, però requereix regressió del migrador de totes les UC amb la suite MySQL abans de qualsevol merge. El gate previ a UC-011 no fa retroactivament transaccionals les migracions d'altres UC que s'hagin executat abans, ni garanteix recuperació automàtica d'un DDL interromput.

**NO-GO:** no executar cap migració amb dades reals sense còpia, preflight net, procediment de recuperació de DDL parcial, `sif_test*` MySQL8 i evidència de revisió. Cap fitxer `original/`, `codi-drive/`, producció ni `main` ha estat modificat en aquest tall.

## Evidència executada del 10/10/2026 — gate i 21 PASS

S'ha construït una còpia **local i aïllada** de cinc fonts exactes de la branca, verificant `git hash-object` abans d'executar: `MigrationRunner.php` `d896ab8be5ddc173bd3e8696d013a5420e3c763b`, `HistoricalInvoiceLegacyCoveragePreflight.php` `4501cb6a259510c1590e53a44774970542340f3b`, `autoload.php` `90a706911186688d3f4e81cdcd3ef137dddadbd8`, migració SQL `60f5281411f27442afe8833560b9d01886fac6db` i tres executors indicats a continuació.

- `run-uc011-preflight-state-tests.php` — SHA `f5d335031d32aab45ce4ba041e74fabac3bf555b`: **9 PASS / 0 FAIL**, inclosa l'absència d'un origen històric.
- `run-uc011-migration-gate-tests.php` — SHA `50a36b78decf332ebdffc83b12f7661542e73bcf`: **4 PASS / 0 FAIL**. PDO simulat, amb migracions limitades a l'arxiu UC-011 en la còpia local. En tres escenaris el runner no executa el SQL UC-011 ni marca la migració; en un escenari net permet la crida d'execució simulada.
- `run-uc011-sql-contract-tests.php` — SHA `8ad34181b9b091a317223a5cd0d5a2ed8dffa8e1`: **8 PASS / 0 FAIL**, comprovacions estàtiques de `UNIQUE`, `CHECK`, `LEFT JOIN` i absència d'omissions silencioses.
- Tots tres executors i els serveis `MigrationRunner` i `HistoricalInvoiceLegacyCoveragePreflight` han passat `php -l` amb PHP 8.4.24; els blobs s'han contrastat amb els SHAs de GitHub.

**Total sense MySQL: 21 PASS / 0 FAIL.** No hi ha cap base real connectada, ni PDO MySQL, ni proves de transaccions, FK, `INSERT...SELECT` en motor real, concurrència o execució del lot de migracions complet. Les **16 proves MySQL** definides a `HistoricalInvoiceLegacyIdentityTest` continuen pendents, i el migrador genèric compartit requereix regressió de totes les UC.

**Risc addicional de concurrència:** el preflight read-only i el `INSERT...SELECT` no són atòmics respecte a mutacions concurrents de factures històriques. La implantació amb dades reals requereix finestra de manteniment o congelació verificable de les escriptures, inventari d'orígens, còpia/pla de recuperació i prova de concurrència. Els `UNIQUE` impedeixen duplicats persistits, però no substitueixen la coordinació del cut-over. **NO-GO PROD.**
