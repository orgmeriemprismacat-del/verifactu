# C51 · Reconciliació exclusiva del ledger de la migració USOC #1 — proposta d'execució pendent

**Data:** 06/11/2026, Europe/Madrid. **Estat:** CODI PREPARAT I TESTS PURS SUPERATS; **NO EXECUTAT** a MySQL; **NO-GO** sense prova en clon i permís específic.  
**PR:** #1606 (draft, branca `fix/c51-prefix90-dev-dashboard-1604`) · **Issue:** #1604.  
**Decisió prèvia:** `DEC-MIGRACIO-SIF-DEV-USOC-CHECK-2026-11-06-01` cobreix la substitució del CHECK, **no converteix automàticament una adopció de ledger en una migració històrica executada per MigrationRunner**.

## Fet físic actual observat

A `sif_dev` (servidor UUID `3d870c36-e324-11e4-9158-002590e1d9aa`), el resultat actual de phpMyAdmin confirma:
- `usoc_lifecycle_execution.chk_usoc_lifecycle_operation`: **ENFORCED YES** i `OPERATION IN ('CANCELLATION','COURSE_CHANGE')` (estat final esperat).
- `chk_usoc_lifecycle_state`: **ENFORCED YES**, sense variació.
- Primera migració successora `2026_10_02_000033_allow_usoc_course_change_execution.sql`: **0 registres al ledger**.
- Files `usoc_lifecycle_execution`: **0**.
- El pla canònic de lectura `sif-dev-prefix90-review-v8.json` prepara la primera entrada com `DO 0`, `already_registered=false`, amb **53 CHECKs qualificats**, 90 migracions seleccionades pendents i 1 fora del lot; `application_allowed=false`.
- L'origen del canvi físic entre la consulta anterior i la v8 **NO ESTÀ ACREDITAT**. No atribuir-lo al cron v8 ni inventar-ne l'autor, la data o l'origen.

## Principi d'execució

No executar la primera sentència SQL una altra vegada: el CHECK final existeix. No executar `prefix90 --execute`: intentaria processar les 90 migracions. No inserir manualment el ledger via phpMyAdmin.

El codi nou **`MigrationRunner::planUsocStep1LedgerOnly()`** crida el planificador canònic original de 90, n'examina 58 migracions registrades i la primera pendent, i només emet un **candidat de reconciliació de lectura**. L'objecte `SifUsocStep1LedgerReconciliation` exigeix:
- `sif_dev` i UUID exactes, pla SHA pinat, 58 productors originals i primer successor SHA exacte;
- 90 seleccionades encara pendents i primera `already_registered=false`, amb SQL preparat literal `DO 0`;
- coincidència completa dels 53 CHECK, inclosos els dos d'USOC, i de la sessió segura;
- SHA de **tot el pla de 90**, incloent-ne les 90 decisions de recuperació, per bloquejar qualsevol deriva física.

La nova via **`MigrationRunner::reconcileUsocStep1LedgerOnly()`** només pot arribar a l'únic `INSERT` canònic `(MIGRATION_FILE,SHA256)` després d'un **nou permís privat amb estat `APPROVED`** i evidència explícita de:
1. restauració de còpia actual en clon i hash de l'informe;
2. prova en clon MySQL 8.0.40 i hash de l'informe;
3. investigació de procedència: explicar documentalment si es coneix o no l'origen del CHECK final i acceptar explícitament la reconciliació, sense afirmar que la migració SQL fou executada canònicament;
4. aprovació atribuïda i específica `LEDGER_ONLY_EXACT_USOC_SOURCE1_NO_DDL_NO_OTHER_MIGRATIONS`, finestra amb escriptors aturats i confirmació dedicada.

A l'execució aprovada, `MigrationRunner` adquireix el bloqueig habitual `sif:schema-migrate:...`, repeteix l'inspector complet abans i dins d'una transacció InnoDB, fa **un únic INSERT al ledger**, valida els 59 registres esperats (58+1), la posició de la seqüència i el postflight CHECK exacte, i fa `COMMIT` o `ROLLBACK` del registre. **Cap DDL ni DML de negoci**. La resta de 89 migracions seleccionades i la #91 queden pendents.

Una sessió `GET_LOCK()` no s'allibera amb `COMMIT`, però només protegeix migradors que col·laboren. No és prova d'aturada dels escriptors d'aplicació. Vegeu https://dev.mysql.com/doc/refman/8.0/en/locking-functions.html i https://dev.mysql.com/doc/refman/8.0/en/commit.html.

## Estat real de validació (no embellir)

**PASS local sense MySQL:** `php -l` dels dos fitxers de codi i del test; `php sif/tests/run-c51-usoc-step1-ledger-only-no-db.php`; `php sif/tests/run-c51-usoc-predecessor-no-db.php`; inspecció del JSON real v8 per la política; 0 escriptures simulades amb permís pendent o confirmació incorrecta. Casos negatius: origen58 incorrecte, SHA de source1 incorrecte, estat 53 CHECK incorrecte, altres migracions al ledger, destí canviat, estat de lectura fals, permís alterat, aprovació o evidència insuficients.

