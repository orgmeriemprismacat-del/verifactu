# Pla de resolució tècnica dels problemes de BD — 10/10/2026

**Revalidació funcional del 10/10/2026:** la [decisió canònica](../../documentacio/05-bases-de-dades/CONTRACTES-CANONICS-CANVI-CURS-I-CONCILIACIO-2026-10-10.md) fixa `course_change_event.UUID_EVENT` per al flux nou (conservant `UUID_CHANGE` en històric) i manté la definició de setembre per a `reconciliation_run/item`. S'ha incorporat #391 a `main` però **no s'ha executat sobre MySQL real**. La inspecció del runner és més estricta: no interpretar un inventari verd antic com a validació del model actual.


**Actualització de nomenclatura 10/10/2026:** document físic vigent [PROCEDIMENT-INVENTARI-FISIC-I-MIGRACIONS](../../documentacio/05-bases-de-dades/PROCEDIMENT-INVENTARI-FISIC-I-MIGRACIONS-2026-10-10.md). PROD PAY = `factures`, PROD WEB = `gestio`, PROD INTRANET = `intranet_prisma`; DEV `sif_dev`/`web_dev`/`intra_dev`, PRE `sif_pre`/`web_pre`/`intra_pre`, TEST PAY `sif_test`. Els noms són confirmats per l'equip però ni l'existència ni els contractes MySQL reals s'han comprovat. Conservar la resta d'aquest informe com a anàlisi històrica de bloquejos, no com a estat nou certificat.


> **Integració documental selectiva de #454 (10/10/2026):** aquesta auditoria descriu els commits històrics indicats, no un nou contrast MySQL de DEV/TEST/PRE/PROD. El DDL/CSV/script diagnòstic de #454 encara no estan fusionats; no s'han aplicat migracions ni creat taules.

Referència verificable: repositori orgmeriemprismacat-del/verifactu, main observat a 46bfb9103b9fb612661e2c2668cb64c63507ea98. La PR d'auditoria és #454. La comprovació és de GitHub, NO de cap MySQL remot.

## Criteris vinculants del projecte

- Una única persistència fiscal SIF per entorn; WEB i intranet tenen esquemes de negoci legacy independents i es comuniquen amb SIF per API signada/bridges.
- Factura, hash-chain, traça AEAT, rectificatives i pagaments són responsabilitat del SIF; no recrear aquestes taules a WEB ni intranet.
- Conservar registres històrics, numeració, documents, relacions d'inscripció, Redsys i els identificadors de pagament, inclosos els replays.
- Una migració aplicada és immutable (mateix nom i SHA). No corregir a mà el ledger per marcar com executat un fitxer importat per phpMyAdmin.
- Els DDL de MySQL 8 no tenen rollback atòmic al nivell d'un fitxer multisentència: fer preflight, snapshot restaurable, finestra amb writers aturats, execució d'un sol migrador i postflight.
- Les dependències entre PR s'han d'integrar per unitats funcionals; no fer merge massiu.

## P0-01: dos models course_change_event

**Diagnòstic:** 2026_09_15_000003_add_functional_audit_control.sql crea course_change_event amb UUID_CHANGE i FK de registre històric; 2026_10_04_000035_add_course_change_orchestration.sql defineix la nova entitat amb UUID_EVENT, IDEMPOTENCY_KEY i FKs a UUID_EVENT. El CREATE IF NOT EXISTS posterior no substitueix la taula anterior i poden fallar FKs (MySQL 3734). CourseChangeRepository de main opera amb UUID_EVENT i és incompatible amb l'antiga.

**Solució:** reutilitzar exactament la migració preparatòria de #391 (idèntica a la de #217) anomenada 2026_10_04_000034_prepare_course_change_event_legacy.sql; situa cronològicament la preparació entre la creació antiga i la nova. Reanomena l'antiga a course_change_event_legacy_20260915 quan la identificació és inequívoca i preserva les files i FKs. No modificar el DDL històric ni convertir automàticament UUID_CHANGE a UUID_EVENT, perquè són models funcionalment diferents. Inspeccionar abans si algun writer/query legacy usa el nom vell i preparar adaptador només de lectura, sense canvi de titular econòmic. Comprovar explícitament si coexisteixen ambdues taules, si ja s'ha intentat un DDL parcial o si la taula actual té una forma desconeguda: aquests casos són STOP i recuperació supervisada, no execució reiterada a cegues.

