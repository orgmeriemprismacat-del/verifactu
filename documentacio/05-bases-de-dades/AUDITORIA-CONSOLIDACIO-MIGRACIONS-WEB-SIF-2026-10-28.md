# Auditoria i consolidació de migracions WEB / SIF — 28/10/2026

**Codi base fixat:** main ab65afea8a6fbf55f2415f5cb43deccd30980f7a.
**Estat d'aquest lot:** SQL i eines PREPARATS EN BRANCA; cap accés a BD física,
cap DDL aplicat, cap backfill executat sobre el hosting, cap dada personal al repositori.
**Objectiu d'entorn:** WEB-DEV = web_dev; PAY-DEV/SIF-DEV = sif_dev;
gestio_dev és només font històrica autoritzada, NO una tercera BD de checkout.
Intranet fora de fase, exceptuant la lectura de descomptes/fonament de preus.

## Complement de seguretat de les reproduccions (28/10, PR #1405)

Els deltes de dades ara exigeixen `STRICT_ALL_TABLES`, `NO_AUTO_VALUE_ON_ZERO`,
`foreign_key_checks=1` i `unique_checks=1` durant l'INSERT: una sessió
sense els quatre controls no importa files. Les 15 exportacions CSV de
metadades (columnes, índexs, motors, triggers i FK de cadascun dels
3 esquemes) inclouen `TABLE_SCHEMA` per detectar barreja de BDs.
El planificador de FK ordena les 78 taules elegibles de pare a filla;
FK cap a taula absent, esquema extern, autoreferència o cicle genera
BLOCK i no es construeix cap paquet parcial. L'ordre oficial és
`delta_manifest.json:scripts[].application_order`. No executa SQL.
Aquest complement és desenvolupament de codi i **no** verifica
que aquests CSV o dades físiques s'hagin obtingut del hosting.

## CONTINUACIÓ D'IMPLEMENTACIÓ — dades i reproducció, no només auditoria

El lot original inventariava esquemes i oferia dos backfills.
La continuació ha implementat els **quatre mecanismes executables**
següents en aquesta branca, sense tocar cap BD real:

1. **Rebuild de l'esquema WEB/GESTIO en prova descartable:**
   build_isolated_web_gestio_schema_package.cjs genera un
   paquet de **30 SQL ordenats**, des de la base separada
   11/10, 26 WEB migrations main, GESTIO legacy + staging,
   i l'índex candidat grup-document. El destí només pot
   ser web_test_rebuild_* / gestio_test_rebuild_*.
   No crea bases, no altera originals, no executa SQL.
2. **Actualització diferencial WEB/GESTIO ja poblades:**
   generate_snapshot_delta_sql.cjs + snapshot_delta_planner.cjs
   compilen **78 SQL per taula** des d'un snapshot del 13/10
   restaurat i congelat en web_snapshot_20261013_*.
   Les altres 2 fonts (web_sif_integration_outbox i
   web_sif_resource_link) estan excloses: no es
   reprodueixen operacions runtime obsoletes.
   Cada SQL comprova PK, shape, exactitud de files, camps
   de tipus/NULL/default, InnoDB i absència de triggers;
   té gate per DATABASE(), SHA d'origen declarat, variable
   externa d'aprovació i cap UPDATE/DELETE/REFUND/CHARGE.
   La reexecució es dissenya idempotent: no fa res si
   les PK ja coincideixen, i es bloqueja si divergeixen.
3. **UC-011 factures històriques amb evidència privada:**
   prepare_uc011_reviewed_batches.cjs divideix els IDs
   d'origen i evidències fiscals verificades en lots
   deterministes de **màxim 10** compatibles amb
   sif/scripts/uc011-historical-dev-trial.php.
   No duplica HistoricalInvoiceMigrationService;
   no dedueix titularitat, pagaments, E_FACT abans de
   cobrament, taxes ni línies d'una factura sense prova.
   Una rectificativa antiga sense cadena original
   validada continua bloquejada.
4. **Assaig SIF UC011 després d'un snapshot aprovat:**
   generate_uc011_test_claim_replay.cjs retargeta
   exclusivament l'INSERT de claims ja verificats
   a sif_test_rebuild_*. No crea document fiscal,
   nou número, hash o registre/cua AEAT. El replay
   complet del snapshot SIF segueix en #1005 DRAFT.

**Codificació de les fonts:** en
[matriu exacta de les 80 taules](diagnostics/2026_10_28_legacy_snapshot_delta_mapping.json)
s'indiquen source, target, PK declarada al model,
exclusió operativa i estat físic desconegut.

