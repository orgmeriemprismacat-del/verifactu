# Contractes canònics — canvi de curs i conciliació TPV

**Data:** 10/10/2026. **Base d'anàlisi:** `sif/database/migrations/`, `CourseChangeRepository`, `CourseChangeCommandService`, `TpvReconciliationRepository`, `TpvReconciliationService` a `main`. **Estat:** decisió de codi i documentació, NO prova de les dades instal·lades ni execució MySQL en cap host.

## 1. Canvi de curs: no són dos noms equivalents

| Contracte | Finalitat | Camps rellevants | Destí |
| --- | --- | --- | --- |
| Setembre: `course_change_event.UUID_CHANGE` | Fotografia històrica de la decisió de canvi: origen/destí, import original/nou, taxa de gestió, descompte, decisió econòmica/fiscal i resultats en factura/pagament | `UUID_CHANGE`, `UUID_OPERATIONAL_EVENT`, `ORIGINAL_AMOUNT`, `TARGET_AMOUNT`, `MANAGEMENT_FEE`, `DIFFERENCE_AMOUNT`, `ECONOMIC_DECISION`, `FISCAL_DECISION`, `UUID_RESULT_INVOICE`, `UUID_RESULT_PAYMENT` | **Preservar** en `course_change_event_legacy_20260915`, sense reciclar identificadors |
| Octubre: `course_change_event.UUID_EVENT` | Orquestració real de la transició: idempotència, confirmació, fases, moviment econòmic, classificació fiscal, rectificativa i pas acadèmic/Moodle | `UUID_EVENT`, `IDEMPOTENCY_KEY`, `PARENT_UUID_EVENT`, `PREVIEW_FINGERPRINT`, `DECISION_JSON`, `ECONOMIC_ACTION`, `FISCAL_ACTION`, `STATUS` | **Canònic executable** per a UC-006/UC-026/UC-071 |

`CourseChangeRepository` consulta i crea `UUID_EVENT`; `CourseChangeCommandService` el transmet a les taules `course_change_economic_movement`, `course_change_phase_event` i `course_change_fiscal_effect`. La diferència no es resol reanomenant la columna ni copiant files: són dues semàntiques de domini.

**Aplicació a Git:** PR #391 ja aporta `2026_10_04_000034_prepare_course_change_event_legacy.sql` i regressions MySQL. El fitxer és cronològicament anterior a `2026_10_04_000035_add_course_change_orchestration.sql`. Si detecta l'esquema antic de manera inequívoca i no existeix l'arxiu, reanomena la taula antiga i permet crear el model nou. **No reescriure el SQL de setembre**, ni marcar manualment el ledger, ni destruir registres històrics. El rename preserva les FK declarades a MySQL.

**Límit:** una BD amb taula antiga i arxiu preexistent, un DDL parcial o un nom de taula ambigu requereix inventari i diagnòstic abans de reexecutar migracions. L'absència de retorn d'error al pas preparatori no és una autorització de desplegament. Ni l'adaptador de consulta històrica ni el mapatge d'una fila `UUID_CHANGE` a `UUID_EVENT` es pressuposen implementats. Validar consumers històrics abans del cutover.

## 2. Conciliació TPV: la definició de setembre és la base canònica

| Element | Setembre (canònic) | Octubre (`CREATE IF NOT EXISTS`) | Decisió |
| --- | --- | --- | --- |
| `reconciliation_run.ID` | `BIGINT` | `BIGINT UNSIGNED` | Conservar signed; cap canvi destructiu |
| `RECONCILIATION_TYPE` | `VARCHAR(50)` | `VARCHAR(40)` | Conservar 50 |
| `IDEMPOTENCY_KEY` | `VARCHAR(140)` UNIQUE | `VARCHAR(191)` UNIQUE | Conservar 140, com al servei |
| `STARTED_BY` | `VARCHAR(120) NULL` | `VARCHAR(191) NOT NULL` | Conservar nullable i longitud existent |
| `CORRELATION_ID` | `VARCHAR(120)` | `VARCHAR(191)` | Conservar 120 |
| `reconciliation_item.SOURCE_REFERENCE` | `VARCHAR(120)` | `VARCHAR(191)` | Conservar 120 |
| Resolució d'incidències | `RESOLVED_BY`, `RESOLVED_AT` | absents | Conservar traçabilitat històrica |
| FK de cada item | `UUID_RUN`, `UUID_FACTURA`, `UUID_PAYMENT` | només `UUID_RUN` | Conservar **les tres** |
| Índexs | únics de `UUID_RUN`, `IDEMPOTENCY_KEY`, `UUID_ITEM` i índexs base | `INPUT_HASH`, `SOURCE_REFERENCE` addicionals | No forçar nous índexs abans d'un perfil de rendiment i inventari |

**Per a què serveixen?** `reconciliation_run` guarda la importació/conciliació d'un fitxer de TPV, hash d'entrada, actor, correlació, resum i estat idempotent. `reconciliation_item` conserva el resultat diagnòstic per línia/order, diferència i estat/resolució, així com els UUID fiscals relacionats. `TpvReconciliationService` compara `redsys_notifications`, `payment_transaction` i `payment_allocation`; el resultat **no crea factures, cobraments ni reemborsaments**. Un `PENDING` indica feina pendent de reconciliació, no un moviment econòmic nou.

**Canvi implementat:** `MigrationRunner::expectedSchema()` ja no reemplaça les columnes de `reconciliation_run`/`reconciliation_item` amb l'últim CREATE. `MigrationRunner::inspect()` també comprova tipus/nullabilitat crítics, la presència de les tres FK i els índexs únics. Això evita falsos PASS dels entorns que van crear directament la variant d'octubre.

**No s'editen migracions històriques** perquè el ledger en conserva el nom i SHA-256. No s'afegeix cap ALTER automàtic a bases reals desconegudes. Si es detecta la variant octubre, s'ha de construir una migració additiva per al seu esquema real i verificar-la amb dades, FKs i índexs; no fer DROP/CREATE.

## 3. Validació, proves i entorns

- **PAY:** `sif_dev`, `sif_test`, `sif_pre`, `factures` (PROD). Només `sif_test` aïllada pot admetre regressions destructives, sota guard `TestDatabase`. No reexecutar-les en DEV/PRE/PROD.
- **Code checks:** `MigrationInfrastructureTest` comprova l'esquema canònic i simula absència de la FK de factura en una BD controlada. Les 8 regressions de #391 comproven bootstrap, reexecució, historials, migració interrompuda i ledger alterat.
- **Prova real pendent:** executar els tests sobre el commit final a MySQL 8.0 i 8.4; contrastar `information_schema` i `sif_schema_migration` a cada host; prova de restauració; GO/NO-GO separat.
- **Fonts de només lectura:** [gate de col·lisions](../../sif/database/diagnostics/2026_10_10_schema_collision_gate_readonly.sql) i [procediment per phpMyAdmin](PROCEDIMENT-INVENTARI-FISIC-I-MIGRACIONS-2026-10-10.md).
- **WEB/INTRANET:** el contracte físic de les sis bases `web_dev`, `web_pre`, `gestio`, `intra_dev`, `intra_pre`, `intranet_prisma` només es podrà reconciliar quan hi hagi un export SQL **només estructura** (taules, columnes, índexs, FK, triggers i vistes; sense INSERT, dades personals ni secrets). No s'inventen migracions a partir de les fitxes.

**Criteri final:** un nom de BD conegut no és prova de desplegament. Una migració a Git no és una migració aplicada. No executar reparacions sobre producció fins a verificar la base física i la restauració.