**Proves d'acceptació:** BD neta, BD amb files antigues i FKs entrants, schema ja nou, nom d'arxiu en col·lisió, interrupció entre rename i create, hash del ledger alterat, dues execucions i lectura de dades històriques. #391 documenta 8 escenaris PASS en MySQL 8.0.40 local, però no val com a prova sobre nostres entorns.

**Dependències:** #391 abans de #217; el canvi de curs econòmic de #217 exigeix traça de fons (enrollment_fund_movement_provenance), ECONOMIC_PENDING i prova d'efectes monetaris abans de tocar Moodle/academia. No activar el flux mentre falti el productor d'evidència fiscal UC-074.

## P1-02: reconciliation_run i reconciliation_item duplicades

**Diagnòstic:** es declaren a la migració de setembre i de nou a 2026_10_04_000035_add_tpv_reconciliation_ledger.sql. La primera té, entre altres, reconciliation_run.ID BIGINT amb UUID_RUN UNIQUE, IDEMPOTENCY_KEY VARCHAR(140), STARTED_BY NULL, CORRELATION_ID VARCHAR(120); la segona vol BIGINT UNSIGNED, VARCHAR(191) i STARTED_BY NOT NULL. Per reconciliation_item la primera inclou RESOLVED_BY i RESOLVED_AT, FKs a factura i payment_transaction, i la segona no els inclou. CREATE TABLE IF NOT EXISTS NO actualitza definicions ni comprova constraints.

**Solució:** la definició històrica de setembre és la baseline física de qualsevol BD inicialitzada en ordre. No fer DROP/recreate, ni canviar signed a unsigned, ni reduir/esborrar columnes. TpvReconciliationRepository i TpvReconciliationService de main utilitzen UUID_RUN, UUID_ITEM, IDEMPOTENCY_KEY, INPUT_HASH i camps presents a la baseline; el servei ja limita idempotency_key a 140, actor i correlació a 120. Donar suport a la baseline i, NOMÉS si la consulta real ho justifica, afegir en migració nova índexs compatibles a INPUT_HASH o SOURCE_REFERENCE, verificant primer nom i composició dels índexs existents; no afegir un índex per duplicat. Mantenir les FKs i els camps d'històric de resolució. Documentar la segona migració com a contracte obsolet/no aplicable, encara que el fitxer versionat es conservi.

**Proves:** comparar SHOW CREATE TABLE real a l'entorn de test; SELECT/INSERT de run/item, replay amb la mateixa idempotency_key i hash, conflicte de hash diferent, línies TPV pendents i errors, FK i resum, dades ja existents i reexecució. NO declarar que el segon CREATE s'ha materialitzat només perquè és al ledger.

## P0-03: governança UC-010 i motor de migracions

**Diagnòstic:** main encara fa PDO::exec per fitxer, després INSERT al sif_schema_migration, i executa els seeds en cada ronda sense ledger individual. #320 introdueix 12 migracions de triggers, estat de declaracions, singleton, activacions, segell temporal i ledger de seeds, així com GET_LOCK del migrador i Uc010MigrationSafetyGuard. No és suficient executar només els 12 SQL sense el codi nou.

**Solució:** integrar com una sola unitat el runner/guard, les 12 migracions, tests i configuració de #320 després de reconciliar amb main i #391. Preflight SOBRE CÒPIA restaurada: sif_declaration ACTIVE amb aprovació completa, zero estats inesperats, màxim una versió ACTIVE, singleton ID=1 coherent, no duplicats d'activació, no triggers nous sense ledger i coherència LOCK_VERSION-journal. Els scripts 000003 i 000011 fan DROP TRIGGER + UPDATE + ALTER/CREATE TRIGGER i requereixen finestra sense altres writers. GET_LOCK només coordina migradors amb el mateix protocol; no atura l'aplicació ni substitueix un snapshot. La migració 000008 crea sif_seed_migration i el runner nou n'ha de controlar els hashes; verificar l'efecte de reexecutar el seed preexistent sobre dades històriques. Mai resoldre un error de hash editant fitxers o fent INSERT de ledger ficticis.

