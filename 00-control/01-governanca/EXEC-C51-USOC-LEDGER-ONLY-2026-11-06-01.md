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
