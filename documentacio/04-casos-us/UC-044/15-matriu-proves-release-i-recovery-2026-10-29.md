# UC-044 — Matriu de proves, criteris d'acceptació i comprovacions de release (29/10/2026)

> Documentació de control, **no una execució de proves**. Tall `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`; PR documental #1412. Reutilitza [proves versionades](../../05-proves-i-evidencies/UC-044/), [contracte API](14-contracte-api-seguretat-2026-10-29.md), [dossier 11](11-autoritzacio-fusio-main-2026-10-26.md). **Prohibit executar SQL/DDL i activar flags amb aquesta checklist sense autorització de desplegament.**

## 1. Què és una evidència i què no ho és

La [PR #1329](https://github.com/orgmeriemprismacat-del/verifactu/pull/1329) registra **108 PASS PHP focal, 10 PASS UI amb dobles i 20 PASS MySQL/HTTP local** (138), més **12 PASS del carregador**. Compara `main@cf062bcf0` amb una candidata UC044 instrumentada i deixa **383 FAIL en ambdós arbres**, sense nous FAIL en la candidata. La comparació és **d'aquell tall**, no reexecució de `main@6a92f061ab17`, ni pass complet de GitHub Actions. [Manifest de comparació](../../05-proves-i-evidencies/UC-044/2026-10-26-merge-main/comparison.json), [reconciliació final](../../05-proves-i-evidencies/UC-044/2026-10-26-merge-main/latest-main-reconciliation.json).

La prova MySQL de `sif/tests/run-uc044-mysql.php` **només admet contenidor efímer amb esquemes nous** (`--disposable-container`) i rebutja un esquema existent. No és un script contra el hosting.

## 2. Matriu d'acceptació funcional i tècnica

| ID | Escenari / oracle d'acceptació | Escriptura admissible | Test existent | Estat i evidència |
|---|---|---|---|---|
| T01 | Consulta de factura, relacions directes/resoltes, línies, matrícules i links; NULL visible | Cap | `run-uc044-fact-rels-no-db.php`, `run-uc044-maintenance-no-db.php` | PASS locals segons #1329; hosting pendent |
| T02 | Operador només lector: consulta/historial sí, confirmació no | Cap | `intranet/tests/uc044-access.php`, `run-uc044-entry-gates-no-db.php` | PASS locals; ACL real pendent |
| T03 | CSRF absent/caducat, Same Origin i HMAC incorrecte: denegació | Cap | `uc044-access.php`, `run-uc044-mysql.php` | PASS locals; hosts reals pendents |
| T04 | `MARK_REVIEW` sobre vincle existent; preserva grup i document | Només `SYNC_STATE` i rebut/audit | `run-uc044-maintenance-no-db.php`, `run-uc044-mysql.php` | PASS locals; hosting pendent |
| T05 | `VERIFY_LINK` amb tipus, fonts, línia si n'hi ha i scope congruents | Només estat, rebut i auditories | `run-uc044-policy-smoke-no-db.php`, `run-uc044-mysql.php` | PASS locals; hosting pendent |
| T06 | `REPAIR_GROUP` justificat per SIF/WEB; no duplica parell document-grup | Només grup/estat, rebut/audit | `run-uc044-maintenance-no-db.php`, `run-uc044-mysql.php` | PASS locals; hosting pendent |
| T07 | Grup SIF NULL+conegut mateix SOURCE_ID en ambdós ordres | Cap; `REVIEW_REQUIRED` | `WebSifInvoiceBridgePlannerTest.php`, `WebInvoiceRelationWriterNoDbTest.php`, `run-uc044-mysql.php` | Correcció #1293 a main; PASS locals |
| T08 | Rectificativa: origen resolt no equival a relació pròpia R; sense prova, denegació | Cap | `run-uc044-maintenance-no-db.php`, `run-uc044-fact-rels-no-db.php` | Codi/test versionats, execució local acreditada a #1329 |
| T09 | Històric `MIGRACIO`/`NO_VERIFACTU` no es fa `VERIFIED` artificialment | Com a molt `MARK_REVIEW` | `run-uc044-maintenance-no-db.php` | PASS local; compatibilitat migració real pendent |
| T10 | Reintent idèntic: mateix UUID_ITEM/UUID_RUN i un sol rebut | Cap segona mutació | `run-uc044-maintenance-no-db.php`, `run-uc044-mysql.php` | PASS locals; HTTP real hosting pendent |
| T11 | Mateixa clau, payload distint: conflicte sense modificació | Cap | `run-uc044-maintenance-no-db.php`, `run-uc044-mysql.php` | PASS locals |
| T12 | Preview obsolet per canvi a origen, grup o link | Cap; resultat conflicte/revisió | `run-uc044-mysql.php` | PASS locals |
| T13 | WEB fa commit, es perd ACK o falla auditoria final SIF: recuperar rebut WEB | No repetir UPDATE WEB | `run-uc044-mysql.php` | Fallades induïdes localment; partició real entre hosts no provada |
| T14 | Dos processos amb mateixa comanda; row lock i únic rebut | Màxim un canvi | `run-uc044-mysql.php` | PASS en MySQL descartable; entorn pendent |
| T15 | Grants restringits, triggers WEB impedeixen UPDATE/DELETE a historial | Només privilegis mínims | `run-uc044-mysql.php` | PASS locals; grants/triggers físics pendents |
| T16 | Cap UPDATE a SIF factura, línia, hash, AEAT, pagaments ni matrícula | Cap mutació fiscal/monetària | `run-uc044-mysql.php` + auditoria de codi | PASS locals; control de dades abans/després pendent |
| T17 | UI recupera clau d'intent de sessionStorage i falla tancat si és inaccessible | No envia nova confirmació si no pot persistir-la | `intranet/tests/uc044-ui-state.test.cjs` | PASS V8/dobles; navegador real pendent |
| T18 | Paginació `history`, cursor vàlid només de la mateixa factura | Cap | `run-uc044-maintenance-no-db.php`, `run-uc044-mysql.php` | PASS locals; entorn pendent |
| T19 | BD correcta per entorn i parella TEST no configurada | Cap | `PdoFactRelationMaintenanceStore::assertPair`, `run-uc044-mysql.php` | Restricció en codi; configuració host pendent |
| T20 | E2E Intranet→PAY→WEB i reconsulta final per actor real | Dades de prova autoritzades segons protocol | Encara no hi ha acta d'entorn | **NO VERIFICABLE / PENDENT** |
| T21 | Link WEB estructuralment incomplet (`FACTURA_RELACIONADA=NULL`) amb `MARK_REVIEW`: no s'ha de declarar quarantena aplicada | Cap; rebuig de `FactRelationMaintenancePolicy::link()` | Comportament constatat per inspecció de policy V2; prova focal dedicada no acreditada | **PENDENT de regressió específica**; no inventar PASS |
| T22 | Mètode HTTP incorrecte o Content-Type erroni: separar codi HTTP del motiu públic redaccionat (`UC044_UNAVAILABLE`) | Cap | Inspecció de `sif/public/api/fact-relations/manage.php`; tests d'entry gates cobreixen denegació, no exhaustivament el motiu públic | **PENDENT de prova contractual explícita** |
| T23 | Intranet DEV `/intranet-dev/` i PRE `/intranet-pre/` en el mateix host: JS, proxy AJAX i URL PAY es resolen al prefix i entorn correctes, sense salt a l'altra instància | Cap | [decisió d'entorns 30/10](../../../00-control/01-governanca/DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01.md), `intranet/facturacio-relacions.php`, `intranet/js/facturacio-relacions.js` | **PENDENT de prova d'integració als dos paths reals** |
| T24 | Aïllament entre DEV i PRE de cookies/sessions/CSRF/rols, `sessionStorage` scoped i `SIF_UC044_API_URL`: una sessió DEV no habilita confirmacions PRE ni missatges cap a PAY-PRE i viceversa | Cap | `SifFactRelationAccess.php`, `SifInternalIncidentClient`, decisió `DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01` | **PENDENT de verificació de cookies i configuració al hosting** |

