# Catàleg de bases de dades DEV / TEST / PRE — SIF Veri*Factu

**MODEL OBJECTIU (posterior als exports):** [arquitectura nova WEB/INTRA, imports DEV/PRE i transició futura](ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md). Si les quatre BDs continuen buides, l'opció recomanada és **82 WEB / 17 INTRA InnoDB**; l'alternativa antiga de 80/14 MyISAM és només per reproduir l'arquitectura legacy. Això no acredita cap import sobre el servidor.


**ACTUALITZACIÓ ESTRUCTURAL (exports reals del 10/10/2026):** Ja disposem del DDL de només estructura de `gestio` (**80 taules MyISAM**) i `intranet_prisma` (**14 taules MyISAM**). Les quatre BDs `web_dev`, `web_pre`, `intra_dev` i `intra_pre` estan **buides segons confirmació de la responsable**. S'han preparat quatre bootstraps exclusius per a cada destí a [BOOTSTRAP WEB/INTRANET](BOOTSTRAP-WEB-INTRANET-DEV-PRE-2026-10-10.md). **No s'han executat imports** ni verificat l'estat físic de cap dels quatre destins. Els esquemes de PAY/SIF es continuen gestionant per les seves migracions pròpies. Aquest DDL substitueix el supòsit anterior que no hi havia estructura WEB/INTRANET, però no substitueix la validació de dades ni permisos.


**Criteri funcional per a les tres col·lisions de CREATE:** [contractes canònics i tractament històric](CONTRACTES-CANONICS-CANVI-CURS-I-CONCILIACIO-2026-10-10.md). El canvi de curs utilitza `UUID_EVENT` i preserva el registre `UUID_CHANGE` com a històric; TPV utilitza la definició de setembre amb `RESOLVED_BY`/`RESOLVED_AT` i totes les FK. Cap dada de host MySQL ha estat verificada.


**Inventari físic preparat:** [procediment phpMyAdmin i migracions](PROCEDIMENT-INVENTARI-FISIC-I-MIGRACIONS-2026-10-10.md), amb consultes SELECT-only per als 10 esquemes, gate de col·lisions i matriu de proves. Sense resultats MySQL exportats, les estructures físiques resten NO VERIFICADES.


**Font:** 56 migracions SQL de `main` el 10/10/2026. **Estat:** inventari documental; no acredita l'estat físic de MySQL ni és un guió executable per a phpMyAdmin.

## 1. Bases de dades físiques confirmades (10/10/2026)

| Sistema | DEV | TEST | PRE | PROD | Informació pròpia |
| --- | --- | --- | --- | --- | --- |
| PAY/SIF | `sif_dev` | `sif_test` | `sif_pre` | `factures` | Facturació fiscal, cobrament, Redsys, AEAT, incidències i auditoria |
| WEB/ecommerce | `web_dev` | **No hi ha BD WEB TEST declarada** | `web_pre` | `gestio` | Inscripcions, cursos, promocions, packs, regals i factures històriques |
| INTRANET | `intra_dev` | **No hi ha BD INTRANET TEST declarada** | `intra_pre` | `intranet_prisma` | Usuaris, rols, entitats, apartats i gestió administrativa |

**Total: 10 bases de dades identificades**: quatre PAY/SIF, tres WEB i tres INTRANET. `sif_ptre` és una grafia incorrecta: el nom confirmat és `sif_pre`. No es creen esquemes WEB/INTRANET TEST ficticis a partir de la matriu. Les BDs de fixtures locals (`sif_legacy_test`, `sif_legacy_intranet_test`) poden existir durant les proves sense formar part d'aquests deu noms.

**Abast de la confirmació:** nomenclatura informada per la responsable del projecte; **no certifica** existència física, esquema, permisos, dades ni variables desplegades als servidors. Cal contrastar `SELECT DATABASE()`, usuari efectiu i `information_schema` en cada entorn abans de migrar. `factures` (SIF PROD) no és la taula `gestio.factures` (WEB legacy). Les referències històriques `web.factures` o `dades_fiscals.factura` s'han d'interpretar com a notació lògica quan així s'indiqui, no com a DSN físic.

**Topologia d'host/rol:** la diferenciació DEV/PRE per rol de la intranet no garanteix per si sola selecció real de `intra_dev` i `intra_pre`. Validar connexions tant d'intranet com de PAY; cap test destructiu contra PROD. Les connexions a BD, HMAC i secrets han de quedar fora de Git. Guia de desplegament: [entorns SIF](../../sif/config/ENVIRONMENTS.md).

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

Per cada BD física existent WEB/INTRANET (`web_dev`, `web_pre`, `gestio`, `intra_dev`, `intra_pre`, `intranet_prisma`), després de comprovar la connexió i els permisos: **Exportar → Personalitzat → SQL → Només estructura**, incloent `CREATE TABLE`, índexs, FKs i triggers quan n'hi hagi. No enviar dades ni secrets.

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

El [registre de coherència documental](CONTROL-COHERENCIA-BD-2026-10-10.md) detalla els fitxers actualitzats, els límits d'aquesta revisió i les verificacions físiques pendents.


- Inventari PAY/GitHub: **fet documentalment**; 87 noms + ledger, no revisat contra servidor real.
- Noms WEB/INTRANET: **confirmats documentalment**; models **només amb taules i camps coneguts**, falta DDL real.
- Les tres col·lisions de CREATE en PAY i les PR candidates són **pendents de reconciliació**.
- No s'ha executat cap migració ni creat cap taula en cap BD durant aquest treball.