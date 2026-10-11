# Diccionari funcional de les taules PAY/SIF — sif_dev

**Tall documental:** 11/10/2026. **Font:** SQL de les 60 migracions en `sif/database/migrations/`, bootstrap de la branca `docs/sql-bootstrap-sif-dev-2026-10-11` i definicions de `main` observades en aquest tall. **Estat:** inventari funcional del DDL versionat; **NO acredita taules físiques, dades, càrrega de seeds, cobertura E2E ni desplegament real**. Les funcions descrites són responsabilitats de disseny derivades del DDL; cal verificar quin codi PHP escriu/llegeix cada taula abans de certificar-la com a operativa.

## Com interpretar el recompte

- **89 noms de taula diferents** al bootstrap, incloent-hi `sif_schema_migration`, que el runner crea fora dels SQL originals. El CSV d'inventari del 10/10 (87) no comptava aquesta taula ni la nova `enrollment_fund_movement_provenance`.
- **No són necessàriament 89 taules físiques després del bootstrap**: `course_change_event` de setembre es renomena a `course_change_event_legacy_20260915` abans que es creï l'actual `course_change_event`; així, en instal·lació nova també es conserva la taula arxivada. El recompte físic s'ha de verificar en `information_schema`.
- `reconciliation_run` i `reconciliation_item` tenen un segon `CREATE IF NOT EXISTS` amb contracte divergent; **preval el primer CREATE de setembre** a la cadena aprovada. No interpretar-los com dues taules noves o un ALTER.
- WEB, INTRANET i SIF poden tenir noms semblants però no comparteixen propietat. La base fiscal en desenvolupament és `sif_dev`; els ID legacy intersistema **no són FKs MySQL automàtiques**.
- Els SQL de PR encara no integrades o canviades després d'aquest tall poden ampliar el catàleg. No s'ha provat el desplegament de `sif_dev` ni la compatibilitat amb un schema parcial.

## Principi de separació: documents fiscals, diners i matrícula

```text
WEB / INTRANET: inscripció i context comercial
        ↓ referències externes + idempotència
commercial_operation ──→ factura ──→ factura_linia
        │                      ├──→ factura_registres ─→ fiscal_queue ─→ AEAT
        │                      ├──→ factura_documents
        │                      └──→ factura_rectificacio (vincle fiscal)
        └──→ payment_transaction ──→ payment_allocation ─→ factura
                          └──→ enrollment_fund_movement
                                       └──→ enrollment_fund_movement_provenance
credit_balance: saldo pendent ≠ ingrés ≠ factura ≠ devolució
```

Les fletxes expressen **relacions de negoci**, no necessàriament FKs directes. Una **rectificativa no és una transferència bancària**, una **devolució no rectifica per si sola una factura**, i una **conciliació no crea cobraments**. La determinació fiscal requereix una decisió funcional acreditada segons el cas d'ús.

## Catàleg de les 89 taules

**Llegenda:** «FK declarades» només mostra referències presents al `CREATE TABLE` original; les FKs, columnes, índexs o estats afegits més tard via `ALTER` s'han de consultar als SQL originals i annexos. Una casella «—» **no prova absència de relacions lògiques**.

### 1. Facturació i fiscalitat (11)

| Taula | Per què existeix / què registra | FK declarades d'origen | Migració que la crea |
|---|---|---|---|
| `factura` | Capçalera fiscal: destinatari, número de sèrie, dates, totals, tipus i estats de factura/cobrament/AEAT. | — | [`2026_06_02_000001_create_sif_core.sql`](../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) |
| `factura_linia` | Conceptes, quantitats, descomptes, bases i impostos detallats de cada factura. | `factura` | [`2026_06_02_000001_create_sif_core.sql`](../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) |
| `factura_rectificacio` | Relació entre factura rectificativa i factures rectificades, amb motiu i modalitat; no és cap devolució bancària. | `factura` | [`2026_06_02_000001_create_sif_core.sql`](../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) |
| `factura_registres` | Registres fiscals encadenats amb payload, XML, hash i estat AEAT; no equivalen al PDF de la factura. | `factura` | [`2026_06_02_000001_create_sif_core.sql`](../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) |
| `factura_registre_control` | Context de subsanacions, rebutjos previs i accions fiscals, amb vincle al registre precedent. | `factura_registres` | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `fiscal_sequence` | Comptador de numeració única per sèrie i exercici. | — | [`2026_06_02_000001_create_sif_core.sql`](../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) |
| `fiscal_chain_state` | Punt de control del darrer ordre i hash de la cadena fiscal. | — | [`2026_06_02_000001_create_sif_core.sql`](../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) |
| `fiscal_queue` | Cua d'enviament AEAT amb estats, intents, bloquejos i reintents. | `factura` | [`2026_06_02_000001_create_sif_core.sql`](../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) |
| `aeat_submission_attempt` | Evidència de cada comunicació AEAT: petició, resposta, CSV, temps i errors. | `factura_registres`, `fiscal_queue` | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `aeat_worker_state` | Coordinació temporal del worker AEAT i següent enviament permès. | — | [`2026_09_23_000008_add_aeat_flow_control.sql`](../../sif/database/migrations/2026_09_23_000008_add_aeat_flow_control.sql) |
| `errors_verifactu` | Registre d'incidències fiscals/operatives que requereixen seguiment i resolució. | — | [`2026_06_02_000001_create_sif_core.sql`](../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) |