**NO PROVAT:** E2E en MySQL 8.0.40 aïllat, restauració de còpia, execució transaccional real ni auditoria de procedència de l'ALTER preexistent. **Cap merge**, cap desplegament a PAY-DEV i cap mutació del ledger sota aquesta nova via.

## Properes accions tancades

1. Revisar la PR #1606 i aquest contracte d'adopció, incloent-hi l'absència de procedència demostrada.
2. Provar una còpia de `sif_dev` restaurada en MySQL 8.0.40 realment aïllat. Cal adaptar el target de prova a un UUID de clon sense reduir la verificació estricta del destí real.
3. Generar un **nou pla privat** des del codi actual (la v8 vincula un SHA d'implementació anterior; no és un permís vàlid per a la nova ruta).
4. Només si la prova de clon i còpia són acreditades, obtenir aprovació i executar **únicament** `reconcileUsocStep1LedgerOnly`. Ni el SELECT de l'usuària ni `continua doncs` són un permís `APPROVED` d'aquest nou registre.
5. Verificar el ledger 58→59 i repetir el preflight canònic per al lot restant **sense executar-lo**. La migració #91 queda fora del prefix.

**No utilitzar els fitxers PHP de cron v8 per escriure al ledger.** Són diagnosi de lectura i aquesta ruta nova encara no té paquet d'execució qualificat.

## Resultat físic PAY-DEV v9 — 06/11/2026, 20:07 UTC

El cron **de només lectura** `c51-usoc-ledger-v9-readonly.php` ha finalitzat amb `READONLY_USOC_LEDGER_CANDIDATE_PREPARED`, `phase=COMPLETE` i `errors=[]`, segons els dos informes aportats per l'operadora. S'ha comprovat el SHA256 del fitxer `c51-usoc-ledger-v9-candidate.json`: `0723e0f273b911b95ee054e698625b10cf1409f4b5a72b8f1438a1116644cc28`, idèntic al retornat pel cron (SHA de bytes JSON amb format, no el digest semàntic intern de permís).

- Destí: `sif_dev` UUID `3d870c36-e324-11e4-9158-002590e1d9aa`, `target_verified=true`.
- Staging base v8 immutable: 1.262 fonts verificades, 2 membres nous SHA verificats, 1.263 fonts al staging v9 separat i 149 SQL intactes.
- Candidat: `observed_source1_sql=DO 0`, `ledger_record_already_present=false`, `check_count=53`, `other_selected90_migrations_to_execute=89`.
- Binding nou de lectura prefix90: `c17466544731b40aa55e8aa75aa52a6bfec2b639e14f02cd5f8842aafb340fae`; hash del review complet: `2dfe61652e43ab74668d772916aaf1442d58d0b7b5c6d849beb8a2fa5453c3f7`.
- Estat de permís: `PENDING_EXPLICIT_APPROVAL`; `execution_authorized=false`, `provenance_of_preexisting_check=NOT_ESTABLISHED`.
- **Zero DDL, zero DML, zero migracions, zero seeds i ledger intacte.** Aquesta prova no serveix d'evidència de còpia de seguretat/restauració ni de clon MySQL 8.0.40.

**Decisió operativa:** preflight USOC **SUPERAT**, execució de registre **PENDENT**. El següent pas segur és acreditar una còpia actual restaurable i provar l'únic INSERT canònic en clon aïllat, sense necessitat de transmetre les dades fiscals pel xat. El permís PENDING no s'ha de transformar en APPROVED per deducció. No executar el lot prefix90.

## Confirmació posterior de còpia actual (06/11/2026)

La responsable del projecte ha respost **«sí»** a la pregunta concreta sobre si disposa d'una **còpia de seguretat actual de `sif_dev`, feta després dels canvis del dia, que es pugui restaurar**. Aquesta és una **declaració de l'operadora**, no un comprovant tècnic; la còpia no s'ha transferit, i no es requereix que s'enviïn dades fiscals pel xat.

**Estat de la prova:** còpia declarada **DISPONIBLE**, restauració efectiva **NO ACREDITADA**, prova de la via `ledger-only` en clon aïllat MySQL 8.0.40 **NO EXECUTADA**, nota de procedència de l'ALTER preexistent **INCERTA**. El permís de `SifUsocStep1LedgerReconciliation` encara exigeix hashes de proves de restauració i de clon, no simplement una afirmació de disponibilitat. No convertir automàticament la confirmació de còpia en aprovació de registre SQL.

## Opció operativa posterior: còpia actual, sense base de dades nova

**Instrucció explícita de la responsable (06/11/2026):** «no vull estar fent mes base de dades per realitzar una migracio. si us plau. continua fent simplement migracio». Ja havia confirmat «sí» a l'existència de la còpia de seguretat actual de `sif_dev` després dels canvis del dia.

Per a **l'únic INSERT de reconciliació del ledger d'USOC #1**, s'accepta procedir sota aquesta decisió operativa específica **sense un clon**, assumint que el backup és una declaració de l'operadora i **no una restauració provada**. L'origen de l'ALTER del CHECK ja finalitzat es conserva com a **desconegut**. Aquesta opció no és aplicable automàticament a la resta de 89 migracions amb DDL ni a la migració #91.

La política `SifUsocStep1LedgerReconciliation` ara obliga un permís delimitat, vinculat al SHA del candidat nou i als literals d'auditoria:
- `CURRENT_SIF_DEV_BACKUP_CONFIRMED_BY_OPERATOR_AFTER_2026_11_06_CHANGES`;
- `OPERATOR_DECLINES_NEW_MYSQL_DATABASE_FOR_LEDGER_ONLY_RECONCILIATION`;
- `physical_change_origin_note` obligatori;
- `scope_statement=LEDGER_ONLY_EXACT_USOC_SOURCE1_NO_DDL_NO_OTHER_MIGRATIONS`.

**Eina real d'una sola invocació:** `c51-usoc-ledger-v10-apply.php` en paquet de conversa `c51-usoc-ledger-v10-comvive.zip`, SHA256 `41d2989dcaf2cfcd13c89ee178a986519cb19bb3bd770436b55cfdc42198267e`. Sobre la còpia de staging v9 verifica 1.263 fonts i els 149 SQL, aplica overlay de dos PHP del commit obert de #1606, genera staging v10 separat, fa un preflight complet de 90, construeix el permís específic basat en la directriu de l'operadora i crida exclusivament `MigrationRunner::reconcileUsocStep1LedgerOnly()`.

L'únic SQL persistent previst és **un INSERT de `(MIGRATION_FILE,SHA256)`** a `sif_dev.sif_schema_migration` sota `GET_LOCK`, amb pre/postflight i transacció InnoDB. **0 DDL, 0 DML de negoci, 0 seeds i 0 execucions de les altres 89 migracions.** Si no coincideix el destí, les fonts, la clàusula final, el ledger o el review vinculant, es bloqueja. El resultat espera 59 entrades (58+1).

Tests locals passats: tres PHP `-l`, tests purs de política i permisos (inclosos rebutjos de permisos modificats), CRC ZIP extern i de l'overlay, hash de les 1.263 fonts del staging v9, i smoke del cron fins al bloqueig esperat `ZipArchive` absent al model local (abans de MySQL). La infraestructura local no té `pdo_mysql` ni `ZipArchive`; **no es declara prova E2E real** i l'execució a Comvive encara no està reportada.

**No inferir aplicació:** aquesta secció documenta una via executable i l'autorització d'abast; no afirma que hagi finalitzat la reconciliació ni autoritza migracions addicionals. La tasca s'ha d'executar una única vegada per l'operadora a Comvive i comprovar-ne el rebut.

## Resultat real PAY-DEV v10 — 06/11/2026, 20:50:01 UTC

La responsable ha executat el PHP v10 des de Comvive i ha adjuntat `c51-usoc-ledger-v10-result.php`. L'informe del servidor acredita:

- `status=USOC_ONE_LEDGER_ENTRY_APPLIED_AND_VERIFIED`, `phase=COMPLETE`, `errors=[]`.
- Destí `sif_dev`, UUID `3d870c36-e324-11e4-9158-002590e1d9aa`, verificació correcta.
- `ledger_total_after=59`, `ledger_inserted=true`, `canonical_migration_rows_reconciled=1`.
- L'única nova entrada és `2026_10_02_000033_allow_usoc_course_change_execution.sql`, amb font SHA canònica i postflight verificat.
- `mysql_ddl_executed=0`, `mysql_dml_executed=1` (INSERT de ledger), `migrations_executed=0` (cap DDL de fitxer), `other_migrations_executed=0`, `seeds_executed=0`.
- `remaining_selected_count=89` i `remaining_unselected_count=1`. El permís `APPROVED_FOR_USOC_ONE_LEDGER_ROW_ONLY` **no** és reutilitzable per les altres migracions.
- Limitacions conservades: `backup_available_operator_attested=true`, `backup_restore_test_performed_by_script=false`, `check_change_origin_established=false`.

**Estat:** reconciliació USOC #1 **EXECUTADA I VERIFICADA SEGONS REBUT DEL SERVIDOR**. Queden pendents les primeres 13 migracions del sublot original 14, altres 76 del prefix90 i l'última #91 per separat. La primera no s'ha de reexecutar ni introduir manualment de nou al registre.

**Continuació:** generar un preflight fresc del prefix canònic **limit=14** sobre el mateix `sif_dev`, amb la primera ja registrada i les 13 següents pendents, sense executar DDL en la revisió. Després d'inspeccionar-lo, preparar un comandament de migració acotat que reutilitzi `MigrationRunner` i la seva vinculació al pla; no iniciar les altres 76 ni el pas91 en aquell sublot. Cap nova BD requerida per aquest preflight.