**Execució:** [runbook reproduïble DEV/test](../../documentacio/07-operacio-i-desplegaments/REPRODUCCIO-MIGRACIO-2026-10-13-WEB-SIF-2026-10-28.md)
i [README d'eines](../../scripts/migration/README.md).
No s'ha executat Node CLI en el checkout físic ni
MySQL 8; les proves descrites són pures/estàtiques.
La migració completa del snapshot SIF no es pot donar
per reproduïda sense el front #1005 ni la font
històrica i l'evidència real de cobraments.

## Fonts, evidències i abast

- AGENTS.md i registre canònic de decisions; els noms de fitxer SQL són identitats
  immutables al ledger de SIF, encara que tinguin prefix temporal repetit.
- PR #883 (càrrega poblada 13/10): **oberta**, no incorporar com a implementació
  integrada. PR #1005 (replay de snapshot 16/10): **draft**, no integrar en bloc;
  el codi historical_replay.py NO és a main d'aquest tall.
- PR #558 (candidata històrica antiga), #597 (mapa d'11/10, no fusionada),
  #838 (writer i outbox WEB-SIF, fusionada), #1404 (catàleg a main, fusionada).
- A main hi ha **119 SQL SIF i 26 SQL WEB** al tall. El catàleg independent
  scripts/audit-web-pay-sif-migration-catalog.cjs genera SHA-256 de fitxer
  i informació de release (NO l'estat aplicat). Aquest lot afegeix UNA
  candidata WEB additiva, que només incrementa el nombre de fitxers a la branca.
- El snapshot de 13/10 **estava poblat**. PR #1005 reporta 58 files de ledger
  i 41 pendents contra el tall de codi de 16/10 (99 migracions); NO són
  recomptes del 28/10. També reporta 12.056 CHARGE i assignacions, 63.977
  ponts UUID WEB i factura_documents buida en aquell dump. Aquests valors
  són evidència històrica del dump, no s'han recomptat avui en sif_dev.
- UC-090 PR #1295 és draft i conté **22 SQL SIF propis**, des de
  2026_10_24_000090... fins a 2026_10_28_000110... (vegeu la PR per noms
  canònics). No són a les 119 migracions main d'aquest tall. NO copiar-los,
  renumerar-los, executar-los ni assumir que estan integrats. Revalidar
  dependències i recompte si es fusiona la UC-090 després.

## Matrius camp a camp materialitzades des del codi de GitHub

Aquesta auditoria ha processat les migracions vigents de
main@ab65afea8a6fbf55f2415f5cb43deccd30980f7a i ha publicat
CSV per consultar la procedència SQL de cada camp:

| Model lògic | Font versionada | Taules del codi | Camps del codi | Avisos de parser |
| --- | --- | ---: | ---: | ---: |
| SIF_DEV | 119 SQL SIF | **137** | **1.819** | 28 |
| WEB_DEV | Candidata 66 taules + 26 SQL WEB | **88** | **917** | 1 |
| GESTIO_DEV | Candidata legacy + staging facts_rels | **15** | **129** | 0 |
| **TOTAL** | Fonts fixades | **240** | **2.865** | **29** |

**Són taules i camps reconeguts al model de codi, NO migracions aplicades
ni dades físiques comprovades.** Els camps de NULL/default/índex/FK
són declaracions o inferències del parser i s'han de verificar en MySQL.
Els avisos SIF inclouen SQL dinàmic PREPARE/EXECUTE, ALTER no additius
i CREATE duplicats; el document no certifica aquests efectes.
WEB UC106 comment-only no s'aplica. No s'ha executat cap SQL a DEV.

- [SIF · camps](diagnostics/2026_10_28_sif_model_fields_main.csv) i [taules](diagnostics/2026_10_28_sif_model_tables_main.csv).
- [WEB · camps](diagnostics/2026_10_28_web_model_fields_main.csv) i [taules](diagnostics/2026_10_28_web_model_tables_main.csv).
- [GESTIO · camps](diagnostics/2026_10_28_gestio_model_fields_main.csv) i [taules](diagnostics/2026_10_28_gestio_model_tables_main.csv).
- [Fonts/avisos SIF](diagnostics/2026_10_28_sif_model_source_inventory.json), [WEB](diagnostics/2026_10_28_web_model_source_inventory.json) i [GESTIO](diagnostics/2026_10_28_gestio_model_source_inventory.json).

Els 2.865 registres de camps s'han comprovat sense parelles taula–camp
duplicades i amb estat físic UNVERIFIED_28OCT. Els consumidors PHP
complets es poden censar amb el generador local sobre el checkout del
repositori; aquesta extracció de DDL no inventa un cens de consumidors.

### Revisió humana de divergències

[23 codis normalitzats](diagnostics/2026_10_28_migration_divergence_codes.json)
i [plantilla CSV buida](diagnostics/2026_10_28_migration_divergence_template.csv).
L'arxiu de divergències emplenat és privat, amb identitats
pseudonimitzades i hashes de prova: no pujar-ne files reals a Git.
Els estats BLOCK, REVIEW i INFO NO són incidències mesurades avui.

## Classificació dels treballs (tres operacions diferents)

| Categoria | Font de veritat | Activitat | Prohibit |
| --- | --- | --- | --- |
| Evolució d'esquema | Fitxer SQL immutable, catàleg, ledger SIF, DDL físic | Aplicar només DDL encara necessari, preferentment additiu; controlar indexació/FK/charset i DDL parcial | Modificar fitxers amb SHA registrat, aplicar bootstrap sobre una BD poblada, marcar una migració executada sense comprovar efectes |
| Importació històrica / backfill | Document d'origen, UUID existent, evidència de banc/custòdia, mapping revisat | Recuperar claims UC011 només quan hi ha relació 1:1 inequívoca; conciliar valors d'origen sense inventar drets | Emissió fiscal retroactiva, hash/AEAT nous, CHARGE/REFUND/saldo per forma declarada, vincle inscripció-factura deduït d'agrupador |
| Sincronització actual WEB↔SIF | Factura confirmada SIF, origen INSCRIPCIO individual, outbox postcommit, document WEB verificat | Reintentar ponts pendents amb writer canònic i evidència específica; no emetre un segon document | Tractar SYNC_STATE=PENDING com si faltés importar la factura, marcar VERIFIED massivament, atribuir un PDF a tota la família |

## Matriu origen → destí i consumidors rellevants

Aquest quadre és la **matriu funcional crítica**. La matriu de camps completa
del **model versionat** es genera amb build_model_schema_matrix.cjs i inclou,
per cada camp, fitxer de creació i d'alteració, tipus, NULL, DEFAULT,
charset/collation explícits, indicis de claus/FK, consumidors textuals,
risc, categoria de backfill i estat físic desconegut. **Cap parser de DDL
substitueix INFORMATION_SCHEMA, que cal contrastar en el compare separat.**

| Origen / camps de prova | Destí / claus i camps de model | SQL principal / consumidor | Decisió de dades i risc |
| --- | --- | --- | --- |
| WEB producció: cursos, PREU, ID_PREU, edicions | web_dev.cursos i recursos d'edició | WEB base separada 11/10; Curs.php/Edicio.php | Còpia de catàleg revisada; no aplicar preu actual a inscripcions antigues |
| WEB inscripcions: ID, ANY, IDPAG, FACTURA_RELACIONADA, ENTITAT | web_dev.inscripcions (mateixes PK/columnes) | schema-candidates/web_dev_separated_candidate_2026-10-11.sql; WebInvoiceRelationWriter.php | IDs i grups exactes; ENTITAT buit/NULL és vàlid i NO exclou cap fila |
| WEB inscripcions: A_PAGAR, PAGAMENT, FRACCIONAT, forma_pagament | WEB mateix origen, SIF comercial només amb prova | WEB schema 11/10; CoursePaymentCommercialStager.php / PaymentService.php | A_PAGAR no prova cobrament; PAGAMENT/forma_pagament no autoritzen CHARGE, REFUND o saldo |
| WEB inscripcions.IDPAG, respGrups.IDPAG i **12 fonts persistents addicionals** (intents, rebuts, quotes aprovades i snapshots) | web_dev.idpag_sequence.ID=1,LAST_IDPAG | WEB 2026_10_14_idpag_sequence.sql; backfill monòton 28/10 d'aquest lot | Els 14 màxims preserven IDPAG compromesos fins i tot davant una projecció incompleta; exigeix totes les 26 migracions WEB de main aplicades i verificades; no renumerar PACK/GRUP |
| WEB promocions: CODI_DESCOMPTE, ACUM, TIPUS_CALC, PERCENTATGE | web_dev.course_enrollment_pricing_snapshot, snapshots temporals i stacked | WEB 2026_10_14_course_enrollment_pricing_snapshot.sql, 2026_10_16/17...; serveis UC014/020/116 | Només snapshots aprovats al moment de checkout; NO backfill sintètic |
| WEB descomptes sensibles i documentació | Taules i snapshots WEB 2026_10_17_000116.../000117... | DiscountEvidence... SIF i codi WEB | No inventar acceptació ni document, impedir activació si falta evidència |
| WEB GRUP / responsables i cotització | web_dev.group_enrollment_attempts, uc091_group_quote_snapshot | WEB 2026_10_14_group_enrollment_idempotency.sql, 2026_10_24_uc091_group_quote_snapshot.sql; GroupPaymentIntentService.php | Mateix IDPAG per família admès; quote immutable i revisió de revisions |
| WEB família PACK/GRUP, consentiment fiscal individual | SIF commercial_operation, commercial_operation_line, commercial_operation_line_recipient | SIF 2026_09_16_000004/000005..., 2026_10_27_000001_add_recipient_scoped_checkout.sql; SharedRecipientPaymentIntentService.php | Assignació fiscal només de fonts provades; no copiar participants com a receptors |
| gestio_dev.factures: id, num, data, import, E_FACT | sif_dev.factura: UUID_FACTURA, NUM_VISIBLE, TOTAL, E_FACT, ESTAT_FACTURA, ESTAT_AEAT | SIF 2026_06_02_000001_create_sif_core.sql; HistoricalInvoiceMigrationService.php | Historica HISTORICAL/NO_VERIFACTU, id original conservat; mai nova numeració/hash ni reinterpretar E_FACT |
| gestio_dev.factures: concepte1/2/import | sif_dev.factura_linia: UUID_FACTURA, ORDRE, CONCEPTE, TOTAL | SIF core; HistoricalInvoicePayloadBuilder.php | Reconstruir línies només segons document original i mapping acceptat |
| gestio_dev.factures.id ↔ origen històric | sif_dev.fact_rels SOURCE_TYPE=HISTORIC_WEB_FACTURES, SOURCE_ID, RELATION_TYPE=HISTORIC_LINK | SIF core; HistoricalInvoiceLegacyCoveragePreflight.php | L'id de factura és la clau; agrupador no és prova d'identitat |
| Relacions històriques SIF conciliades | sif_dev.historical_invoice_legacy_coverage amb SOURCE_ID,UUID_FACTURA,IDEMPOTENCY_KEY | SIF 2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql; backfill guardat 28/10 | Insertar només claims 1:1 que ja existeixen com a relació+factura, mai crear factura |
| gestio.facts_rels llegat (si se'n recupera procedència) | gestio_dev snapshot separat de web_dev.fact_rels i SIF fact_rels | gestio/database/migrations/2026_10_11_legacy_facts_rels_snapshot_dev_only.sql | No assimilar les tres taules; revisar nombre i semàntica de les claus |
| SIF factura+origen INSCRIPCIO verificat, postcommit | web_dev.fact_rels: FACTURA_RELACIONADA,SIF_UUID_FACTURA,TIPUS_DOCUMENT,SYNC_STATE,IDEMPOTENCY_KEY | WEB base 11/10; SIF 2026_10_14_000001_add_web_invoice_relation_outbox.sql; WebInvoiceRelationWriter.php | Sincronització, no importació; PENDING/REVIEW_REQUIRED mai VERIFIED massiu |
| WEB fact_rels: agrupador + UUID | web_dev.fact_rels índex únic compost candidat | WEB 2026_10_28_000001_fact_rels_group_document_unique.sql (nou) | Aplicar només després de zero duplicats i col·lacions correctes; pot requerir revisió humana |
| TPV/Redsys i banc amb rebut acreditat | sif_dev.payment_transaction: UUID_PAYMENT,IMPORT,TIPUS_MOVIMENT,DS_ORDER; payment_allocation: UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT | SIF core; PaymentService.php/PaymentRepository.php; UC010/011 | Dedupe per identitat d'origen; no reconstituir 12.056 cobraments de memòria |
| Saldos monetaris, procedència fons | sif_dev.credit_balance i enrollment_fund_movement | SIF core i 2026_09_30_000030_add_enrollment_fund_movement.sql; PaymentEnrollmentFundAllocationService.php | Només evidència de moviment real / conciliació; no inferir-ne from WEB PAGAMENT |
| Factura històrica i rectificacions reals | sif_dev.factura_rectificacio (parella UUID) | SIF core; HistoricalInvoiceMigrationService.php, flux de rectificatives | Enllaçar documents amb evidència, sense emetre R nova per importar |
| Factura antiga / PDF original disponible | sif_dev.factura_documents amb PATH_FITXER,HASH_FITXER | SIF core; HistoricalInvoiceDocumentCustodyService.php | Custòdia de fitxer existent i hash real; cap PDF fabricat |
| Emissió nova postcommit | sif_dev.fiscal_sequence, fiscal_chain_state, factura_registres, fiscal_queue | SIF core; InvoiceService.php/FiscalQueueProcessor.php | Només SIF genera hash, registre, cua AEAT per emisions noves; PROHIBIT per històriques |
| WEB checkout Redsys confirmat | sif_dev.redsys_payment_intent, redsys_callback_queue, redsys_notifications | SIF 2026_06_19_000002/3/4...; RedsysPaymentIntentService.php | Reintents DS_ORDER i fons N:M idempotents; cap reprocessat de pagament històric sense banc |
| Event fiscal nou SIF i pont WEB | sif_dev.web_invoice_relation_outbox i web_invoice_relation_projection_event | SIF 2026_10_14_000000/000001...; WebInvoiceRelationOutbox.php | No utilitzar com a mecanisme general per completar històric PENDING |
| Logs factura_log, session_log, reg_pagament, si existeixen | Només origen privat/custòdia, no mapping SIF 1:1 automàtic | DECISIO-FACTURA-LOG-LEGACY-I-TRACABILITAT-2026-10-11.md | No apareixien als quatre exports antics, però l'existència en altres fonts és NO ACREDITADA |
| UC-090 descompte tardà i pre/postpagament | 22 SQL només a la PR #1295; NO main | PR #1295, draft, UC-090 propietari | NO duplicar ni promocionar; reauditar al futur merge i comparar amb ledger |

Les excepcions al model de camps (DDL amb ALTER especial, CREATE duplicat,
triggers, FKs compostes, collations heretades i tipus amb precisió) apareixen
com avisos a l'eina de matriu; cal revisar el SQL efectiu i INFORMATION_SCHEMA.
El comparator de camps NO certifica claus/FK/triggers/ledger; aquestes dades
es revisen amb els preflights SQL.

## Fitxers nous d'aquest lot i política d'execució

| Fitxer | Operació | Efecte si s'autoritza | Estat ara |
| --- | --- | --- | --- |
| web/database/migrations/2026_10_28_000001_fact_rels_group_document_unique.sql | DDL additiu WEB | Únic grup + UUID després de comprovació de duplicats | PREPARAT, NO EXECUTAT |
| sif/database/backfills/2026_10_28_uc011_post_snapshot_claims_guarded.sql | DML històric guardat | INSERT 1:1 de claims de factures ja importades i verificades | DESACTIVAT sense variable de sessió |
| web/database/backfills/2026_10_28_idpag_sequence_postcopy_guarded.sql | DML postcòpia guardat | Ajust monòton LAST_IDPAG, sense assignar nous IDPAG | DESACTIVAT sense variable de sessió |
| sif/database/diagnostics/2026_10_28_migration_schema_preflight_readonly.sql | Preflight DDL SIF | Metadata table/field/index/FK/trigger | SELECT-ONLY |
| sif/database/diagnostics/2026_10_28_migration_data_pre_postflight_readonly.sql | Pre/postflight SIF | Claims, factures, línies, saldos, procedència, outbox | SELECT-ONLY; requereix taules |
| web/database/diagnostics/2026_10_28_migration_schema_preflight_readonly.sql | Preflight DDL WEB | Metadata i índex compost | SELECT-ONLY |
| web/database/diagnostics/2026_10_28_migration_data_pre_postflight_readonly.sql | Pre/postflight WEB | Inscripcions, descomptes, IDPAG, ponts, orfes | SELECT-ONLY; requereix taules |
| scripts/migration/2026_10_28_cross_schema_reconciliation_readonly.sql | Conciliació 3 BD | Relació exacta de font fiscal i projecció WEB | SELECT-ONLY; només si same-server/GRANT |
| scripts/migration/build_model_schema_matrix.cjs | Eina local offline | CSV camp a camp dels 3 models + procedència DDL | Només llegeix codi |
| scripts/migration/compare_model_to_physical.cjs | Eina local offline | Diferències amb CSV físic exportat, sense ALTER automàtic | Només llegeix fitxers privats |
| scripts/migration/compare_sif_migration_ledger.cjs | Eina local offline | Classifica 119 fitxers SIF per parella nom/SHA del ledger exportat | No infereix DDL absent per una entrada sense ledger |
| scripts/migration/build_dev_migration_order.cjs | Eina local offline | Ordre i SHA de cada SQL; alertes SQL dinàmic, triggers i DML | No autoritza execució |
| sif/database/diagnostics/2026_10_28_redsys_receipt_integrity_readonly.sql | Diagnòstic SIF | Intents, callbacks, rebuts i titularitat de fons | SELECT-only |

## Seqüència DEV reproduïble, amb gates de NO-GO

**00. Fixar versió.** Capturar main SHA, SHA de les PR que intervenen, estat
de cada PR i SHA-256 de CADA fitxer de migració. No incloure la UC-090 draft.
Qualsevol canvi posterior de main exigeix tornar a generar el catàleg i
revisar aquest ordre. No reescriure el primer dump del 13/10.

**01. Preservació.** Fer backup privat complet de sif_dev, web_dev i, per
la història, gestio_dev; incloure dades, estructura, triggers, índexs,
FK, comptes/privilegis rellevants i un SHA-256 independent. **Verificar una
restauració a un esquema aïllat abans d'autoritzar qualsevol canvi a DEV**.
No versionar dumps, claus ni fitxers de persones. Un backup que només existeix
sense prova de lectura/restauració no és verificat.

**02. Inventari físic preflight.** Seleccionar explícitament cada BD a
phpMyAdmin i executar només el fitxer *_schema_preflight_readonly.sql
corresponent. Les consultes sense taules dependents s'executen primer.
Per cada export, guardar versió MySQL, esquema seleccionat, engine InnoDB,
columnes (tipus, NULL/default/charset/collation), índexs, claus, checks,
triggers, ledger aplicat, i timestamp. Revisar els resultats amb permisos
mínims; si manca qualsevol taula requerida, NO executar diagnòstics que
la referencien i no etiquetar els errors com a 0 incidències.

**03. Matriu de codi completa i comparació.** En una màquina de
desenvolupament amb Node.js i còpia del repositori, sense cap connexió MySQL:

~~~bash
node scripts/audit-web-pay-sif-migration-catalog.cjs --full
node scripts/migration/build_model_schema_matrix.cjs --output-dir=/private/reports/migracio-20261028
node scripts/migration/build_dev_migration_order.cjs --baseline-sha=ab65afea8a6fbf55f2415f5cb43deccd30980f7a --output=/private/reports/migracio-20261028/exact-source-order.json
node --test scripts/migration/tests/build_model_schema_matrix.test.cjs
node --test scripts/migration/tests/compare_model_to_physical.test.cjs
node --test scripts/migration/tests/compare_sif_migration_ledger.test.cjs
node --test scripts/migration/tests/build_dev_migration_order.test.cjs
node scripts/migration/check_2026_10_28_migration_safety.cjs
~~~

L'eina produeix sif_model_fields.csv, web_model_fields.csv,
gestio_model_fields.csv i els tres *_model_tables.csv, i model_summary.json.
El nombre de camps reflecteix el parser i pot necessitar revisió de DDL
especials; els warnings són revisió obligatòria, NO absència de problemes.

Exportar **metadades sense dades personals** de cada BD (una a la vegada)
en CSV delimitat per comes, amb les set columnes següents i cap extra:
~~~sql
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,
       CHARACTER_SET_NAME,COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME,ORDINAL_POSITION;
~~~
Exemple offline:
~~~bash
node scripts/migration/compare_model_to_physical.cjs --schema=sif_dev --model=/private/reports/migracio-20261028/sif_model_fields.csv --physical=/private/export_sif_dev_columns.csv
node scripts/migration/compare_model_to_physical.cjs --schema=web_dev --model=/private/reports/migracio-20261028/web_model_fields.csv --physical=/private/export_web_dev_columns.csv
~~~
Aquest comparator identifica discrepàncies de camps, no crea ni corregeix DDL.
Index/FK/trigger, ledger SHA i defaults no explicitats els revisa la DBA
amb els informes metadata de l'apartat 02. No afirmar un inventari físic
complet fins haver revisat també l'export de gestio_dev.

**04. Ledger SIF, UC-010 i drift.** Només quan la taula existeixi,
comparar totes les parelles MIGRATION_FILE/SHA256 del ledger real amb
l'output de catàleg fixat. El comparador offline versionat fa la
classificació exacta i falla davant de noms o hashes inesperats:

~~~bash
node scripts/migration/compare_sif_migration_ledger.cjs --schema=sif_dev --ledger=/private/export_sif_schema_migration.csv --baseline-sha=ab65afea8a6fbf55f2415f5cb43deccd30980f7a
~~~

Cal que l'export CSV sigui de només les columnes MIGRATION_FILE, SHA256,
APPLIED_AT (del SELECT de preflight), sense dades personals. La validació
SHA de codi no certifica que la migració estigui físicament completa.
 Classificar PENDING, APPLIED_VALID,
HASH_MISMATCH, LEDGER_UNKNOWN, APPLIED_WITHOUT_DDL,
DDL_WITHOUT_LEDGER i DDL_PARTIAL. Bloquejar SHA alterat/registre
desconegut. Les antigues entrades UC-010
2026_10_04_000001_harden_uc010_version_governance.sql i
2026_10_04_000002_harden_uc010_singleton_state.sql
apareixien desalineades en l'export 11/10: verificar estructura,
CHECK, triggers i contingut físic **abans** de decidir si realment
manquen avui. No inscriure-les a mà per quadrar un recompte.
Passar el preflight existent
sif/scripts/preflight-uc010-migration-readiness.php només si hi ha
entorn CLI local controlat. Si el resultat és parcial, aturar DDL.

**05. DDL pendent real a SIF.** Cap nou SIF DDL duplicat s'inventa en
aquesta PR perquè els 119 fitxers ja descriuen les evolucions del
model fins al tall. Seleccionar només els no aplicats després de
verificar dependències, contingut i estructura. Executar-los en
l'**ordre lexicogràfic del nom complet**, com MigrationRunner::files(),
mai deduplicant prefixos numèrics. El runner real és **CLI-only**;
el hosting sense SSH no el pot invocar des del navegador per defecte.
Ruta phpMyAdmin: un paquet revisat, **per fitxer** i amb preflight
de l'estructura i del hash, exclusivament sota operació DBA
autoritzada. Si un fitxer necessita DELIMITER, trigger o una condició
de PDO que phpMyAdmin no suporti, parar i preparar adaptador privat
temporal separat sota aprovació; no exposar un endpoint de migració
amb permisos d'administrador. **No donar per aplicada una migració
només per haver enviat SQL a phpMyAdmin.** El ledger SHA s'assenta
només després de verificar-ne tots els efectes i amb procediment
revisat equivalent a MigrationRunner. Una discrepància interromp el lot.

**06. DDL WEB pendent.** El SIF MigrationRunner no cobreix WEB.
Executar les 26 migracions WEB d'aquest tall **només si manquen**,
amb precedència i estat físic:
(i) base WEB separada i IDPAG/alta/snapshots originals 14/10;
(ii) UC019/020/106/107, preus/cuponeria i garanties 15–18/10;
(iii) UC087/091 i actualització d'outbox 24–26/10.
La migració UC106 de 17/10 marcada comment-only obsoleta al catàleg
NO es tracta com executable. Revisar ordre per dependències,
FK, permisos, motor i trigger abans de cada fitxer; no enganxar-los
tots com un únic batch sobre una BD poblada. Només després del
preflight de duplicats aplicar, si cal, la nova candidata de
unicitat de web.fact_rels. En un entorn nou sense WEB base ni
gestio_dev verificats, la migració additiva sola no crea les bases.

**07. Dades WEB i allocator.** Conciliar IDs, cursos, edicions,
inscripcions PACK/GRUP, preus històrics i quotes aprovades; conservar
ENTITAT buit com a valor legítim. Comparar els **14 MAX IDPAG** de les taules WEB amb columna física
IDPAG: inscripcions, respGrups, group_enrollment_attempts,
course_enrollment_attempt_journal, uc107_enrollment_receipt,
uc091_group_quote_snapshot, course_enrollment_pricing_snapshot,
course_enrollment_temporal_snapshot, course_enrollment_stacked_coupon_snapshot,
usoc_enrollment_contract_quote, usoc_secretary_denial_offer,
discount_documentary_projection, discount_documentary_acceptance i
usoc_affiliate_enrollment_price_snapshot. Les dues taules del DDL de
14/10 són fonts importants però no exhaustives. Exigir totes les
migracions WEB d'aquest tall i revisió d'IDs orfes persistents. Amb writers aturats, si el
ledger de sequence existeix i s'autoritza expressament, executar
el backfill monòton guardat. L'upsert no genera IDPAG i conserva
LAST_IDPAG si és superior al màxim de les fonts conegudes.

**08. Històric UC-011.** Primer comprovació exacta i d'una a una
gestio.factures(id) -> SIF fact_rels(SOURCE_TYPE=HISTORIC_WEB_FACTURES,
SOURCE_ID) -> SIF factura(UUID). Controlar files
absents, duplicades, orfes, cas contrari HISTORICAL/NO_VERIFACTU,
NUM_VISIBLE, imports, relacions, rectificatives i documents
originals (no assumits presents). Només si la relació i la factura
ja estan importades correctament i la taula claims existeix,
autoritzar específicament el backfill de claims.
La variable de sessió d'aprovació no s'inclou dins l'SQL; per
defecte l'script no escriu. Duplicats/ambigüitats bloquegen tot el
lot i exigeixen resolució manual. **Mai emetre factura nova,
registre AEAT, hash fiscal o numeració per aquest backfill.**
No executar el replay de PR #1005 sobre sif_dev ni sobre la base
productiva.

**09. Traspàs de fons/documentació: només per evidència.**
Conciliar UUID_PAYMENT/DS_ORDER/referència bancària, assignacions
DECIMAL, saldos i propietat del pagament amb el rebut independent.
Les files 12.056 CHARGE/assignacions de l'antic dump necessiten
origen/procedència per certificar replay. No generar cobraments
amb el valor de forma_pagament declarat ni simular saldo;
les divergències aniran al registre de revisió.
No crear PDF d'històrica absent; custòdia del fitxer original,
hash i metadades quan existeixi.

**10. Sincronització WEB↔SIF actual.** Després de DDL revisat
i de les dades WEB confirmades, executar únicament el worker/writer
vigent per a factures SIF noves; verificar UUID, per-matrícula
INSCRIPCIO, grup, any, estats i claus d'idempotència abans de
VERIFIED individual. PENDING i REVIEW_REQUIRED històrics
no es poden canviar massivament ni encolar com a factures
fiscals noves. Recuperació d'outbox ≠ importació de dades històriques.

**11. Postflight i acceptació diferida.** Reexecutar EXACTAMENT
els SELECT de preflight en els mateixos esquemes i comparar
recomptes, sumes, orfes, diferències de tipus, collisions,
ledger SHA, vies d'AEAT indegudes, línies totals, assignacions,
i idempotència. Després, en fase de desplegament separada,
provar curs íntegre/fraccionat, pack, grup, descomptes,
Redsys/callback/worker, SIF, document, QR i recuperació.
**Aquest lot NO acredita E2E, CI MySQL ni cap migració física.**

## Recuperació de DDL parcial

MySQL fa COMMIT implícit amb DDL. Per a un error de migració
que tingui efectes parcials:

1. Congelar el lot, no repetir automàticament el fitxer.
2. Guardar el SQL SHA original, el punt d'error, el resultat
   de SHOW CREATE TABLE, INFORMATION_SCHEMA, TRIGGERS i ledger
   en un informe privat.
3. Classificar DDL absent, complet sense ledger, parcial,
   complet amb SHA diferent, dades preexistents en conflicte.
4. No posar una fila al ledger per simular èxit; tampoc DROP
   de taules, NO TRUNCATE/DELETE ni tocar factures.
5. Preparar una **nova migració additiva** específicament
   per completar la part parcial, o restaurar la còpia
   **aïllada i descartable** en un assaig; canvis sobre DEV
   només amb autorització específica i còpia restaurable.
6. Després de comprovacions de continuïtat, seguir
   exactament des del següent fitxer no executat i amb SHA
   immutables. Si l'aplicació espera un ledger literal que no
   correspon a DDL recuperada, mantenir NO-GO i revisar el
   contracte amb l'owner del MigrationRunner.

## Reconstruir vs conservar vs descartar DEV

| Estratègia | Risc | Recomanació |
| --- | --- | --- |
| **A. Conservar** WEB_DEV i SIF_DEV poblats + DDL additiu/backfills guardats | Risc baix/moderat si es comprova SHA, dades i DDL físic. Manté UUID i històric. | **Ruta principal** a la BD existent |
| **B. Reconstruir en una BD nova i descartable** a partir d'esquema verificat i snapshot aprovat | No toca DEV real; revela si falten transformacions i reproducció del dump. Cal font/manifest/resolucions. | **Assaig complementari en paral·lel**, reutilitzant només de manera revisada la PR #1005, que encara és draft |
| **C. Recrear una DEV existent** | Risc alt de perdre importacions parcials, cobraments, UUID, decisions no reproduïbles, claims, cues | **NO-GO** sense prova de descartabilitat, backup/restauració verificada i autorització expressa per nom d'esquema |

## Divergències de codi ja identificades (NO equival a error físic)

| ID | Codi | Evidència de repositori | Acció/gate |
| --- | --- | --- | --- |
| MIG-CODE-001 | WEB_FACT_RELS_PAIR_UNIQUE_NOT_DECLARED | WEB candidata 11/10 sense índex únic (grup,uuid) | Candidata WEB 28/10; duplicats zero, DDL/charset/engine abans |
| MIG-CODE-002 | UC011_REPLAY_CLAIM_LATE | Migració UC011 backfilleja només fact_rels existents quan s'aplica; importació posterior no queda coberta per aquell INSERT | Backfill idempotent només per històriques preexistents 1:1 |
| MIG-CODE-003 | IDPAG_SEQUENCE_POSTCOPY_MAX | Inicialitzador original 14/10 consulta només inscripcions + respGrups; els 26 DDL WEB també creen 12 fonts IDPAG persistents | Reconciliar MAX de 14 orígens després de DDL/còpia, sense disminuir valor ni convertir quotes en pagaments |
| MIG-CODE-004 | SIF_RUNNER_CLI_ONLY | scripts/run-migrations.php exigeix PHP_SAPI=cli; hosting sense SSH | Procediment manual privat i ledger auditat; cap endpoint nou |
| MIG-EVID-005 | 13OCT_SNAPSHOT_NOT_CURRENT_PHYSICAL | PR #883/#1005 antigues i no fusionades; ledger de 16/10 no reflecteix 28/10 | Preguntar a BD física SELECT-only, no afirmar que falti DDL |
| MIG-EVID-006 | UC010_DDL_VS_LEDGER_OLD_WARNING | PR #597 documentava possible estat parcial d'11/10 | Comprovar exactament CHECK, TRIGGERS, ledger i hashes actuals |
| MIG-PROJ-007 | WEB_BRIDGE_PENDING_IS_NOT_LEGACY_GAP | Writer SIF→WEB a main no autoritza VERIFIED massiu | Revalidar cada origen inscripció i UUID |
| MIG-DEPS-008 | UC090_22_SQL_OWNED_BY_OPEN_PR | #1295 draft no integrada; 22 DDL SIF a la branca aliena | No duplicar, incorporar només després de merge/procediment propi |
| MIG-EVID-009 | HISTORICAL_PAYMENTS_ORIGIN_UNVERIFIED | 16/10 reportava CHARGE i moviments sense scripts d'importació completa | Recobrar evidència; no derivar CHARGE de WEB |
| MIG-EVID-010 | HISTORICAL_DOCUMENT_CUSTODY_UNKNOWN | 16/10 tenia factura_documents buida | Localitzar fitxers i custòdia privada, mai fabricació |
| MIG-EVID-011 | LEGACY_LOG_TABLES_UNKNOWN | factura_log, session_log i reg_pagament absents dels quatre exports antics | Cercar metadata actual i origen anterior; no descartar ni importar a cegues |

Les divergències de **dades reals** (duplicats, orfes, import, integritat, IDPAG,
HISTORICAL, creditors, preus) són actualment **NO MESURADES**. Es registraran
amb una clau d'origen, tipus, severitat i document de prova privat un cop
executats els SELECT-only. Aquest document no marca cap d'aquests punts
com a PASS.

## Proves i estats

- Verificat per codi: directoris, migracions, SHA de main,
  contractes del runner, schema candidates, PR i dependencies.
- **63/63 proves pures PASS:** nou suites versionades node:test
  executades en V8 amb mòduls Node (FS/path/crypto/assert) simulats.
  Inclouen esquema de prova, els 78 SQL candidats, identitats
  compostes, source/target safety, UC011 batch i reclamació de claims.
  No és execució Node CLI real ni MySQL.
- **59/59 controls SQL estàtics PASS:** 9 SQL SELECT-only,
  1 DDL WEB candidata i 2 backfills guardats. Executats en V8
  sobre els fitxers de GitHub; no contra MySQL.
- Evidència amb el mètode exacte:
  documentacio/05-proves-i-evidencies/MIGRACIO/2026-10-28-model-and-sql-safety-checks.json.
  Encara cal executar les dues suites amb Node real en una còpia local del repo.
- Pendent: export físic, comparació CSV, hash del ledger real,
  MYSQL8 greenfield, upgrade existent, execució SQL amb phpMyAdmin,
  recuperació d'una fallada parcial, PHP, AEAT i E2E Redsys.
- L'estat final del lot és **DESENVOLUPAMENT PREPARAT EN BRANCA / NO GO D'APLICACIÓ**
  fins a revisió física, autorització de l'operador i validació de l'entorn.