**Proves:** base neta, upgrade amb dades de setembre/octubre, declaracions invàlides que han de donar STOP, interrupció durant DROP TRIGGER, recuperació restaurada, concurrència de 2 runners i reexecució de seed sense mutar dades. El mateix guard ha de funcionar a MySQL 8.0 i 8.4. Després de cada migració registrar SHA, taules, columnes, índexs, triggers i outcome.

## P0-04: UC-012 — dues definicions incompatibles de morositat

**Diagnòstic:** PR #140 defineix debt_claim_case(UUID_CLAIM) i debt_claim_event(UUID_CLAIM), centrades en factura obligatòria i import pendent; PR #224 defineix debt_claim_case(UUID_CASE) i debt_claim_event(UUID_CASE), amb SOURCE_TYPE/SOURCE_ID, factura opcional, trams FIRST/COURSE_END/FINAL/DEFAULTER, flags i outbox cancel·lable. Són taules homònimes però no contractes compatibles.

**Solució recomanada:** el model de #224 és millor candidat per la migració gradual des de les inscripcions legacy, perquè admet reclamacions abans que existeixi UUID_FACTURA SIF i conserva P-MOR-01..05. Cal reconciliar els serveis/bridges de #140 amb els repositoris i API de #224 o desactivar l'alternativa. Escollir UNA entitat identificadora (UUID_CASE), una semàntica per source + open-case i un model d'events idempotents. Si s'ha desplegat alguna versió antiga, fer migració explícita de mapatge amb evidències i tancar el cas només quan el saldo real està reconciliat; no executar CREATE IF NOT EXISTS alternatius. Verificar la cancel·lació de notificacions pendents sense reenvió SMTP d'estat ambigu, la revisió de morositat i UC-096 sobre venciments. No activar per defecte fins a proves MySQL/E2E.

## P1-05: UC-111 — journal durable i SMTP

**Diagnòstic:** #364 crea novice_secretary_decision_journal amb UNIQUE REQUEST_ID, ID_INSC i UUID_OPERATION; #390, stacked, afegeix hashes i índexs (000039/000040), el gate pre-claim i la proposta de control del destinatari SMTP. Les migracions no són a main; el guard de destinatari encara no està connectat al transport real.

**Solució:** desplegar primer #364 i després #390, mai #390 aïllada; integrar el productor/writer que confirma legacy, projecció SIF i OUTBOX_QUEUED abans que el worker pugui reclamar correus; fallar tancat quan manca journal, hash o identitat de destinatari. No atribuir atomicitat entre la BD WEB i la SIF: usar checkpoints durables, relectures i reconciliació manual. Decidir formalment si UNIQUE ID_INSC ha de bloquejar decisions successives d'una mateixa inscripció o si es necessita historial separat de decisions. No deixar SMTP UC-111 actiu fins a provar binding exacte de l'adreça autoritzada en el transport i els replays. E2E: pagament JASOM i documentació docent validats, concurrent, canvi d'actor, SMTP ambigu, intents duplicats, restauració i notificacions.

## P1-06: altres taules i migracions pendents entre PR