### 2. Documents, lliurament i custòdia (7)

| Taula | Per què existeix / què registra | FK declarades d'origen | Migració que la crea |
|---|---|---|---|
| `factura_documents` | Inventari de documents fiscals generats i custodiats, hash, format i referència d'emmagatzematge. | `factura` | [`2026_06_02_000001_create_sif_core.sql`](../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) |
| `document_job` | Cua de treball per generar documents fiscals de forma idempotent, amb intents i resultat. | `factura`, `factura_documents` | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `electronic_invoice_delivery` | Control del format/canal/destinatari i evidència de lliurament de factura electrònica. | `factura`, `factura_documents` | [`2026_09_16_000005_add_operation_lifecycle_tables.sql`](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql) |
| `fiscal_document_access` | Traça de consulta, visualització i descàrrega de documents fiscals. | `factura_documents`, `factura` | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `fiscal_export` | Sol·licituds i fitxers d'exportació fiscal, amb filtres, estat i hash. | — | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `fiscal_export_access` | Auditoria dels accessos a una exportació fiscal. | `fiscal_export` | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `backup_restore_evidence` | Evidències de còpies de seguretat, restauracions, integritat i responsables. | — | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |

### 3. Pagaments, Redsys i origen dels diners (13)

| Taula | Per què existeix / què registra | FK declarades d'origen | Migració que la crea |
|---|---|---|---|
| `payment_transaction` | Moviment monetari registrat: cobrament/devolució segons el tipus, import, mètode, dates i referència externa. | — | [`2026_06_02_000001_create_sif_core.sql`](../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) |
| `payment_allocation` | Distribució de l'import d'una transacció entre les factures a les quals s'imputa. | `payment_transaction`, `factura` | [`2026_06_02_000001_create_sif_core.sql`](../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) |
| `payment_action_event` | Historial d'accions, transicions, actor i resultat d'un pagament. | `payment_transaction` | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `payment_external_receipt_claim` | Bloqueig de referències de rebuts externs perquè no es puguin reclamar dues vegades. | `payment_transaction` | [`2026_10_04_000033_add_payment_external_receipt_claim.sql`](../../sif/database/migrations/2026_10_04_000033_add_payment_external_receipt_claim.sql) |
| `redsys_payment_intent` | Intenció de cobrament Redsys amb ordre, import esperat, inscripció/origen i estat. | — | [`2026_06_19_000002_create_redsys_payment_intent.sql`](../../sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql) |
| `redsys_notifications` | Callbacks i notificacions Redsys rebuts, signatura, ordre, resposta i dades originals. | — | [`2026_06_02_000001_create_sif_core.sql`](../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) |
| `redsys_callback_queue` | Cua idempotent de processament i reintents de notificacions Redsys. | `redsys_notifications`, `redsys_payment_intent` | [`2026_06_19_000003_create_redsys_callback_queue.sql`](../../sif/database/migrations/2026_06_19_000003_create_redsys_callback_queue.sql) |
| `payment_link` | Enllaç temporal/token per cobrar una operació, revocable i amb caducitat. | `commercial_operation`, `payment_link` | [`2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql`](../../sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql) |
| `reconciliation_run` | Capçalera d'una conciliació TPV o bancària, amb hash d'entrada, estat i resum. | — | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `reconciliation_item` | Línies i diferències detectades durant la conciliació, incloses accions de resolució. | `reconciliation_run`, `factura`, `payment_transaction` | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `credit_balance` | Saldo disponible o dret econòmic d'un titular, relacionable amb factures originals/rectificatives. | — | [`2026_06_02_000001_create_sif_core.sql`](../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) |
| `enrollment_fund_movement` | Traça de com es traslladen, assignen, reverteixen o surten fons entre inscripcions. | `payment_transaction`, `factura`, `factura_linia`, `commercial_operation`, `enrollment_fund_movement` | [`2026_09_30_000030_add_enrollment_fund_movement.sql`](../../sif/database/migrations/2026_09_30_000030_add_enrollment_fund_movement.sql) |
| `enrollment_fund_movement_provenance` | Cadena d'origen dels fons: moviment font, moviment destí, relació i import. | `enrollment_fund_movement` | [`2026_10_08_000002_add_enrollment_fund_provenance.sql`](../../sif/database/migrations/2026_10_08_000002_add_enrollment_fund_provenance.sql) |

