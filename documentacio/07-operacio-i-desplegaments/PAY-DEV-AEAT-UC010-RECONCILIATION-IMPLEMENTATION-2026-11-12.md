# PAY-DEV AEAT / UC010 — candidata de reparació, no executar ara

**Data:** 12/11/2026. **Decisió:** EXEC-AEAT-UC010-NULL-HASH-RECONCILIATION-2026-11-12-02.

## Què està comprovat

V3 14:51 UTC: 145 SQL d'origen; 60 al registre amb hash correcte, 85 absents, 1 seed sense registre, cap taula o columna absent segons MigrationRunner; 2 registres fiscals amb singleton consistent. No està auditada tota la cadena. 16 triggers UC010 esperats però 0 visibles. El resultat UC010 16:05 UTC verifica 0 versions, declaracions i activacions; 1 singleton LOCK_VERSION=0 punter NULL; 0 incidències de precondicions, 6 FKs. Metadades: 192 CHECK ENFORCED, 169 InnoDB. La presència no prova execució de les 85.

## Canvis de la PR

- 2026_11_12_000001_uc010_reject_null_payload_hash.sql: només dos triggers BEFORE INSERT, cos igual al rellotge autoritatiu anterior excepte IS NULL explícit abans del NOT REGEXP del payload hash. Exigeix 16 triggers canònics previs.
- Uc010MigrationSafetyGuard: nou cas fail-closed, rebutja un conjunt parcial i un replay quan el nou predicat ja està instal·lat.
- 2026_11_12_000002_uc090_reviewer_action_capacity.sql: correció de 30 a mínim 40 per ACTION_CODE, sense reduir amplades superiors. La columna de DEV ja és VARCHAR(40), per tant s'espera DO 0.
- Dos tests de fonts offline: validen forma exacta i absència d'altres escriptures directes. No substitueixen MySQL8.

## Per què NO aplicar a sif_dev avui

El MigrationRunner recorre totes les SQL no registrades abans d'arribar a les noves. L'informe V3 ha trobat 13 reexecutions no segures i altres efectes condicionals/dinàmics; un intent pot fer DDL parcial amb commit implícit. Falten 85 registres del ledger de migracions i 1 seed; mai fer INSERT de SHA com si fossin executats ni obrir SCHEMA_AUDIT sense contracte acreditat.

**Matriu inventariada:** [85 migracions no registrades segons el V3 de 14:51 UTC](PAY-DEV-AEAT-MIGRATION-DRIFT-V3-85-FILES-2026-11-12.csv). Conté nom, operacions detectades, objectes presents, 13 conflictes de replay, 2 SQL dinàmics, pròxima verificació i NO_EVIDENCE per a l'execució completa. És una fotografia de lectura: no s'ha d'emprar com a ordre de migració ni com a consentiment per omplir el ledger. Inclou només les 85 pendents del catàleg anterior de 145, no les dues SQL noves de la candidata.

La matriu de conciliació per cadascuna de les 85 exigeix: fitxer SHA256 desplegat, verificació de DDL/índex/constraints/triggers i dades, prova de backfill si existeix, classificació (absent, parcial, equivalent observat no executat, executat amb prova), acció selectiva additiva i postflight. Una coincidència física no s'inscriu com a execució històrica.

## V4: consulta de metadades de només lectura (complement de V3)

Fitxer: [2026_11_12_aeat_migration_reconciliation_v4_readonly.sql](../../sif/database/diagnostics/2026_11_12_aeat_migration_reconciliation_v4_readonly.sql). **No és una migració** i no pertany a `database/migrations`. L'execució no escriu a BD ni desbloca cap gate; està preparada perquè qui tingui accés a phpMyAdmin pugui seleccionar explícitament `sif_dev` i executar el text com a consulta, no com a importació/restauració.

Consta de quatre `SELECT` superiors separats: (1) identificador de la BD/versió MySQL i comprovació `TARGET_OK`; (2) estat de registre de les **85 fonts pendents V3**, sense omplir ni recalcular el ledger; (3) **129 observacions d'objectes** (82 referències de taules, 26 referències de columnes detectades al V3, 19 índexs/restriccions seleccionats i dues comprovacions d'amplada UC087/UC090; poden repetir-se objectes entre fitxers); (4) 16 noms de triggers UC010, amb metadades i resum del predicat NULL dels dos `BEFORE INSERT`.