- **UC-011 #338/#222:** historical_invoice_legacy_coverage és candidata però inclou INSERT ... SELECT de fact_rels en el mateix fitxer que CREATE TABLE. Preflight de duplicats per SOURCE_TYPE/SOURCE_ID, UUID_FACTURA i IDEMPOTENCY_KEY, referències penjades i factures inexistents abans de l'ALTER/INSERT; si hi ha ambigüitat, STOP. Importació històrica no és emissió nova ni ha de reescriure fiscal.
- **UC-009 #313:** RELEASE_ID a aeat_submission_attempt ha d'anar amb el gate de mode AEAT TEST/PROD, hash d'evidència, certificat per entorn i comprovació de correlació de cua. No és permís per enviar factures reals.
- **UC-019/020 #288:** índex únic generat ACTIVE_ID_INSC per REQUESTED a usoc_validation_decision; comptar sol·licituds REQUESTED duplicades abans de crear UNIQUE, resoldre-les funcionalment i provar dues validacions concurrents.
- **UC-016 #234/#147:** group_participant_change_execution/step (mateix SQL candidat) i #210 group_pricing_snapshot necessiten contracte coordinat amb factura immutable, import per participant, relació amb inscripció, canvis postemissió i rectificativa. No assumir que copiar SQL igual de dues PR crea taules diferents.
- **UC-006 #217:** enrollment_fund_movement_provenance i canvis d'economia de canvi de curs han d'integrar-se amb el ledger de pagaments, deduplicació de refund i límit de saldo. Crear saldo només des de diners confirmats, mai a partir d'un preview.
- **UC-010 #320:** sif_seed_migration és infraestructura del migrador, no una taula de negoci que es pugui aplicar aïlladament.
- **UC-012 #224:** notification_outbox.CANCELLED_AT/CANCEL_REASON exigeix worker que respecti cancel·lació; ampliar només la taula sense canviar el claim no evita emails obsolets.

Les 12 taules candidates enumerades a sif/database/inventari-migracions-pr-obertes-2026-10-10.md són un inventari de noms, NO equivalen a aprovació de 12 CREATEs nous ni a cobertura funcional completa.

## P1-07: verificació deficient del schema i falsos verds

MigrationRunner::expectedSchema() de main sobreescriu les columnes d'una taula quan troba un segon CREATE TABLE amb el mateix nom. Això pot ometre columnes de la primera versió (p. ex. RESOLVED_AT de reconciliation_item) i no compara tipus, FKs, UNIQUE, CHECK ni triggers. La verificació de només columna no acredita una estructura definitiva.

**Solució:** complementar el runner amb un manifest versionat de contractes canònics, no inferir-los únicament amb regex sobre SQL històric. A cada versió, verificar information_schema.COLUMNS (tipus/NULL/default), STATISTICS, KEY_COLUMN_USAGE, REFERENTIAL_CONSTRAINTS, TABLE_CONSTRAINTS, CHECK_CONSTRAINTS i TRIGGERS. Registrar excepcions aprovades per taules legacy reanomenades i contractes ampliats. Sense això, inventory_ok d'una consulta read-only NO és GO. Afegir regressions dirigides que fallin si s'elimina un índex/FK/trigger tot i conservar les columnes.

## P1-08: topologia WEB / INTRANET / PAY i mètode de desplegament

La topologia de sif/config/ENVIRONMENTS.md actual és la font: DEV pay-dev.prisma.cat/sif_dev + web-dev.prisma.cat + intranet-pre.prisma.cat (rol DEV); TEST pay-test.prisma.cat/sif_test; PRE pay-pre.prisma.cat/sif_pre + web-pre.prisma.cat + intranet-pre.prisma.cat (rol PRE); PROD pay.prisma.cat/BD real de producció + web i intranet productives. El nom de BD i host de PRODUCCIÓ s'obté del servidor, no s'inventa.

**Important:** PAY-DEV a Comvive usa desplegament PLA: htdocs/public com a DocumentRoot i htdocs/config, src, database, scripts i private com a germanes. No introduir htdocs/sif ni public/public en aquest host. La topologia imbricada del repo és alternativa per altres entorns si s'ha comprovat físicament.