### 4. Venda, preus, participants i avantatges (10)

| Taula | Per què existeix / què registra | FK declarades d'origen | Migració que la crea |
|---|---|---|---|
| `commercial_operation` | Expedient d'una operació comercial abans/durant la facturació, amb preus, estat i snapshots. | `factura`, `payment_transaction` | [`2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql`](../../sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql) |
| `commercial_operation_line` | Detall dels productes/participants i càlcul econòmic i fiscal de cada operació. | `commercial_operation`, `commercial_operation_line` | [`2026_09_16_000005_add_operation_lifecycle_tables.sql`](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql) |
| `commercial_operation_party` | Persones i entitats de l'operació segons el seu rol (participant, pagador, beneficiari, etc.). | `commercial_operation` | [`2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql`](../../sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql) |
| `operation_line_invoice_link` | Correspondència entre línies de l'operació comercial i línies facturades. | `commercial_operation_line`, `factura_linia` | [`2026_09_16_000005_add_operation_lifecycle_tables.sql`](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql) |
| `discount_validation` | Validació d'un descompte i les seves regles, beneficiari, resultat i justificants. | `commercial_operation` | [`2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql`](../../sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql) |
| `discount_evidence` | Documents justificatius de descomptes, hashes i política de retenció. | `discount_validation` | [`2026_09_16_000005_add_operation_lifecycle_tables.sql`](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql) |
| `capacity_reservation` | Reserva/espera de places vinculada a l'operació, amb caducitat i estat. | `commercial_operation`, `commercial_operation_line` | [`2026_09_16_000005_add_operation_lifecycle_tables.sql`](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql) |
| `commercial_entitlement` | Dret comercial (bo/promoció/avantatge) amb titular, import, vigència i consum. | `commercial_operation` | [`2026_09_16_000005_add_operation_lifecycle_tables.sql`](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql) |
| `commercial_entitlement_event` | Esdeveniments de concessió, reserva, ús i cancel·lació d'un dret comercial. | `commercial_entitlement`, `commercial_operation` | [`2026_09_16_000005_add_operation_lifecycle_tables.sql`](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql) |
| `academic_economic_state_event` | Relació entre esdeveniments econòmics i canvis d'accés/estat acadèmic de l'alumne. | `commercial_operation` | [`2026_09_16_000005_add_operation_lifecycle_tables.sql`](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql) |

### 5. Canvi de curs i baixa (8)

| Taula | Per què existeix / què registra | FK declarades d'origen | Migració que la crea |
|---|---|---|---|
| `course_change_event` | Expedient central de canvi de curs, decisions econòmica/fiscal, origen, destí, estat i idempotència. | `course_change_event` | [`2026_10_04_000035_add_course_change_orchestration.sql`](../../sif/database/migrations/2026_10_04_000035_add_course_change_orchestration.sql) |
| `course_change_enrollment_lock` | Serialització/bloqueig per evitar dos canvis simultanis de la mateixa inscripció. | — | [`2026_10_04_000035_add_course_change_orchestration.sql`](../../sif/database/migrations/2026_10_04_000035_add_course_change_orchestration.sql) |
| `course_change_economic_movement` | Moviments/decisions econòmiques del canvi de curs i el seu estat. | `course_change_event` | [`2026_10_04_000035_add_course_change_orchestration.sql`](../../sif/database/migrations/2026_10_04_000035_add_course_change_orchestration.sql) |
| `course_change_fiscal_effect` | Resultat fiscal del canvi, relacionant factura original, rectificativa i reemissió. | `course_change_event`, `factura` | [`2026_10_04_000035_add_course_change_orchestration.sql`](../../sif/database/migrations/2026_10_04_000035_add_course_change_orchestration.sql) |
| `course_change_phase_event` | Historial de fases executades i resultat de cada pas del canvi de curs. | `course_change_event` | [`2026_10_04_000035_add_course_change_orchestration.sql`](../../sif/database/migrations/2026_10_04_000035_add_course_change_orchestration.sql) |
| `enrollment_cancellation_case` | Expedient de baixa amb petició, snapshots, decisió, revisió i resultat. | — | [`2026_10_04_000035_add_enrollment_cancellation_case.sql`](../../sif/database/migrations/2026_10_04_000035_add_enrollment_cancellation_case.sql) |
| `enrollment_cancellation_case_revision` | Versions de decisions de baixa per mantenir la traçabilitat de canvis d'aprovació. | `enrollment_cancellation_case` | [`2026_10_04_000037_add_cancellation_decision_revision.sql`](../../sif/database/migrations/2026_10_04_000037_add_cancellation_decision_revision.sql) |
| `enrollment_cancellation_event` | Resultat de la baixa: retorn de diners, crèdit, decisió fiscal i factures/pagaments associats. | `operational_event`, `factura`, `payment_transaction`, `credit_balance` | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |

### 6. USOC (3)

| Taula | Per què existeix / què registra | FK declarades d'origen | Migració que la crea |
|---|---|---|---|
| `usoc_financing_case` | Expedient de finançament compartit alumne-entitat USOC; dues factures i dos estats de cobrament. | `factura` | [`2026_09_30_000029_add_usoc_financing_case.sql`](../../sif/database/migrations/2026_09_30_000029_add_usoc_financing_case.sql) |
| `usoc_lifecycle_execution` | Orquestració de canvis o anul·lacions USOC, peticions, plans, passos i resultat. | — | [`2026_10_02_000032_add_usoc_lifecycle_execution.sql`](../../sif/database/migrations/2026_10_02_000032_add_usoc_lifecycle_execution.sql) |
| `usoc_validation_decision` | Decisió de validació USOC i sincronització del camp legacy de descompte/finançament. | — | [`2026_09_30_000031_add_usoc_validation_decision.sql`](../../sif/database/migrations/2026_09_30_000031_add_usoc_validation_decision.sql) |

### 7. Promoció docent novell (10)

| Taula | Per què existeix / què registra | FK declarades d'origen | Migració que la crea |
|---|---|---|---|
| `novice_promotion_grant` | Concessió i saldo del benefici inicial associat a un dret comercial i a l'operació d'origen. | `commercial_entitlement`, `commercial_operation`, `discount_validation`, `factura` | [`2026_09_22_000008_add_novice_promotion_grant.sql`](../../sif/database/migrations/2026_09_22_000008_add_novice_promotion_grant.sql) |
| `novice_promotion_verified_recipient` | Destinatari validat del benefici promocional i evidència de verificació. | `commercial_entitlement` | [`2026_09_23_000010_add_novice_promotion_delivery_attempt.sql`](../../sif/database/migrations/2026_09_23_000010_add_novice_promotion_delivery_attempt.sql) |
| `novice_promotion_code_outbox` | Cua de lliurament del codi promocional, amb xifrat/versió de clau i intents. | `commercial_entitlement` | [`2026_09_23_000009_add_novice_promotion_code_outbox.sql`](../../sif/database/migrations/2026_09_23_000009_add_novice_promotion_code_outbox.sql) |
| `novice_promotion_email_challenge` | Repte per confirmar la titularitat del correu abans de lliurar el benefici. | `commercial_entitlement` | [`2026_09_23_000011_add_novice_promotion_email_challenge.sql`](../../sif/database/migrations/2026_09_23_000011_add_novice_promotion_email_challenge.sql) |
| `novice_promotion_application` | Aplicació/reserva del benefici a una operació o factura de destí. | `novice_promotion_grant`, `commercial_operation`, `factura` | [`2026_09_25_000012_add_novice_promotion_application.sql`](../../sif/database/migrations/2026_09_25_000012_add_novice_promotion_application.sql) |
| `novice_promotion_derived_balance` | Saldo promocional derivat quan el benefici es trasllada a un altre curs. | `novice_promotion_grant`, `novice_promotion_derived_balance`, `novice_promotion_application`, `commercial_operation`, `factura` | [`2026_09_25_000013_add_novice_promotion_lineage.sql`](../../sif/database/migrations/2026_09_25_000013_add_novice_promotion_lineage.sql) |
| `novice_promotion_derived_application` | Consum d'un saldo derivat en una operació posterior. | `novice_promotion_derived_balance`, `novice_promotion_grant`, `commercial_operation`, `factura` | [`2026_09_25_000013_add_novice_promotion_lineage.sql`](../../sif/database/migrations/2026_09_25_000013_add_novice_promotion_lineage.sql) |
| `novice_promotion_application_transfer` | Traça del trasllat promocional entre aplicacions, amb eventual rectificativa. | `novice_promotion_grant`, `novice_promotion_application`, `novice_promotion_derived_application`, `novice_promotion_application_transfer`, `commercial_operation`, `factura` | [`2026_09_25_000013_add_novice_promotion_lineage.sql`](../../sif/database/migrations/2026_09_25_000013_add_novice_promotion_lineage.sql) |
| `novice_promotion_root_refund_review` | Aprovació/revisió d'una devolució de l'origen amb beneficis ja consumits. | `novice_promotion_grant`, `commercial_operation` | [`2026_09_27_000021_add_novice_root_refund_review.sql`](../../sif/database/migrations/2026_09_27_000021_add_novice_root_refund_review.sql) |
| `novice_promotion_root_refund_recovery` | Imports o beneficis derivats que cal recuperar/resoldre per tancar la devolució arrel. | `novice_promotion_root_refund_review`, `novice_promotion_grant`, `commercial_operation` | [`2026_09_27_000022_add_novice_root_refund_recovery_items.sql`](../../sif/database/migrations/2026_09_27_000022_add_novice_root_refund_recovery_items.sql) |