### Contrast específic del writer compartit de #838 (sense ampliar el nombre de tests exigits)

La lectura del codi `sif/src/Service/WebInvoiceRelationWriter.php` a `main@6a92f061ab17` comprova tres vies diferents: (1) **INSERT d'un vincle nou directament en `VERIFIED`** quan la revalidació SIF/WEB és satisfactòria; (2) **`PENDING → VERIFIED`** d'un vincle anterior; (3) **rebuig de `REVIEW_REQUIRED`** amb `EXISTING_LINK_REQUIRES_REVIEW`, sense revalidar-lo automàticament. La proposta `sync_state=REVIEW_REQUIRED` retornada pel planner offline **no és** un estat terminal ni inicial obligatori del writer.

Aquest contrast forma part de T07 i dels casos de projecció documentats a [UML 13](13-uml-complementari-main-2026-10-29.md); **no** s'atribueix un PASS nou. Les regressions existents `WebInvoiceRelationWriterNoDbTest::testLegacyKeysMixedCaseUuidAndPendingLinkRemainIdempotent` i `testConflictingOrReviewedExistingLinkIsNotOverwritten` cobreixen part d'aquest contracte; l'execució històrica és la registrada a #1329. No és necessària una nova UC o un segon writer.

**Atenció:** «PASS locals segons #1329» és una afirmació sobre **l'evidència versionada**, no una nova execució d'aquesta auditoria. L'acta d'acceptació futura ha d'atribuir cada test al SHA exacte, runner, versió de PHP/MySQL i entorn, amb log i resultat.