Per WEB/intranet no consta un sistema versionat equivalent amb totes les migracions legacy. Cal inventari SELECT de les BD reals i identificar canvis per propietari/UC (IDs d'inscripció, factures històriques, validació JASOM, pagaments, rols), sense exportar dades personals. No duplicar factura/pagaments SIF a aquestes BD. Rol DEV/PRE dins la mateixa intranet HTTP no demostra aïllament físic de BD: verificar connexions i impossibilitat de creuar escriptures.

**phpMyAdmin:** adequat per crear una BD buida, inspeccionar schema, establir rols i executar una reparació SQL única i aprovada quan no hi ha CLI. No importar els 56 SQL a mà i després simular sif_schema_migration: l'executor de migracions registra hashes i l'estat no pot fingir-se. Si només hi ha phpMyAdmin, preparar un procés d'aplicació amb manifest, identitat migradora, verificació i registre SHA segur equivalent al runner.

## P0-09: validació de qualitat i recuperació

PR #399 acredita 1.694 PASS / 31 FAIL en una composició candidata específica; una repetició resol un cas relacionat amb export .htaccess i resten 30 fallades històriques obertes. #458/#459 són correccions posteriors parcials, NO una nova suite global verda. GitHub Actions amb jobs steps=null no és prova funcional fallida ni passada.

**Solució:** classificar els 30 per causa i UC, verificar que els fixes no canvien els invariants fiscals, provar primer PHP lint i MySQL bootstrap amb #391, després suites UC-006, UC-010, UC-012, UC-111 i Redsys/AEAT; repetir la suite global en entorn MySQL 8 controlat. Els tests destructius TestDatabase::fresh() només a localhost/sif_test*, MAI a sif_dev, sif_pre ni a producció. Repetir upgrades sobre snapshot restaurat, no sobre una BD de negoci en ús. Conservar informe signat per commit, schema hash, data i versió exacta del motor.

## Fases de desplegament proposades

**Fase 0 — INVENTARI (sense DDL):** verificar host/port/versió de cada servidor, nom de BD, taules, columnes, FKs, índexs, triggers, hashes/ledger, rols i tots els writers. Incloure WEB/intranet legacy. Consultes: sif/database/diagnostics/2026_10_10_readonly_mysql8_inventory.sql.

**Fase 1 — CORRECCIÓ/REVISIÓ a GitHub:** conservar SQL històrics, resoldre #391; establir contracte conciliació; decidir UC-012 #224 vs #140; acordar PR dependents i manifest final. Revisar runners i conservació de hashes.

**Fase 2 — ASSAIG ISOLAT:** clonar snapshot anonimitzat o còpia aïllada, provar migracions originals + additives, dades històriques, índexs/FKs/triggers, tall a mig DDL, rollback per restauració, reexecució idempotent i concurrència. Efectuar test net i test upgrade.

**Fase 3 — DEV:** desplegar commit immutable i migracions aprovades a sif_dev; verificar web-dev i intranet rol DEV contra endpoint DEV. No fer servir credencials productives.

**Fase 4 — TEST:** sif_test dedicat i descartable per a suites destructives; dades sintètiques, simulació AEAT TEST i Redsys proves, sense correus reals.

**Fase 5 — PRE:** sif_pre restaurat/representatiu, snapshot abans de DDL, freeze de writers durant canvi, execució i postflight, E2E amb web-pre/intranet rol PRE, evidència i criteris GO/NO-GO.

**Fase 6 — PROD:** només amb preproducció validada, planificació operativa, còpia/restauració demostrada, aprovació, migrador supervisat i postflight. Mantenir bloqueig de producció de run-migrations.php fins disposar de l'executor i autorització específics.

### Gates de tancament

| Problema | Prova mínima per tancar |
|---|---|
| Canvi de curs | 8 casos #391 reexecutats sobre candidat actual i upgrade amb files legacy preservades; #217 coordinada |
| Conciliació TPV | Contracte físic únic, FKs i índexs validats; repositori TPV amb dades i replay |
| UC-010 | 12 DDL + guard i runner versionat, triggers i seed ledger verificados, recovery injectada en test |
| UC-012 | Model de claims únic amb source legacy, política d'estats i outbox segur |
| UC-111 | Journal + preclaim + SMTP destinatari signat i E2E MySQL, sense duplicats |
| Legacy WEB/intranet | Matriu per taula/columna, entorn/host, propietari i permisos contrastada |
| Qualitat | Tests dirigits i suite global verda, diferències de BD = 0 o excepció justificada |
| Entorns | Ledger SHA, backup/restauració, permisos mínims, endpoints i identitat física comprovats |

**Estat final de la revisió: PROPOSAT / NO EXECUTAT / NO-GO.** No modificar original/, codi-drive/ ni BD real en el marc d'aquesta PR documental. Les implementacions de cada UC han d'anar a les PR propietàries i les migracions SQL només s'han de provar en MySQL controlat abans de merge.