### 8. Relacions i identitats entre sistemes (7)

| Taula | Per què existeix / què registra | FK declarades d'origen | Migració que la crea |
|---|---|---|---|
| `fact_rels` | Relacions del SIF entre UUID de factura i referències d'inscripció/origen legacy, línia i pagament. | `factura`, `factura_linia` | [`2026_06_02_000001_create_sif_core.sql`](../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) |
| `fact_rels_context` | Justificació i visibilitat del vincle anterior i esdeveniment operacional que l'explica. | `fact_rels`, `operational_event` | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `invoice_before_payment_coverage` | Cobertura d'una factura emesa abans de cobrar, per impedir facturació duplicada d'una inscripció. | `factura` | [`2026_09_29_000009_guard_uc004_inscription_coverage.sql`](../../sif/database/migrations/2026_09_29_000009_guard_uc004_inscription_coverage.sql) |
| `external_identity_link` | Pont entre la identitat lògica i els identificadors dels sistemes externs/legacy. | — | [`2026_09_16_000006_add_cross_system_control_tables.sql`](../../sif/database/migrations/2026_09_16_000006_add_cross_system_control_tables.sql) |
| `identity_conflict_case` | Expedient per resoldre identitats contradictòries entre sistemes. | — | [`2026_09_16_000006_add_cross_system_control_tables.sql`](../../sif/database/migrations/2026_09_16_000006_add_cross_system_control_tables.sql) |
| `address_validation_case` | Validació i normalització d'adreces amb evidència de la propagació dels canvis. | `commercial_operation` | [`2026_09_16_000006_add_cross_system_control_tables.sql`](../../sif/database/migrations/2026_09_16_000006_add_cross_system_control_tables.sql) |
| `academic_reconciliation_item` | Diferències de matrícula/estat acadèmic detectades entre sistemes durant una conciliació. | `reconciliation_run`, `commercial_operation` | [`2026_09_16_000006_add_cross_system_control_tables.sql`](../../sif/database/migrations/2026_09_16_000006_add_cross_system_control_tables.sql) |

### 9. Missatges i consentiments (4)

| Taula | Per què existeix / què registra | FK declarades d'origen | Migració que la crea |
|---|---|---|---|
| `notification_outbox` | Cua de comunicacions transaccionals amb plantilla, destinatari, estat i idempotència. | `factura`, `payment_transaction` | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `notification_delivery_attempt` | Resultat de cada intent de lliurament d'una notificació. | `notification_outbox` | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `communication_consent` | Estat vigent dels consentiments per finalitat i canal, amb base legal i versió d'avís. | — | [`2026_09_16_000006_add_cross_system_control_tables.sql`](../../sif/database/migrations/2026_09_16_000006_add_cross_system_control_tables.sql) |
| `communication_consent_event` | Historial de concessió, modificació o retirada de consentiments. | `communication_consent` | [`2026_09_16_000006_add_cross_system_control_tables.sql`](../../sif/database/migrations/2026_09_16_000006_add_cross_system_control_tables.sql) |

### 10. Edicions, importacions i dades (6)