## 3. Checklist de preparació abans de qualsevol validació d'entorn

- [ ] Autorització expressa de desplegament/DDL i entorn/abast acordats, sense dades personals reals en fixtures.
- [ ] Manifest de codi i SHA de la release; comparar els blobs de servei, política, store, API, proxy, JS, migracions i tests amb GitHub.
- [ ] Inventari de WEB/SIF i esquema físic: verificar que no s'han executat prèviament els SQL UC044; **no executar-los per aquesta checklist**.
- [ ] Comprovar que `fact_relation_maintenance_command` (SIF) i `fact_relation_maintenance_event` (WEB) existeixen només quan s'hagi aprovat i aplicat el DDL.
- [ ] Comprovar per compte DBA (només lectura d'informació del diccionari) que triggers `uc044_history_no_update` / `uc044_history_no_delete` són presents al destí i que el compte UC044 no els pot modificar.
- [ ] Verificar `SHOW GRANTS` del compte UC044 amb accés mínim: SIF consulta de factura/relacions i INSERT/SELECT de comandament+audit, UPDATE només `STATUS, RESULT_JSON, FINISHED_AT` al comandament; WEB SELECT a matrícula/link, UPDATE només `FACTURA_RELACIONADA, SYNC_STATE` al link, INSERT/SELECT historial.
- [ ] Verificar en les dues instal·lacions sota `intranet-pre.prisma.cat` el prefix Apache real `/intranet-dev/` o `/intranet-pre/`, la configuració del destinatari `SIF_UC044_API_URL`, cookies/sessions i tokens CSRF sense contaminació DEV↔PRE. Un mateix domini no autoritza compartició de sessió.
- [ ] Comprovar `SIF_ENV` i parella de BDs: DEV `sif_dev/web_dev`, PRE `sif_pre/web_pre`; **TEST WEB no definit**, PROD actual `factures/gestio`, sense salt d'entorn.
- [ ] Confirmar HTTPS/HMAC, certificat i host PAY permès, URL del path exacte, anti-replay, ACL servidor, CSRF, rols només de prova i secrets privats.
- [ ] Confirmar que `SIF_UC044_ENABLED` i `SIF_UC044_UI_ENABLED` continuen OFF fins al GO específic.
- [ ] Preparar pla de restauració **sense eliminar historials ni alterar factures**. Si un intent queda `PREPARED`, procedir segons recuperació idempotent, no esborrar-lo ni reenviar nova clau.

## 4. Preflight de només lectura (disseny, sense execució)

Una revisió autoritzada del DBA o responsable de hosting haurà de documentar: versió MySQL, nom de BD actual, engine de cada taula del [store](../../../sif/src/Repository/PdoFactRelationMaintenanceStore.php), existència de claus/índexs, triggers, GRANT per columna, recompte d'intents `PREPARED`, `REVIEW_REQUIRED`, `APPLIED`, `NO_CHANGE`, i recompte de rebuts WEB orfes/múltiples. **No s'ha verificat aquí cap resultat real.**

### 4.1. SQL de preflight estructural — BD SIF (només lectura, NO EXECUTAT)

**Execució eventual:** exclusivament en una sessió de consulta autoritzada, amb la **BD SIF de l'entorn seleccionada explícitament a phpMyAdmin**, comprovant primer el nom físic que torna \`DATABASE()\`. No inclou \`USE\`, \`CREATE\`, \`ALTER\`, \`UPDATE\`, \`DELETE\`, \`GRANT\` ni cap instrucció que alteri dades. Les consultes \`information_schema\` no pressuposen que les migracions s'hagin aplicat.

\`\`\`sql
-- SIF: abans de consultar dades, confirmar BD i versió.
SELECT DATABASE() AS db_actual, VERSION() AS mysql_version, CURRENT_USER() AS usuari_connexio;

-- Taules requerides pel codi UC044; absència => bloqueig de release.
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
    'fact_relation_maintenance_command',
    'sif_audit_event', 'operational_event',
    'factura', 'fact_rels', 'factura_linia', 'factura_rectificacio'
  )
ORDER BY TABLE_NAME;

-- Verificar columnes i tipus del comandament, sense llegir INTENT_JSON.
SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'fact_relation_maintenance_command'
ORDER BY ORDINAL_POSITION;

-- Índexs de PK, UUID_RUN, KEY_HASH i (UUID_FACTURA, CREATED_AT).
SELECT INDEX_NAME, NON_UNIQUE,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS columnes
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'fact_relation_maintenance_command'
GROUP BY INDEX_NAME, NON_UNIQUE
ORDER BY INDEX_NAME;

-- Mostra privilegis del compte connectat, NO necessàriament el compte UC044.
SHOW GRANTS;
\`\`\`

**Només quan la primera consulta acredita que \`fact_relation_maintenance_command\` existeix**, i amb accés autoritzat de només lectura, es pot executar separadament:

\`\`\`sql
-- SIF: recompte agregat d'estats; sense exposar intents, UUID ni dades personals.
SELECT STATUS, COUNT(*) AS nombre
FROM fact_relation_maintenance_command
GROUP BY STATUS
ORDER BY STATUS;

-- Inconsistències a investigar, sense mutar ni 'reparar' files.
SELECT COUNT(*) AS terminals_sense_data_final
FROM fact_relation_maintenance_command
WHERE STATUS IN ('APPLIED', 'NO_CHANGE', 'REVIEW_REQUIRED')
  AND FINISHED_AT IS NULL;
\`\`\`

Cal comprovar a part, amb DBA, els **privilegis del compte real UC044**: el \`SHOW GRANTS\` anterior només prova els de la sessió connectada. No deduir-los del nom del compte ni compartir-los públicament.

### 4.2. SQL de preflight estructural — BD WEB (només lectura, NO EXECUTAT)

**Execució eventual:** en una sessió **diferent**, amb la BD WEB de l'entorn correcte (DEV \`web_dev\`, PRE \`web_pre\`, PROD actual \`gestio\` mentre no hi hagi cutover autoritzat). No confondre-la amb la BD SIF ni fer JOIN entre servidors. L'absència de files de triggers **no és prova suficient que no existeixin** si el compte no té visibilitat de \`TRIGGER\` a \`information_schema\`; demanar verificació al DBA.

\`\`\`sql
-- WEB: comprovar BD/versió/usuari real abans d'interpretar la resta.
SELECT DATABASE() AS db_actual, VERSION() AS mysql_version, CURRENT_USER() AS usuari_connexio;

-- Existència i ENGINE de les tres taules necessàries.
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('fact_rels', 'inscripcions', 'fact_relation_maintenance_event')
ORDER BY TABLE_NAME;

-- Columns i índexs de l'historial immutable.
SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'fact_relation_maintenance_event'
ORDER BY ORDINAL_POSITION;

SELECT INDEX_NAME, NON_UNIQUE,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS columnes
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'fact_relation_maintenance_event'
GROUP BY INDEX_NAME, NON_UNIQUE
ORDER BY INDEX_NAME;

-- Existència dels dos triggers de custòdia, visible segons privilegis DBA.
SELECT TRIGGER_NAME, ACTION_TIMING, EVENT_MANIPULATION, EVENT_OBJECT_TABLE
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
  AND TRIGGER_NAME IN ('uc044_history_no_update', 'uc044_history_no_delete')
ORDER BY TRIGGER_NAME;

-- Només els privilegis del compte que ha obert aquesta sessió.
SHOW GRANTS;
\`\`\`

**Només si \`fact_relation_maintenance_event\` consta present**, consulta agregada opcional:

\`\`\`sql
SELECT COUNT(*) AS rebuts_uc044
FROM fact_relation_maintenance_event;
\`\`\`

**No fer un JOIN SIF↔WEB ni interpretar recomptes com a conciliació:** \`fact_relation_maintenance_command\` i \`fact_relation_maintenance_event\` poden residir en hosts diferents i el SIF pot conservar \`REVIEW_REQUIRED\` terminals sense rebut WEB. Per a comprovacions per \`UUID_ITEM\` cal un procediment d'extracció autoritzat, amb minimització de dades i finestra temporal, que distingeixi rebuts recuperables d'incidències; no s'inclou aquí cap query de dades personals.

### 4.3. Acta d'evidència mínima per al preflight

Registrar, **sense secrets**, l'entorn, la BD efectiva \`DATABASE()\`, versió MySQL, compte/tipus de rol utilitzat (sense credencials), SHA de migracions comprovat, recompte de taules/índexs/triggers, estat dels privilegis per columna, data de comprovació i incidències. La falta de permisos de lectura a \`information_schema\` o d'un compte DBA autoritzat és **NO VERIFICABLE**, no \`PASS\`. No modificar un esquema per poder completar el preflight documental.


La consulta de dades de SIF/WEB separades no s'ha de presentar com un snapshot atòmic entre hosts. Qualsevol comparació posterior ha de fixar finestres temporals, evitar secrets i reduir identificadors personals als necessaris. No emetre comandes fictícies contra producció.

## 5. Protocol de proves futures i incidències

1. Fixar **SHA de codi + migracions i ID de release**, entorn, hora, executor i permisos; registrar manifest de fitxers.
2. Executar proves de components sense dades reals i conservar stdout/stderr, hash de logs i resultats **només de l'execució real**.
3. Quan el destí estigui autoritzat, provar les variants T01–T24 amb fixtures/control d'incidències, capturar request/correlation/UUID_ITEM sense secrets i reconsultar històrics.
4. Comprovar abans/després que les dades fiscals SIF, hash chain, cua AEAT, pagaments i accés individual continuen intactes. Separar les escriptures UC044 de les que puguin efectuar processos concurrents legítims.
5. Qualsevol `REVIEW_REQUIRED` o `PREPARED` no resolt és incidència operativa: preservar el motiu, no corregir manualment amb UPDATE SQL directe. Les reparacions d'origen real o de facturació pertanyen als UC propietaris.
6. Registrar resultat final **PASS / FAIL / BLOQUEJAT / NO EXECUTAT** per cas, amb enllaç a log i aprovació; no canviar a PASS perquè existeixi el fitxer de test. Els T21/T22 i T23/T24 són casos de prova **proposats**, no implementats/ni executats en aquesta revisió documental.

## 6. Criteri de GO/NO-GO

**GO documental:** especificació, fluxos, arquitectura, UML, API i matriu preparats en PR, coherents amb el SHA inspeccionat; integració documental subjecta a revisió i merge.

**GO operatiu:** només després de DDL autoritzat i verificat, credencials/grants/triggers reals, configuració, proves de sessió/HMAC/CSRF/HTTP, concurrència i recuperació, control de no mutació fiscal i aprovació expressa amb acta. Fins llavors **NO-GO** a l'activació; el merge del codi #1329 no n'és una autorització.

## 7. Plantilla d'acta d'execució (emplenar després; no és evidència)

| Camp | Valor |
|---|---|
| ID d'acta i data | PENDENT |
| Versió, commit i checksum | PENDENT |
| Entorn real / host / BDs | PENDENT |
| Executor i autorització | PENDENT |
| Migracions aplicades i verificades | PENDENT |
| GRANT i triggers comprovats | PENDENT |
| Tests T01–T24 amb log i estat | NO EXECUTATS EN AQUESTA PR |
| Incidències, recuperació i desviacions | PENDENT |
| Aprovació de posada en marxa | NO ATORGADA |

La plantilla en blanc no és una prova de compliment ni un permís de desplegament.
