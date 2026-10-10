# Catàleg de bases de dades DEV / TEST / PRE — SIF Veri*Factu

**Font:** 56 migracions SQL de `main` el 10/10/2026. **Estat:** inventari documental; no acredita l'estat físic de MySQL ni és un guió executable per a phpMyAdmin.

## 1. Bases de dades i propietat

| Sistema | DEV | TEST | PRE | Informació pròpia |
| --- | --- | --- | --- | --- |
| PAY/SIF | `sif_dev` | `sif_test` | `sif_pre` | Facturació fiscal nova, cobrament, Redsys, AEAT, incidències i auditoria |
| WEB | BD web DEV: nom per confirmar | BD web TEST: existència per confirmar | BD web PRE: nom per confirmar | Inscripcions, cursos, promocions, packs, regals, factures històriques |
| INTRANET | BD no productiva amb rol DEV | BD aïllada per a tests destructius si cal | BD no productiva amb rol PRE | Usuaris, rols, entitats, apartats i gestió administrativa |

**No són necessàriament nou bases físiques.** A `intranet-pre.prisma.cat` ja hi ha rols DEV/PRE que encaminen les operacions al PAY corresponent. Les BD físiques de WEB/INTRANET i la seva divisió encara s'han de verificar. No copiar tot l'esquema SIF a WEB/INTRANET.

## 2. PAY/SIF: taules de `main`

Els 56 fitxers SQL contenen **90 sentències CREATE TABLE** amb **87 noms diferents**, més ALTERs. A part, `MigrationRunner` crea la taula de ledger `sif_schema_migration` (88 noms diferents comptant el ledger). El catàleg **no és encara una definició final consolidada** pels conflictes de la secció 4.

| Àrea | Noms de taula |
| --- | --- |
| Fiscal, facturació i pagaments (14) | `factura`, `factura_linia`, `fiscal_sequence`, `fiscal_chain_state`, `factura_registres`, `factura_rectificacio`, `payment_transaction`, `payment_allocation`, `fact_rels`, `fiscal_queue`, `factura_documents`, `redsys_notifications`, `credit_balance`, `errors_verifactu` |
| Redsys (2) | `redsys_payment_intent`, `redsys_callback_queue` |
| Auditoria i control (21) | `sif_audit_event`, `payment_action_event`, `operational_event`, `billing_profile_history`, `course_change_event`, `enrollment_cancellation_event`, `factura_registre_control`, `aeat_submission_attempt`, `document_job`, `notification_outbox`, `notification_delivery_attempt`, `fiscal_document_access`, `sif_incident_action`, `sif_version`, `sif_declaration`, `fiscal_export`, `fiscal_export_access`, `reconciliation_run`, `reconciliation_item`, `backup_restore_evidence`, `fact_rels_context` |
| Operacions comercials (16) | `commercial_operation`, `commercial_operation_party`, `discount_validation`, `payment_link`, `commercial_operation_line`, `operation_line_invoice_link`, `capacity_reservation`, `discount_evidence`, `commercial_entitlement`, `commercial_entitlement_event`, `enrollment_import_run`, `enrollment_import_item`, `master_data_change_request`, `personal_data_change_request`, `electronic_invoice_delivery`, `academic_economic_state_event` |
| Control transversal (8) | `communication_consent`, `communication_consent_event`, `external_identity_link`, `identity_conflict_case`, `edition_lifecycle_event`, `edition_operation_impact`, `address_validation_case`, `academic_reconciliation_item` |
| Promoció JASOM (10) | `novice_promotion_grant`, `novice_promotion_code_outbox`, `novice_promotion_verified_recipient`, `novice_promotion_email_challenge`, `novice_promotion_application`, `novice_promotion_derived_balance`, `novice_promotion_derived_application`, `novice_promotion_application_transfer`, `novice_promotion_root_refund_review`, `novice_promotion_root_refund_recovery` |
| Worker AEAT (1) | `aeat_worker_state` |
| API i cobertura (2) | `internal_api_request`, `invoice_before_payment_coverage` |
| USOC (4) | `usoc_financing_case`, `enrollment_fund_movement`, `usoc_validation_decision`, `usoc_lifecycle_execution` |
| Versions SIF (2) | `sif_version_state`, `sif_version_activation` |
| Pagaments externs (1) | `payment_external_receipt_claim` |
| Canvis de curs (4) | `course_change_enrollment_lock`, `course_change_economic_movement`, `course_change_phase_event`, `course_change_fiscal_effect` |
| Baixes (2) | `enrollment_cancellation_case`, `enrollment_cancellation_case_revision` |

**Total: 87 taules diferents amb CREATE al `main`.**

### Camps i tipus de cada taula

- [Annex 1 — primeres 15 migracions](annex-schema-pay-migracions-1.md)
- [Annex 2 — següents 15 migracions](annex-schema-pay-migracions-2.md)
- [Annex 3 — següents 15 migracions](annex-schema-pay-migracions-3.md)
- [Annex 4 — últimes 11 migracions](annex-schema-pay-migracions-4.md)

Els annexos mostren els camps i tipus declarats a cada CREATE i vinculen tots els ALTERs originals. **No són un DDL final consolidat:** els ALTERs posteriors, claus, índexs i constraints es consulten als fitxers SQL originals.