| Taula | Per què existeix / què registra | FK declarades d'origen | Migració que la crea |
|---|---|---|---|
| `edition_lifecycle_event` | Esdeveniments de vida d'una edició de curs, amb canvis d'estat i efectes. | — | [`2026_09_16_000006_add_cross_system_control_tables.sql`](../../sif/database/migrations/2026_09_16_000006_add_cross_system_control_tables.sql) |
| `edition_operation_impact` | Impacte d'un canvi d'edició sobre reserves/operacions i les accions requerides. | `edition_lifecycle_event`, `commercial_operation`, `capacity_reservation` | [`2026_09_16_000006_add_cross_system_control_tables.sql`](../../sif/database/migrations/2026_09_16_000006_add_cross_system_control_tables.sql) |
| `enrollment_import_run` | Execució completa d'una importació d'inscripcions, origen, hash i recompte de files. | — | [`2026_09_16_000005_add_operation_lifecycle_tables.sql`](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql) |
| `enrollment_import_item` | Resultat i incidències de cada fila d'una importació d'inscripcions. | `enrollment_import_run`, `commercial_operation` | [`2026_09_16_000005_add_operation_lifecycle_tables.sql`](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql) |
| `master_data_change_request` | Peticions versionades de canvi de dades mestres amb impacte sobre operacions obertes. | — | [`2026_09_16_000005_add_operation_lifecycle_tables.sql`](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql) |
| `personal_data_change_request` | Peticions de canvi de dades personals i propagació controlada als sistemes. | — | [`2026_09_16_000005_add_operation_lifecycle_tables.sql`](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql) |

### 11. Auditoria i control del SIF (10)

| Taula | Per què existeix / què registra | FK declarades d'origen | Migració que la crea |
|---|---|---|---|
| `operational_event` | Fet de negoci auditable amb efectes fiscals/econòmics i snapshots abans/després. | `factura`, `payment_transaction` | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `sif_audit_event` | Registre transversal de petició, actor, acció, resultat, correlació i evidència. | — | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `sif_incident_action` | Històric de tractament, assignació i resolució d'una incidència. | `errors_verifactu` | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `internal_api_request` | Control anti-replay de peticions internes autenticades, amb hash, actor, ruta i data. | — | [`2026_09_29_000009_add_internal_api_replay_guard.sql`](../../sif/database/migrations/2026_09_29_000009_add_internal_api_replay_guard.sql) |
| `sif_version` | Versió declarada del programari SIF, commit i empremtes de codi/configuració. | — | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `sif_version_state` | Punter únic a la versió activa del SIF. | `sif_version` | [`2026_10_03_000001_add_uc010_version_governance.sql`](../../sif/database/migrations/2026_10_03_000001_add_uc010_version_governance.sql) |
| `sif_version_activation` | Històric immutable d'activacions, autoritzacions, backup i evidència de runtime. | `sif_version`, `sif_declaration`, `backup_restore_evidence` | [`2026_10_03_000001_add_uc010_version_governance.sql`](../../sif/database/migrations/2026_10_03_000001_add_uc010_version_governance.sql) |
| `sif_declaration` | Document/estat de la declaració responsable associada a una versió. | `sif_version` | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `billing_profile_history` | Versions de les dades fiscals de facturació de cada subjecte, sense perdre dades anteriors. | — | [`2026_09_15_000003_add_functional_audit_control.sql`](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) |
| `sif_schema_migration` | Registre tècnic dels noms i hashes de migracions aplicades; no és una entitat de negoci. | — | Runner/paquet bootstrap |

## Taules que semblen duplicades i per què no fusionar-les sense proves

| Parella | Diferència funcional |
|---|---|
| `factura` / `factura_registres` | La factura és el document mercantil/fiscal; el registre és la comunicació/empremta tributària. |
| `factura_rectificacio` / `payment_transaction` | La primera representa una relació fiscal, la segona un moviment monetari real. |
| `payment_transaction` / `payment_allocation` | Una transacció pot aplicar-se a diverses factures; una factura pot acumular diverses assignacions. |
| `payment_allocation` / `enrollment_fund_movement` | La primera relaciona pagaments amb factures, la segona explica la destinació i les transferències dels fons entre inscripcions. |
| `enrollment_fund_movement` / `enrollment_fund_movement_provenance` | La primera descriu què ha passat; la segona en conserva la procedència econòmica entre moviments. |
| `redsys_notifications` / `redsys_callback_queue` | Entrada signada del proveïdor vs feina de processament/reintents. |
| `document_job` / `factura_documents` | Treball de generar un fitxer vs document ja custodiat. |
| `course_change_event` / `course_change_phase_event` | Expedient principal vs evidència detallada de fases. |
| `sif_audit_event` / `operational_event` | Auditoria transversal tècnica vs fets de negoci amb impacte econòmic/fiscal. |
| `commercial_entitlement` / `novice_promotion_grant` | Model genèric de drets comercials vs extensió específica del benefici de docent novell. |