**Límit probatori:** `PRESENT_ONLY`, una amplada adient, un nom de constraint, un digest de trigger o `LEDGER_EXISTS` no demostren equivalència completa, ordre d'execució, backfill, permisos efectius, comportament de mutació ni execució històrica. Les tres migracions V3 amb efectes de dades continuen necessitant comprovació separada. Cal comparar les definicions observades amb les SQL originals i el resultat de l'inspector V3, i registrar data, esquema, actor i discrepàncies sense copiar dades fiscals personals.

**Procediment:** executar a phpMyAdmin les quatre consultes sobre `sif_dev` amb un compte de lectura, conservar/exportar els resultats privadament i tornar-los a conciliar amb el V3 de 14:51 UTC. Si la primera consulta no torna `TARGET_OK`, no usar l'informe. No executar aquesta font com a script de migració, no inserir els 85 SHA i no activar l'AEAT. **Sintaxi SQL no validada encara en MySQL 8 executable**; el diagnòstic és una candidata de lectura.

## V4 real rebut i V5 preparada (12/11/2026)

Els quatre resultats de la consulta V4 executada a `sif_dev` (MySQL 8.0.40, 18:48:06 UTC) consten a [l'informe de resultats V4](PAY-DEV-AEAT-MIGRATION-V4-RESULTS-2026-11-12.md): 85/85 SQL continuen sense registre, 129/129 observacions físiques són `PRESENT_ONLY`, 16/16 triggers UC010 `NOT_VISIBLE`, `commercial_operation_party.NIF_CIF=VARCHAR(20)` (UC087 pendent) i `ACTION_CODE=VARCHAR(40)` (amplada UC090 ja satisfeta). El text copiat de phpMyAdmin trunca algunes expressions CHECK; no s'ha acreditat equivalència completa.

**Propera lectura acotada:** [V5 UC010/UC087 (4 SELECT, sense escriptures)](../../sif/database/diagnostics/2026_11_12_aeat_uc010_uc087_v5_readonly.sql). Recull `CURRENT_USER()`, recompte de triggers visibles, banderes binlog, metadades de capacitat, agregats sense dades personals i precondicions UC010/seed. No substituirà la comprovació amb actor privilegiat ni les proves en BD aïllada. **No és autorització de DDL ni de fusió.**

## V5 real rebut — evidència favorable per UC087, bloqueig UC010 intacte

[Informe complet V5](PAY-DEV-AEAT-MIGRATION-V5-RESULTS-2026-11-12.md), observació 12/11/2026 19:11:57 UTC. `sif_dev` MySQL 8.0.40: `CURRENT_USER()=sif_env_dev@localhost`, `log_bin=1`, `log_bin_trust_function_creators=0`, 0 triggers visibles a tot l'esquema i 0/16 UC010. V5 no és una prova de privilegis: comprovar `SHOW GRANTS FOR CURRENT_USER()` per establir visibilitat real.

`commercial_operation_party.NIF_CIF` continua `VARCHAR(20)`, però les metadades són compatibles amb la migració UC087. Dades agregades: **118.489** files, **118.435** amb identificador, **54** `NULL`, longitud màxima **10**, **0** valors per sobre de 20. No es crearà cap clon; cal revisió de locking, còpia restaurable i acceptació explícita de les limitacions de prova abans de cap DDL. En MySQL8 `VARCHAR(20)` a `VARCHAR(30)` amb `utf8mb4` pot admetre `ALGORITHM=INPLACE, LOCK=NONE`; la candidata UC087 actual no imposa explícitament aquests límits. No canviar el SQL històric ni executar-lo sobre DEV ara.

UC090 `ACTION_CODE VARCHAR(40) NOT NULL` satisfà l'amplada. Ledger encara **60** registres migració i **0** seed; UC010 **0** versions/declaracions/activacions, singleton ID1 inicial i coherent. El fet que hi hagi cadena fiscal preexistent impedeix equiparar estat UC010 buit amb seed fiscal inicial.

**Decisió:** NO-GO migracions massives, DDL, seed, triggers, root i AEAT fins que la prova aïllada i la conciliació estiguin aprovades.

## Grant actual verificat: 16 triggers UC010 absents

Després de la V5, `SHOW GRANTS FOR CURRENT_USER()` amb `sif_env_dev@localhost` confirma `GRANT ALL PRIVILEGES ON sif_dev.*`. Com que això inclou `TRIGGER`, la lectura `information_schema.TRIGGERS=0` **acredita absència física dels 16 triggers UC010 a DEV**, no una falta de visibilitat. No acredita per què no hi són ni qui els va ometre.

L'actor **no** disposa de `SUPER` global a través d'aquest grant; amb `log_bin=1` i `log_bin_trust_function_creators=0` cal provar l'autorització de creació amb administrador i `DEFINER` persistent de mínims permisos. No assignar `root` com a `DEFINER` ni elevar el runtime.

Vegeu el [manifest dels 16 triggers UC010, origen de les definicions i ordre d'instal·lació per provar en fixture](PAY-DEV-UC010-TRIGGER-RECOVERY-MANIFEST-2026-11-12.md). Existeix un parell `BEFORE INSERT` a `sif_version_activation` l'ordre del qual és rellevant: `validate_insert` abans de `validate_chain`. **No executar els 16 directament a DEV ni registrar les migracions històriques per equivalència.** El bloqueig `SCHEMA_AUDIT` es manté independentment d'aquest diagnòstic.

## Restricció vigent: no crear més bases de dades de proves

La responsable ha descartat crear cap base de dades addicional, incloses fixtures `sif_test_uc010_*` i clons de `sif_dev`. Aquesta decisió **substitueix** les propostes anteriors del present document que demanen `MySQL8 aïllat` o `clon`, i no autoritza a utilitzar `sif_pre` com a substitut. No tocar el guard de `run-uc010-null-hash-mysql8.php` ni executar-lo apuntant-lo a `sif_dev`: les proves mutacionals d'aquell script resten pendents.

El camí acceptat és preparar offline definicions i proves estàtiques, continuar la conciliació de lectura a `sif_dev`, i portar a revisió un **paquet d'aplicació controlada** per a DEV amb còpia restaurable, comprovacions de permisos/DEFINER, control d'escriptors, pre/postflight i autorització separada per a cada DDL. La instal·lació de triggers i la migració UC087 són futures decisions de risc i **no s'executen en aquesta PR**. Les proves no realitzades es consignaran com a mancances, sense donar-les per superades.

[Manifest de recuperació UC010 actualitzat](PAY-DEV-UC010-TRIGGER-RECOVERY-MANIFEST-2026-11-12.md).

## Mandat posterior: facilitar el worker AEAT TEST sense noves BD (12/11/2026)

El mandat explícit posterior substitueix la restricció preparatòria de **no editar el worker**: la responsable demana que pugui funcionar a DEV sense crear més bases de proves, sempre que no es perdin les comprovacions fiscals.

S'ha creat una via **optativa, estrictament limitada a `sif_dev` + AEAT TEST**, amb `SIF_AEAT_DEV_KNOWN_DRIFT_TEST_ENABLED=1` i un gate operacional nou. No elimina ni modifica `MigrationRunner::inspect()` ni el seu resultat de drift; no autoritza producció, PRE ni enregistrar les 85 migracions o seed sense execució acreditada.

Vegeu el [runbook del worker AEAT TEST amb discrepància coneguda](PAY-DEV-AEAT-WORKER-KNOWN-DRIFT-TEST-2026-11-12.md) i la decisió [EXEC-AEAT-DEV-KNOWN-DRIFT-TEST-2026-11-12-03](../../00-control/01-governanca/EXEC-AEAT-DEV-KNOWN-DRIFT-TEST-2026-11-12-03.md). **El codi encara no està desplegat ni provat contra Comvive i el flag queda OFF.** Les referències històriques d'aquest document a "worker intacte" són vàlides per a la fase inicial, no per al nou abast de la PR.

## Decisió successora: inspector propi AEAT, sense consulta del ledger a DEV

La responsable ha optat per la separació d'arquitectura: **no modificar `MigrationRunner::inspect()` per fer-lo menys estricte** i **no mantenir una whitelist de 87 fitxers**. L'AEAT TEST a DEV utilitza ara `AeatOperationalReadinessInspector`, que no consulta les taules de migracions i només valida el contracte físic de factura/cua/intents i la cadena fiscal íntegra amb transacció de lectura. La política antiga de `SIF_AEAT_DEV_KNOWN_DRIFT_TEST_ENABLED` i la seva classe de gate queden retirades de la branca abans de desplegar.

**PRE/PROD** mantenen temporalment un segon control de migracions estricte. El codi encara està en PR Draft, no desplegat; els informes V3/V4/V5 i la conciliació de les 85 SQL continuen igualment pendents i són necessaris per documentar el SIF, **però no per processar una factura AEAT TEST a DEV si l'inspector operatiu passa**. Segueix prohibit fer un registre retrospectiu del seed/migracions o executar-les massivament.

Runbook vigent: [PAY-DEV-AEAT-OPERATIONAL-READINESS-2026-11-12.md](PAY-DEV-AEAT-OPERATIONAL-READINESS-2026-11-12.md). Decisió: [EXEC-AEAT-OPERATIONAL-READINESS-2026-11-12-04](../../00-control/01-governanca/EXEC-AEAT-OPERATIONAL-READINESS-2026-11-12-04.md). Les propostes intermèdies de "via de drift conegut" i la prohibició inicial de canviar el worker s'han superat explícitament.

## Seqüència tècnica per preparar l'operació

1. Conservar còpia restaurable de sif_dev i evidència V3/consulta de metadades. Mai reconstruir la cadena ni tocar les factures A2026/002925 i A2026/002926.
2. Resoldre l'origen i els efectes de cadascuna de les 85 SQL. La migració UC087 comercial_operation_party.NIF_CIF de 20 a mínim 30 és candidata de reexecució real; comprovar metadades i integritat abans. Les 192 CHECK, 169 motors i les 6 FKs UC010 ja concorden.
3. Executar el seed canònic de forma serialitzada, comparant LAST_FISCAL_ORDER/LAST_HASH i registres abans/després, i registrar SHA256 només després d'execució real. NO emprar run-migrations.php només per seed perquè executaria primer les 85.
4. Instal·lar els 16 triggers uc010 en seqüència versionada i amb pre/post. El compte sif_env_dev té ALL sobre sif_dev però log_bin=1/trust_function_creators=0 i no consta SUPER global. La identitat privilegiada i el DEFINER de mínims permisos requereixen decisió administrativa, sense deixar root com a DEFINER permanent.
5. Només després executar la correcció dels 2 triggers, la migració UC090 (idempotent sobre el VARCHAR(40) de DEV) i els tests de comportament en MySQL8 aïllat.
6. Repetir V3/preflight amb noms i SHA actuals, comparar triggers, guardes i cadena, i exigir 0 fallades abans d'invocar el worker AEAT TEST. No activar remissions ni SMTP en aquesta fase.

## Proves

Comprovacions sense BD:

    php sif/tests/run-uc010-null-hash-repair-offline.php
    php sif/tests/run-uc090-action-width-repair-offline.php
    php sif/tests/run-aeat-migration-v4-probe-offline.php

Test d'integració preparat a sif/tests/run-uc010-null-hash-mysql8.php: s'executa NOMÉS sobre una BD local descartable amb nom sif_test_uc010_* i SIF_ENV=test, amb DSN de loopback, credencial pròpia i schema/triggers ja instal·lats. No crea ni esborra taules, conserva les proves dins d'una transacció i sempre fa ROLLBACK. Rebutja per codi les connexions a sif_dev, PRE i PROD. Exemple (substitueix el nom de fixture i proporciona les credencials fora del repositori):

    SIF_ENV=test UC010_TEST_DSN='mysql:host=127.0.0.1;dbname=sif_test_uc010_fixture;charset=utf8mb4' UC010_TEST_USER='fixture-user' UC010_TEST_PASSWORD='<secret-privat>' php sif/tests/run-uc010-null-hash-mysql8.php

Valida la versió DRAFT/hash vàlid, NULL i malformat, la declaració APPROVED/hash vàlid, NULL i malformat, les transicions il·lícites i l'append-only, i els tres recomptes després del ROLLBACK. Un altre test pendent ha de cobrir interrupcions del DDL i l'ordre global dels 16 triggers. Per UC090 provar VARCHAR(30), 40 i 64, comprovant definicions i que cap valor no es trunca. No executar en un MySQL de Comvive ni sobre sif_dev.

**No hi ha prova MySQL8 ni permisos root executats en aquesta PR.** No canviar preflight-aeat-worker.php, run-aeat-worker.php ni MigrationRunner::inspect.