## 3. Relacions centrals de PAY

```text
factura.UUID_FACTURA -> factura_linia.UUID_FACTURA
factura.UUID_FACTURA -> factura_registres.UUID_FACTURA
factura.UUID_FACTURA -> factura_documents.UUID_FACTURA
factura.UUID_FACTURA -> fiscal_queue.UUID_FACTURA
factura.UUID_FACTURA -> fact_rels.UUID_FACTURA
factura.UUID_FACTURA -> payment_allocation.UUID_FACTURA
payment_transaction.UUID_PAYMENT -> payment_allocation.UUID_PAYMENT
factura.UUID_FACTURA -> factura_rectificacio.(UUID_FACTURA_RECTIFICATIVA/UUID_FACTURA_RECTIFICADA)
```

Els enllaços WEB/INTRANET ↔ SIF són lògics per IDs estables o APIs, no per FKs físiques entre BD. Imports fiscals: DECIMAL; UUIDs complets; motor InnoDB.

## 4. Conflictes documentals bloquejants en `main`

| Taula | Primer CREATE | Segon CREATE | Risc |
| --- | --- | --- | --- |
| `course_change_event` | 2026_09_15_000003: `ID` PK, `UUID_CHANGE` UNIQUE | 2026_10_04_000035_add_course_change_orchestration: `UUID_EVENT` PK | Les taules noves referencien `UUID_EVENT`, absent de la primera definició: fallada de FK probable |
| `reconciliation_run` | 2026_09_15_000003: `ID BIGINT`, `IDEMPOTENCY_KEY VARCHAR(140)` | 2026_10_04_000035_add_tpv_reconciliation_ledger: `ID BIGINT UNSIGNED`, `IDEMPOTENCY_KEY VARCHAR(191)` | Diferències de tipus/longitud, índexs i nullabilitat |
| `reconciliation_item` | 2026_09_15_000003 | 2026_10_04_000035_add_tpv_reconciliation_ledger | Diferències en columnes `RESOLVED_*`, longituds, FKs i índexs |

El `CREATE TABLE IF NOT EXISTS` no converteix una definició anterior en la segona. **Abans de crear manualment aquestes tres taules cal fixar un model canònic i les migracions additives de compatibilitat.** No editar SQL que ja estigui registrat al ledger.

**PR pendents que encara no són `main`:** #320 (12 migracions UC-010 amb triggers i DDL delicat) i #313 (ledger/context `RELEASE_ID` AEAT). Exclosos de les 56 migracions de `main`.

## 5. WEB: schema existent, pendent de l'extracció real

Taules documentades: `inscripcions`, `factures`, `curs`, `descomptes`, `descomptes_grup`, `promocions`; també taules de regal/packs/codis encara per inventariar. UC-108 depèn a més de `amigable`, `reptes`, `inscripcions_reptes`, `mailing` i `params`.

Camps concrets coneguts: `inscripcions.IDPAG`, `FACTURA_RELACIONADA`, `A_PAGAR`, `PAGAMENT` i `factures.NUM_COMANDA`. **No hi ha SQL `CREATE TABLE` complet de WEB al repositori**: no afirmar tipus o claus d'altres camps sense exportar-ne l'estructura real. WEB conserva factures històriques; SIF emet les noves.

## 6. INTRANET: schema existent, pendent de l'extracció real

Taules documentades: `apartats`, `codis_errors_intranet`, `entitats`, `entitats_resp`, `funcionalitats`, `params`, `rols`, `usuaris`. Previstes o per verificar segons el cas d'ús: `notificacions`, `motiu_canvi`, `canvi_curs`, `baixa_inscripcio`, `reclamacio_pagament`.

Per al menú UC-009 es coneixen els camps `apartats.ID`, `ICONA`, `NOM`, `NIVELL`, `URL`, `ID_NIVELL_PARE`, `ROLS_VISUALITZAR`, `ORDRE`; s'hi afegeix **una fila**, no una taula AEAT. Les operacions fiscals de canvi/baixa ja tenen taules PAY; no duplicar-les a INTRANET sense necessitat real.

## 7. Inventari de només lectura amb phpMyAdmin

Per cada BD física existent WEB/INTRANET: **Exportar → Personalitzat → SQL → Només estructura**, incloent `CREATE TABLE`, índexs, FKs i triggers quan n'hi hagi. No enviar dades ni secrets.

Alternativament executar aquests SELECT dins la BD corresponent:

```sql
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
ORDER BY TABLE_NAME;

SELECT TABLE_NAME, ORDINAL_POSITION, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME, ORDINAL_POSITION;

SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL
ORDER BY TABLE_NAME, COLUMN_NAME;
```

## 8. Estat

- Inventari PAY/GitHub: **fet documentalment**; 87 noms + ledger, no revisat contra servidor real.
- Model WEB i INTRANET: **només taules i camps coneguts**, falta DDL real.
- Les tres col·lisions de CREATE en PAY i les PR candidates són **pendents de reconciliació**.
- No s'ha executat cap migració ni creat cap taula en cap BD durant aquest treball.