## Decisions específiques del projecte que cal preservar

1. **Factures antigues:** la importació de `gestio.factures` a taules SIF encara necessita mapping i migració explícits. No enviar registres històrics a l'AEAT com si fossin noves emissions; separar el règim historic/NO_VERIFACTU amb una estratègia validada de valors i constraints.
2. **Pont WEB–SIF:** la taula WEB `fact_rels` simplificada per relacionar factura amb una o més inscripcions no té el mateix contracte que `sif_dev.fact_rels`, que inclou `SOURCE_TYPE`, `SOURCE_ID`, `ID_FACTURA_LINIA`, `IDPAG` i `DS_ORDER`. Cal definir el mapping de manera explícita, no sincronitzar-les per `INSERT SELECT *`.
3. **Canvi de curs:** `course_change_event_legacy_20260915` conserva decisions històriques; la nova `course_change_event` orquestra els passos i és el contracte canònic executable. No eliminar l'arxiu sense auditoria d'usos/retenció.
4. **USOC i decisions fiscals:** `usoc_validation_decision` versa sobre validació USOC/estat legacy, no acredita per si sola una **decisió UC-074 de classificació fiscal per a cadascuna de les dues factures**.
5. **Devolució vs rectificació:** una devolució requereix traça de pagament i destí dels fons; una rectificació requereix factura rectificativa i classificació fiscal. Poden coexistir, però ni l'una ni l'altra impliquen automàticament l'altra.
6. **Retenció i privacitat:** els `JSON`, evidències, emails, hashes i documents fiscals requereixen política d'accés, minimització i conservació; el DDL no demostra compliment jurídic per si sol.

## Validació pendent abans de certificar «necessària» o «operativa» una taula

- **DDL físic:** consultar `information_schema.TABLES`, `COLUMNS`, `STATISTICS`, `KEY_COLUMN_USAGE`, `TRIGGERS` a `sif_dev` i comparar amb les migracions i el ledger. No desplegar només pel fet de veure la taula al catàleg.
- **Consumers reals:** verificar repositoris/serveis PHP que escriuen i consulten cada taula; marcar `DOCUMENTADA`, `IMPLEMENTADA`, `VERIFICADA DEV`, `TEST/PRE` i `PENDENT`. Aquest document només és `DOCUMENTADA`.
- **FK i compatibilitat:** comprovar FKs després dels ALTER, tipus, unicitat, `NULL`, `CHECK`, triggers, idempotència i estats reals. Els `SOURCE_ID` legacy travessen sistemes i han de validar-se a nivell de servei.
- **Integritat financera:** demostrar que cada entrada de diners pot seguir-se per `payment_transaction`, `payment_allocation`, fons per inscripció, crèdits i eventual sortida/devolució, **sense comptabilitzar dues vegades el mateix import**.
- **Integritat fiscal:** provar ordinàries, rectificatives per diferència/substitució, reemborsaments, subsanacions, rebuigs, factures abans de pagar, entitat/alumne USOC i migració de legacy.
- **No esborrar per similitud de noms:** la retirada o fusió de taules requereix revisió d'ús al codi, dades preexistents, retenció, migració reversible i aprovació funcional/fiscal.


## Annex: taules previstes que NO formen part dels 89 noms de la baseline

**Revisió del 11/10/2026. Estat = discrepància entre disseny/Trello i DDL, no autorització de desplegament.**

| Taula del disseny inicial | Base de dades i situació documentada | Què existeix al model actual | Decisió/acció pendent |
|---|---|---|---|
| `notificacions` (també citada com `NOTIFICATIONS`) | **INTRANET**: prevista explícitament al model 05 i a Trello, però **absent** del SQL `intra_dev_greenfield_2026-10-10.sql` i de les migracions INTRANET del tall. La seva absència no prova res sobre una BD física sense inventari. | A SIF existeixen `errors_verifactu`, `sif_incident_action`, `notification_outbox` i `notification_delivery_attempt`; cadascuna té un altre propòsit. | Afegir safata d'avisos operatius i avaluar estat per usuari, rols, destinatari i referència a l'incident original; migració i prova en DEV. |
| `notificacions_usuaris` | Proposta de desnormalització de lectura per múltiples destinataris, **no present al DDL** i no certificada com a decisió física aprovada. | La `notification_outbox` de SIF registra destinataris de missatges però no estat de lectura a intranet. | Confirmar necessitat d'estat per usuari (`LLEGIDA`, `DESCARTADA`, etc.) per la safata. |
| `factura_log` | **Legacy fiscal**: l'històric de decisions cita la BD fiscal parcial amb aquesta taula; absent de les 60 migracions i del bootstrap SIF actual. La base antiga física i els seus camps encara requereixen inventari. | `sif_audit_event` (auditoria transversal), `operational_event` (esdeveniment de negoci), `factura_registres` / `factura_registre_control` (cadena fiscal i controls), i altres logs específics. | Determinar si els events de `factura_log` ja tenen cobertura, si cal importar-los a un event append-only o conservar-los històrics. **No DROP** ni migració sense mapping/evidència. |
| `session_log` / `reg_pagament` | Altres taules legacy citades conjuntament amb `factura_log`; fora de la baseline nova. | Logs/auditories de sessió/accions i pagaments/RedSys modelats per entitats diferents. | Anàlisi de custòdia, retenció, consultes i imports històrics per separat; no confondre amb taules noves. |

### Diferenciació operativa de notificacions

- **Incidència autoritativa SIF:** `errors_verifactu` i accions a `sif_incident_action`. Una incidència pot originar diversos avisos, però no se'n duplica l'expedient fiscal.
- **Lliurament de missatges:** `notification_outbox` i `notification_delivery_attempt` — estat d'enviament i reintents; no són una safata «vista/llegida» per a cada usuari.
- **Safata INTRANET / panell SIF:** `notificacions` (pendent) amb origen, referència segura, gravetat, estat i control d'accés, compartint la mateixa causa quan es mostra en tots dos panells.
- **Lectura per usuari:** possible `notificacions_usuaris` si un avís es mostra a múltiples rols o destinataris. La marca global `LLEGIDA` del DDL orientatiu de 2026-06 **no pot representar correctament més d'un destinatari**.

### Disseny existent, verificació i Trello

- [Model de BD amb `CREATE TABLE notificacions` orientatiu](../../documentacio-pendent-validacio/04-estat-final/05-model-bd-sif.md) (secció 9.1). No és una migració aplicada.
- [Decisió a Trello: crear una nova taula a INTRANET](https://trello.com/c/tWCn88Mb/1065-decisi%C3%B3-presa-notificacions-ser%C3%A0-una-taula-nova-a-la-intranet).
- [Tasques de migració i model SQL de notificacions](https://trello.com/c/Cc2RbKGC/2816-sql-model-de-dades-taula-notificacions-a-bd-intranet).
- [Decisió pendent sobre `factura_log` històrica](https://trello.com/c/KoOBDAbE/594-migraci%C3%B3-legacy-decidir-tractament-de-facturalog).
- [Tasca mare migració de `factura_log`, `session_log` i `reg_pagament`](https://trello.com/c/zTpXzBIw/593-migrar-o-deixar-hist%C3%B2riques-facturalog-sessionlog-i-regpagament).

**Contradicció detectada:** algunes targetes Trello d'implementació `notificacions` consten «Completat», però el DDL DEV continua sense la taula. Estat del treball **no verificat**, cal reconciliar les targetes amb la migració Git, el SQL instal·lat i l'evidència E2E. No s'ha fet cap canvi de BD ni s'han modificat les targetes en aquesta auditoria.

## Fonts de manteniment

- [60 migracions PAY](../../sif/database/migrations/), [README de persistència](../../sif/database/README.md) i [SQL de bootstrap `sif_dev`](../../sif/database/bootstrap/sif_dev_full_2026-10-11.sql).
- [Annexos de columnes 1](annex-schema-pay-migracions-1.md), [2](annex-schema-pay-migracions-2.md), [3](annex-schema-pay-migracions-3.md) i [4](annex-schema-pay-migracions-4.md).
- [Contractes canònics de canvi de curs i conciliació](CONTRACTES-CANONICS-CANVI-CURS-I-CONCILIACIO-2026-10-10.md).
- [Inventari i migracions pendents](../../sif/database/inventari-migracions-pr-obertes-2026-10-10.md).

**Propietat del document:** model i persistència PAY/SIF. **Regla de manteniment:** cada migració que crea, reanomena o retira una taula actualitza també aquest catàleg, els annexos tècnics i la traçabilitat UC. No es modifica `main` sense revisió de la PR.
