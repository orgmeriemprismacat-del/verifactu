# Pla de migració per taula i columna

**C39 (04/11):** consolidació de branques i201 polítiques tècniques acreditades:301 destins amb disposició explícita/0 buits de classificació tècnica, sense aprovació de població, buits, dades, activació o cutover. Les155 disposicions noves preserven81 taules existents i classifiquen74 estructures runtime absents;68 tenen productor canònic,5 requereixen provisió externa i1 resta inactiva sense autoritat de productor/provisió. La revisió de dades i les condicions d’activació continuen pendents. Antecedent C37: [prevalença dels originals i actualitzacions no fiscals guardades](MIGRACIO-ACTUALITZACIO-NOFISCAL-DES-DELS-ARXIUS-2026-11-03.md). La classificació de fonts/destins es conserva; les divergències de18 taules tenen pla abans/després separat dels INSERT. PK/IDPAG preservats, factures/configuració/permisos exclosos. Preparació, sense dades actualitzades a DEV.

Classificació segons decisions, codi consumidor i esquemes privats pinats. Preparació; cap SQL executat ni aplicació a DEV.

Taules: 95/95. Camps: 903/903.

| Origen | Classe | Destins | Camps classificats | Estat |
|---|---|---|---:|---|
| gestio.acredit_cdd | COPY | web_dev.acredit_cdd | 5/5 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.amigable | COPY | web_dev.amigable | 6/6 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.aobservacions | COPY | gestio_dev.aobservacions | 6/6 | REVIEW |
| gestio.articles | COPY | web_dev.articles | 7/7 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.aula | COPY | web_dev.aula | 16/16 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.bestretes | COPY | gestio_dev.bestretes | 7/7 | REVIEW |
| gestio.calendari_moduls | EXCLUDE |  | 7/7 | EXCLUDED_WITH_SOURCE_CUSTODY |
| gestio.calendaris | COPY | gestio_dev.calendaris | 4/4 | REVIEW |
| gestio.canonica | COPY | web_dev.canonica | 2/2 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.cobraments | COPY | gestio_dev.cobraments | 16/16 | REVIEW |
| gestio.codis_errors_web | COPY | web_dev.codis_errors_web | 4/4 | REVIEW |
| gestio.collaboradors | COPY | web_dev.collaboradors | 21/21 | REVIEW |
| gestio.contacte | COPY | web_dev.contacte | 12/12 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.contingut | COPY | web_dev.contingut | 3/3 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.curs | COPY | web_dev.curs | 23/23 | REVIEW |
| gestio.cursives | COPY | web_dev.cursives | 2/2 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.cursos | COPY | web_dev.cursos | 34/34 | REVIEW |
| gestio.dates_cobraments | COPY | gestio_dev.dates_cobraments | 7/7 | REVIEW |
| gestio.descomptes | COPY | web_dev.descomptes | 14/14 | REVIEW |
| gestio.descomptes_grup | COPY | web_dev.descomptes_grup | 10/10 | REVIEW |
| gestio.estat | COPY | gestio_dev.estat | 5/5 | REVIEW |
| gestio.events | COPY | web_dev.events | 6/6 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.facts_rels | REVIEW | gestio_dev.legacy_facts_rels_snapshot, sif_dev.fact_rels, web_dev.fact_rels | 10/10 | REVIEW |
| gestio.factures | OWNER_HANDOFF | gestio_dev.factures, sif_dev.factura, sif_dev.factura_linia, sif_dev.fact_rels, sif_dev.historical_invoice_legacy_coverage, sif_dev.factura_rectificacio, sif_dev.factura_documents, web_dev.fact_rels | 24/24 | OWNER_CONTROLLED_REVIEW |
| gestio.faq | COPY | web_dev.faq | 7/7 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.festius_dates | COPY | web_dev.festius_dates | 6/6 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.festius_text | COPY | web_dev.festius_text | 3/3 | REVIEW |
| gestio.filtres | COPY | web_dev.filtres | 11/11 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.gtafs_subv | COPY | web_dev.gtafs_subv | 7/7 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.head | COPY | web_dev.head | 7/7 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.honoraris | COPY | web_dev.honoraris | 14/14 | REVIEW |
| gestio.imatges | COPY | web_dev.imatges | 4/4 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.info_pack | COPY | web_dev.info_pack | 24/24 | REVIEW |
| gestio.info_taller | COPY | web_dev.info_taller | 14/14 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.informacio | COPY | web_dev.informacio | 23/23 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.informe_tutor | COPY | gestio_dev.informe_tutor | 15/15 | REVIEW |
| gestio.inscripcions | COPY | web_dev.inscripcions | 50/50 | REVIEW |
| gestio.inscripcions_reptes | COPY | web_dev.inscripcions_reptes | 15/15 | REVIEW |
| gestio.intranet | EXCLUDE |  | 8/8 | EXCLUDED_WITH_SOURCE_CUSTODY |
| gestio.jornades | COPY | web_dev.jornades | 37/37 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.keywords | COPY | web_dev.keywords | 6/6 | REVIEW |
| gestio.mailing | COPY | web_dev.mailing | 4/4 | REVIEW |
| gestio.mailing_centres | COPY | gestio_dev.mailing_centres | 2/2 | REVIEW |
| gestio.mailing_trobades | COPY | gestio_dev.mailing_trobades | 5/5 | REVIEW |
| gestio.mesos | COPY | gestio_dev.mesos | 4/4 | REVIEW |
| gestio.meta | COPY | web_dev.meta | 4/4 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.model_calendaris | EXCLUDE |  | 7/7 | EXCLUDED_WITH_SOURCE_CUSTODY |
| gestio.nivells | COPY | web_dev.nivells | 5/5 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.og | COPY | web_dev.og | 9/9 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.packs | COPY | web_dev.packs | 6/6 | REVIEW |
| gestio.pagina | COPY | web_dev.pagina | 8/8 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.params | REVIEW | web_dev.params | 6/6 | REVIEW |
| gestio.perfils | COPY | web_dev.perfils | 7/7 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.perfils_list | COPY | web_dev.perfils_list | 5/5 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.personal | COPY | web_dev.personal | 22/22 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.poblacions | COPY | web_dev.poblacions | 4/4 | REVIEW |
| gestio.poblacions_antic | COPY | web_dev.poblacions_antic | 7/7 | REVIEW |
| gestio.poblacions_validar | COPY | web_dev.poblacions_validar | 4/4 | REVIEW |
| gestio.preu | COPY | web_dev.preu | 5/5 | REVIEW |
| gestio.promocions | COPY | web_dev.promocions | 15/15 | REVIEW |
| gestio.provincies | COPY | web_dev.provincies | 4/4 | REVIEW |
| gestio.recent_titulat | COPY | web_dev.recent_titulat | 4/4 | REVIEW |
| gestio.regal | COPY | web_dev.regal | 21/21 | REVIEW |
| gestio.rel_cuho | COPY | web_dev.rel_cuho | 4/4 | REVIEW |
| gestio.reptes | COPY | web_dev.reptes | 11/11 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.reptes_enquestes | COPY | web_dev.reptes_enquestes | 7/7 | REVIEW |
| gestio.respGrups | COPY | web_dev.respGrups | 11/11 | REVIEW |
| gestio.revisio_tutor | COPY | gestio_dev.revisio_tutor | 12/12 | REVIEW |
| gestio.sessions_sincrones | COPY | web_dev.sessions_sincrones | 8/8 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.sinonims | COPY | web_dev.sinonims | 6/6 | REVIEW |
| gestio.slider | COPY | web_dev.slider | 13/13 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.sortejos | COPY | web_dev.sortejos | 5/5 | REVIEW |
| gestio.suspesos | COPY | gestio_dev.suspesos | 4/4 | REVIEW |
| gestio.temes | COPY | web_dev.temes | 4/4 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.textos | COPY | web_dev.textos | 5/5 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.tramitsDep | COPY | web_dev.tramitsDep | 6/6 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.trobades | COPY | web_dev.trobades | 18/18 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.twitter | COPY | web_dev.twitter | 7/7 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.vals | COPY | web_dev.vals | 6/6 | REVIEW |
| gestio.videos | COPY | web_dev.videos | 4/4 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| gestio.xerrades | EXCLUDE |  | 3/3 | EXCLUDED_WITH_SOURCE_CUSTODY |
| intranet_prisma.apartats | COPY_AND_DERIVE | intra_dev.apartats, intra_dev.intra_apartat_permission | 11/11 | REVIEW |
| intranet_prisma.apartats_ | EXCLUDE |  | 11/11 | EXCLUDED_WITH_SOURCE_CUSTODY |
| intranet_prisma.calendari_moduls | EXCLUDE |  | 7/7 | EXCLUDED_WITH_SOURCE_CUSTODY |
| intranet_prisma.codis_errors_intranet | COPY | intra_dev.codis_errors_intranet | 4/4 | REVIEW |
| intranet_prisma.entitats | COPY | intra_dev.entitats | 8/8 | REVIEW |
| intranet_prisma.entitats_resp | COPY | intra_dev.entitats_resp | 8/8 | REVIEW |
| intranet_prisma.funcionalitats | COPY_AND_DERIVE | intra_dev.funcionalitats, intra_dev.intra_role_permission | 9/9 | REVIEW |
| intranet_prisma.model_calendaris | EXCLUDE |  | 7/7 | EXCLUDED_WITH_SOURCE_CUSTODY |
| intranet_prisma.motiu_canvi | COPY | intra_dev.motiu_canvi | 6/6 | REVIEW |
| intranet_prisma.params | COPY | intra_dev.params | 6/6 | REVIEW |
| intranet_prisma.pendents | COPY | intra_dev.pendents | 12/12 | REVIEW |
| intranet_prisma.rols | COPY | intra_dev.rols | 3/3 | IMPLEMENTED_FOR_CONTROLLED_REVIEW |
| intranet_prisma.usuaris | COPY_AND_DERIVE | intra_dev.usuaris, intra_dev.intra_user_role | 11/11 | REVIEW |
| intranet_prisma.xarxes_dates | COPY | intra_dev.xarxes_dates | 6/6 | REVIEW |

## Inventari complet dels destins planificats

302/302 taules representades; 302 amb ruta d’origen o política de taula explícita i 0 pendents de disposició del propietari.
És cobertura de metadades, no prova de dades migrades ni de l’estat actual del servidor. Una política de columna no classifica tota la taula. No cal omplir taules runtime amb història inventada.

| Destí | Estat estructural | Cobertura de dades | Orígens | Política de taula |
|---|---|---|---|---|
| gestio_dev.aobservacions | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.aobservacions |  |
| gestio_dev.bestretes | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.bestretes |  |
| gestio_dev.calendaris | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.calendaris |  |
| gestio_dev.cobraments | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.cobraments |  |
| gestio_dev.dates_cobraments | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.dates_cobraments |  |
| gestio_dev.estat | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.estat |  |
| gestio_dev.factures | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.factures |  |
| gestio_dev.informe_tutor | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.informe_tutor |  |
| gestio_dev.intranet | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_ONLY_NO_LEGACY_SYNTHESIS |
| gestio_dev.legacy_facts_rels_snapshot | DDL_PENDING | EXPLICIT_SOURCE_ROUTE | gestio.facts_rels |  |
| gestio_dev.mailing_centres | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.mailing_centres |  |
| gestio_dev.mailing_trobades | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.mailing_trobades |  |
| gestio_dev.mesos | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.mesos |  |
| gestio_dev.revisio_tutor | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.revisio_tutor |  |
| gestio_dev.suspesos | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.suspesos |  |
| intra_dev.apartats | PHYSICAL | EXPLICIT_SOURCE_ROUTE | intranet_prisma.apartats |  |
| intra_dev.codis_errors_intranet | PHYSICAL | EXPLICIT_SOURCE_ROUTE | intranet_prisma.codis_errors_intranet |  |
| intra_dev.entitats | PHYSICAL | EXPLICIT_SOURCE_ROUTE | intranet_prisma.entitats |  |
| intra_dev.entitats_resp | PHYSICAL | EXPLICIT_SOURCE_ROUTE | intranet_prisma.entitats_resp |  |
| intra_dev.funcionalitats | PHYSICAL | EXPLICIT_SOURCE_ROUTE | intranet_prisma.funcionalitats |  |
| intra_dev.intra_apartat_permission | PHYSICAL | EXPLICIT_SOURCE_ROUTE_AND_TABLE_POLICY | intranet_prisma.apartats | DERIVE_REVIEWED_CURRENT_PAGE_PERMISSIONS |
| intra_dev.intra_role_permission | PHYSICAL | EXPLICIT_SOURCE_ROUTE_AND_TABLE_POLICY | intranet_prisma.funcionalitats | DERIVE_ONLY_AFTER_FUNCTION_READ_APPROVAL |
| intra_dev.intra_sif_action_journal | PHYSICAL | EXPLICIT_TABLE_POLICY |  | NO_LEGACY_BACKFILL_NEW_OPERATIONS_ONLY |
| intra_dev.intra_user_role | PHYSICAL | EXPLICIT_SOURCE_ROUTE_AND_TABLE_POLICY | intranet_prisma.usuaris | DERIVE_REVIEWED_CURRENT_ROLE_RELATIONS |
| intra_dev.motiu_canvi | PHYSICAL | EXPLICIT_SOURCE_ROUTE | intranet_prisma.motiu_canvi |  |
| intra_dev.notificacions | PHYSICAL | EXPLICIT_TABLE_POLICY |  | NO_LEGACY_BACKFILL_AUTHORITATIVE_EVENT_SYNC_ONLY |
| intra_dev.notificacions_usuaris | PHYSICAL | EXPLICIT_TABLE_POLICY |  | NO_LEGACY_BACKFILL_CONFIGURED_AUDIENCE_ONLY |
| intra_dev.params | PHYSICAL | EXPLICIT_SOURCE_ROUTE | intranet_prisma.params |  |
| intra_dev.pendents | PHYSICAL | EXPLICIT_SOURCE_ROUTE | intranet_prisma.pendents |  |
| intra_dev.rols | PHYSICAL | EXPLICIT_SOURCE_ROUTE | intranet_prisma.rols |  |
| intra_dev.uc130_audit_event | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_AUTOMATIC_GROUP_HISTORY_SPLIT |
| intra_dev.uc130_commercial_draft | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_AUTOMATIC_GROUP_HISTORY_SPLIT |
| intra_dev.uc130_commercial_group | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_AUTOMATIC_GROUP_HISTORY_SPLIT |
| intra_dev.uc130_commercial_line | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_AUTOMATIC_GROUP_HISTORY_SPLIT |
| intra_dev.uc130_confirmation_journal | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_AUTOMATIC_GROUP_HISTORY_SPLIT |
| intra_dev.uc130_membership | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_AUTOMATIC_GROUP_HISTORY_SPLIT |
| intra_dev.uc130_owner_checkout_request | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_AUTOMATIC_GROUP_HISTORY_SPLIT |
| intra_dev.uc130_payment_handoff | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_AUTOMATIC_GROUP_HISTORY_SPLIT |
| intra_dev.uc130_payment_handoff_request | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_AUTOMATIC_GROUP_HISTORY_SPLIT |
| intra_dev.uc130_uc107_association | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_AUTOMATIC_GROUP_HISTORY_SPLIT |
| intra_dev.usuaris | PHYSICAL | EXPLICIT_SOURCE_ROUTE | intranet_prisma.usuaris |  |
| intra_dev.xarxes_dates | PHYSICAL | EXPLICIT_SOURCE_ROUTE | intranet_prisma.xarxes_dates |  |
| sif_dev.academic_economic_state_event | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.academic_reconciliation_item | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.address_validation_case | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.aeat_submission_attempt | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.aeat_worker_state | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.backup_restore_evidence | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.billing_profile_history | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.capacity_reservation | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.commercial_course_invoice_coverage | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | CONDITIONAL_OWNER_CLAIM_NOT_GENERAL_ENROLLMENT_SPLIT |
| sif_dev.commercial_entitlement | PHYSICAL | EXPLICIT_TABLE_POLICY |  | EXISTING_OWNER_TOOL_REVIEW_ONLY |
| sif_dev.commercial_entitlement_event | PHYSICAL | EXPLICIT_TABLE_POLICY |  | EXISTING_OWNER_TOOL_REVIEW_ONLY |
| sif_dev.commercial_operation | PHYSICAL | EXPLICIT_TABLE_POLICY |  | EXISTING_OWNER_TOOL_REVIEW_ONLY |
| sif_dev.commercial_operation_line | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.commercial_operation_line_recipient | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.commercial_operation_party | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.communication_consent | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.communication_consent_event | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.course_change_economic_movement | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.course_change_enrollment_lock | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.course_change_event | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.course_change_event_legacy_20260915 | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_CANONICAL_LEGACY_EVENT_ARCHIVE_NO_MODEL_INFERENCE |
| sif_dev.course_change_fiscal_effect | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.course_change_phase_event | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.course_payment_fiscal_allocation | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.course_payment_fiscal_link | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.credit_balance | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.debt_claim_case | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.debt_claim_event | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.discount_evidence | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.discount_evidence_access_grant | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.discount_evidence_hold | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | ABSENT_INACTIVE_DDL_NO_LEGACY_BACKFILL_NO_PROVISION_AUTHORITY |
| sif_dev.discount_evidence_work | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.discount_validation | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.document_job | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.edition_lifecycle_event | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.edition_operation_impact | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.electronic_invoice_delivery | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.enrollment_cancellation_case | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.enrollment_cancellation_case_revision | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.enrollment_cancellation_event | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.enrollment_fund_movement | PHYSICAL | EXPLICIT_TABLE_POLICY |  | NO_HISTORICAL_OPERATION_SYNTHESIS |
| sif_dev.enrollment_fund_movement_provenance | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.enrollment_import_item | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.enrollment_import_run | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.enrollment_payment_flow_lock | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.errors_verifactu | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.external_identity_link | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.fact_relation_maintenance_command | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.fact_rels | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.facts_rels, gestio.factures |  |
| sif_dev.fact_rels_context | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.factura | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.factures |  |
| sif_dev.factura_documents | PHYSICAL | EXPLICIT_SOURCE_ROUTE_AND_TABLE_POLICY | gestio.factures | VERIFIED_ORIGINAL_BYTES_ONLY |
| sif_dev.factura_linia | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.factures |  |
| sif_dev.factura_rectificacio | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.factures |  |
| sif_dev.factura_registre_control | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.factura_registres | PHYSICAL | EXPLICIT_TABLE_POLICY |  | NO_HISTORICAL_FISCAL_RECORD |
| sif_dev.fiscal_audit_grant | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.fiscal_audit_grant_invoice | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.fiscal_chain_state | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.fiscal_document_access | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.fiscal_document_access_grant | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.fiscal_document_identity_binding | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.fiscal_export | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.fiscal_export_access | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.fiscal_queue | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.fiscal_sequence | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.group_school_payer_assumption | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.historical_invoice_coexistence_hold | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.historical_invoice_legacy_coverage | DDL_PENDING | EXPLICIT_SOURCE_ROUTE_AND_TABLE_POLICY | gestio.factures | CANONICAL_OWNER_BACKFILL_ONLY_AFTER_EXACT_SOURCE_BINDING |
| sif_dev.identity_conflict_case | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.internal_api_request | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.invoice_before_payment_coverage | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.legacy_reconciliation_command | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.manual_bank_human_review | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.manual_first_fraction_attested_receipt | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.manual_shared_receipt_payer_source | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.master_data_change_request | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.notification_delivery_attempt | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.notification_outbox | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.novice_promotion_application | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.novice_promotion_application_transfer | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.novice_promotion_code_outbox | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.novice_promotion_derived_application | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.novice_promotion_derived_balance | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.novice_promotion_email_challenge | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.novice_promotion_grant | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.novice_promotion_root_refund_recovery | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.novice_promotion_root_refund_review | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.novice_promotion_verified_recipient | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.novice_secretary_decision_journal | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.operation_line_invoice_link | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.operational_event | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.payment_action_event | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.payment_allocation | PHYSICAL | EXPLICIT_TABLE_POLICY |  | NO_AUTOMATIC_HISTORICAL_ALLOCATION |
| sif_dev.payment_external_receipt_claim | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.payment_link | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.payment_link_source_block | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.payment_transaction | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_ONLY_NO_LEGACY_SYNTHESIS |
| sif_dev.personal_data_change_request | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.reconciliation_item | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.reconciliation_run | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.redsys_callback_queue | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.redsys_course_balance_lock | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.redsys_notifications | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_SIGNED_NOTIFICATION_ONLY |
| sif_dev.redsys_payment_intent | PHYSICAL | EXPLICIT_TABLE_POLICY |  | RUNTIME_PRE_TPV_NOT_IMPORT_FROM_LEGACY_ORDER |
| sif_dev.redsys_payment_intent_revocation | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.redsys_signed_callback_evidence | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.redsys_verified_intent_retirement | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.shared_receipt_fund_ownership | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.shared_receipt_verified_owner | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_EXTERNAL_PROVISIONING_REQUIRED_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.shared_recipient_payment_request | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.sif_audit_event | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.sif_dashboard_alert_rule | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.sif_dashboard_user_preference | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.sif_declaration | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_WITH_EXPLICIT_CANONICAL_UC010_NORMALIZATION_REVIEW |
| sif_dev.sif_incident_action | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.sif_incident_atomic_command | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.sif_incident_command_actor | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.sif_incident_command_binding | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.sif_legacy_summary_projection | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | PRESERVE_UC047_OWNER_OPERATIONAL_STATE_NO_FISCAL_HISTORY_IMPORT |
| sif_dev.sif_legacy_summary_projection_event | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | PRESERVE_UC047_OWNER_OPERATIONAL_STATE_NO_FISCAL_HISTORY_IMPORT |
| sif_dev.sif_legacy_summary_projection_item | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | PRESERVE_UC047_OWNER_OPERATIONAL_STATE_NO_FISCAL_HISTORY_IMPORT |
| sif_dev.sif_legacy_summary_revision | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | PRESERVE_UC047_OWNER_OPERATIONAL_STATE_NO_FISCAL_HISTORY_IMPORT |
| sif_dev.sif_panel_notification | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.sif_panel_notification_target | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.sif_panel_notification_user_state | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.sif_schema_migration | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_CANONICAL_LEDGER_ONLY_MIGRATIONRUNNER_APPEND |
| sif_dev.sif_seed_migration | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | PRESERVE_CANONICAL_SEED_LEDGER_NO_SEED_EXECUTION |
| sif_dev.sif_version | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.sif_version_activation | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.sif_version_state | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_WITH_EXPLICIT_CANONICAL_UC010_NORMALIZATION_REVIEW |
| sif_dev.uc020b_operation_request_grant | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_EXTERNAL_PROVISIONING_REQUIRED_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc023_fiscal_approval | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_canonical_outcome | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_HISTORICAL_OPERATION_SYNTHESIS |
| sif_dev.uc090_family_contract_scope | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_family_fiscal_allocation | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_family_notification_contact | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_family_notification_outbox | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_family_notification_reconciliation | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_family_payer_allocation | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_HISTORICAL_OPERATION_SYNTHESIS |
| sif_dev.uc090_family_payer_case | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_family_payer_consent | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_HISTORICAL_OPERATION_SYNTHESIS |
| sif_dev.uc090_family_payer_lot_reservation | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_family_refund_attestation | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_family_settlement_outcome | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_grant_intake_link | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_late_discount_choice | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_notification_outbox | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_payer_consent | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_payer_context | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_payer_mandate | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_postpayment_approved_price | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_postpayment_commercial_approval | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_postpayment_coverage | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_postpayment_price_authority | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_postpayment_proof_attachment | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_postpayment_proof_decision | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_postpayment_proof_upload | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_postpayment_request | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_HISTORICAL_OPERATION_SYNTHESIS |
| sif_dev.uc090_postpayment_reviewed_proof | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_postpayment_reviewer_grant | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_EXTERNAL_PROVISIONING_REQUIRED_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_postpayment_rule_registry | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_EXTERNAL_PROVISIONING_REQUIRED_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.uc090_refund_attested_confirmation | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.usoc_financing_case | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.usoc_lifecycle_execution | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.usoc_validation_decision | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |
| sif_dev.web_invoice_relation_outbox | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | PRESERVE_CANONICAL_RUNTIME_PROJECTION_NO_HISTORICAL_BACKFILL |
| sif_dev.web_invoice_relation_projection_event | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | PRESERVE_CANONICAL_RUNTIME_PROJECTION_NO_HISTORICAL_BACKFILL |
| sif_dev.withdrawn_course_debt_authorization | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| sif_dev.withdrawn_course_debt_link_cancellation | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| web_dev.acredit_cdd | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.acredit_cdd |  |
| web_dev.amigable | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.amigable |  |
| web_dev.articles | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.articles |  |
| web_dev.aula | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.aula |  |
| web_dev.canonica | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.canonica |  |
| web_dev.codis_errors_web | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.codis_errors_web |  |
| web_dev.collaboradors | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.collaboradors |  |
| web_dev.contacte | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.contacte |  |
| web_dev.contingut | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.contingut |  |
| web_dev.course_enrollment_attempt_journal | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| web_dev.course_enrollment_pricing_snapshot | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_HISTORICAL_BACKFILL |
| web_dev.course_enrollment_stacked_coupon_snapshot | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_HISTORICAL_BACKFILL |
| web_dev.course_enrollment_temporal_snapshot | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_SYNTHETIC_HISTORICAL_PRICE |
| web_dev.curs | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.curs |  |
| web_dev.cursives | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.cursives |  |
| web_dev.cursos | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.cursos |  |
| web_dev.descomptes | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.descomptes |  |
| web_dev.descomptes_grup | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.descomptes_grup |  |
| web_dev.discount_documentary_acceptance | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| web_dev.discount_documentary_projection | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| web_dev.estat | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_WEB_SHADOW_GESTIO_IS_ADMINISTRATIVE_MASTER_NO_NEW_WEB_MASTER |
| web_dev.events | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.events |  |
| web_dev.fact_relation_maintenance_event | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | PRESERVE_OWNER_MAINTENANCE_EVENTS_NO_HISTORICAL_BACKFILL |
| web_dev.fact_rels | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.facts_rels, gestio.factures |  |
| web_dev.faq | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.faq |  |
| web_dev.festius_dates | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.festius_dates |  |
| web_dev.festius_text | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.festius_text |  |
| web_dev.filtres | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.filtres |  |
| web_dev.group_enrollment_attempts | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| web_dev.gtafs_subv | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.gtafs_subv |  |
| web_dev.head | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.head |  |
| web_dev.honoraris | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.honoraris |  |
| web_dev.idpag_sequence | PHYSICAL | EXPLICIT_TABLE_POLICY |  | CANONICAL_EMPTY_PREREQUISITE_THEN_VERIFIED_MONOTONIC_HIGHWATER |
| web_dev.imatges | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.imatges |  |
| web_dev.info_pack | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.info_pack |  |
| web_dev.info_taller | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.info_taller |  |
| web_dev.informacio | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.informacio |  |
| web_dev.inscripcions | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.inscripcions |  |
| web_dev.inscripcions_reptes | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.inscripcions_reptes |  |
| web_dev.jornades | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.jornades |  |
| web_dev.keywords | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.keywords |  |
| web_dev.mailing | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.mailing |  |
| web_dev.meta | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.meta |  |
| web_dev.nivells | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.nivells |  |
| web_dev.og | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.og |  |
| web_dev.packs | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.packs |  |
| web_dev.pagina | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.pagina |  |
| web_dev.params | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.params |  |
| web_dev.perfils | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.perfils |  |
| web_dev.perfils_list | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.perfils_list |  |
| web_dev.personal | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.personal |  |
| web_dev.poblacions | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.poblacions |  |
| web_dev.poblacions_antic | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.poblacions_antic |  |
| web_dev.poblacions_validar | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.poblacions_validar |  |
| web_dev.preu | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.preu |  |
| web_dev.promocions | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.promocions |  |
| web_dev.provincies | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.provincies |  |
| web_dev.recent_titulat | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.recent_titulat |  |
| web_dev.regal | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.regal |  |
| web_dev.rel_cuho | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.rel_cuho |  |
| web_dev.reptes | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.reptes |  |
| web_dev.reptes_enquestes | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.reptes_enquestes |  |
| web_dev.respGrups | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.respGrups |  |
| web_dev.sessions_sincrones | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.sessions_sincrones |  |
| web_dev.sif_legacy_summary_history | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | PRESERVE_UC047_WEB_STATE_AND_HISTORY_NO_HISTORICAL_BACKFILL |
| web_dev.sif_legacy_summary_state | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | PRESERVE_UC047_WEB_STATE_AND_HISTORY_NO_HISTORICAL_BACKFILL |
| web_dev.sinonims | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.sinonims |  |
| web_dev.slider | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.slider |  |
| web_dev.sortejos | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.sortejos |  |
| web_dev.subscriptors | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | REVIEW_NO_HISTORICAL_DERIVATION |
| web_dev.temes | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.temes |  |
| web_dev.textos | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.textos |  |
| web_dev.tramitsDep | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.tramitsDep |  |
| web_dev.trobades | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.trobades |  |
| web_dev.twitter | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.twitter |  |
| web_dev.uc002_payment_note_command | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| web_dev.uc002_payment_note_outbox | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| web_dev.uc020b_pending_enrollment_request | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| web_dev.uc020b_web_projection_receipt | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| web_dev.uc091_group_quote_snapshot | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| web_dev.uc107_confirmation_reissue_audit | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| web_dev.uc107_enrollment_receipt | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| web_dev.usoc_affiliate_enrollment_price_snapshot | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NO_HISTORICAL_BACKFILL |
| web_dev.usoc_enrollment_contract_quote | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | OWNER_APPROVED_CONTRACT_PROOF_ONLY |
| web_dev.usoc_enrollment_quote_revocation | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_EXTERNAL_PROVISIONING_REQUIRED_NO_SYNTHETIC_LEGACY_BACKFILL |
| web_dev.usoc_secretary_denial_offer | DDL_PENDING | EXPLICIT_TABLE_POLICY |  | NEW_RUNTIME_CANONICAL_PRODUCER_NO_SYNTHETIC_LEGACY_BACKFILL |
| web_dev.vals | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.vals |  |
| web_dev.videos | PHYSICAL | EXPLICIT_SOURCE_ROUTE | gestio.videos |  |
| web_dev.web_sif_integration_outbox | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_UC111_QUEUE_NO_HISTORICAL_BACKFILL_OR_REPLAY |
| web_dev.web_sif_resource_link | PHYSICAL | EXPLICIT_TABLE_POLICY |  | PRESERVE_EXISTING_TARGET_ORIGINAL_ROWS_NO_LEGACY_IMPORT |

## Ordre de treball

1. **CLASSIFY_AND_VERIFY_EVIDENCE** — Classify every original table and column against approved decisions, physical schemas and canonical consumer code. Stop for any blocker.
2. **PREPARE_ADDITIVE_STRUCTURE** — Review physical WEB/INTRA contracts, GESTIO engine and IDPAG guards, SIF canonical pending phases. No bootstrap/replay of populated destination and no manual ledger.
3. **DIRECT_COPY_NONFISCAL** — Prepare/dry-run/apply reviewed PK-preserving missing rows; keep divergent tables in review and verify original IDs/values. Credentials/configuration use explicitly inert/reviewed projection.
4. **TARGET_RBAC_ONE_TO_MANY** — Re-export actual populated target, split known legacy role tokens with existing owner script and explicit permission-meaning review; do not generate grants from unknown roles.
5. **HISTORICAL_COMMERCIAL_EVIDENCE_REVIEW** — Keep legacy commercial fields and evidence. Derive only rules explicitly supported by original frozen evidence; runtime-only snapshots/outboxes/intents receive no fabricated history.
6. **UC011_OWNER_HANDOFF** — Export and reconcile original invoice IDs with existing SIF UUID/lines/claims/documents through PR870 owner; no second importer, historical modification, payment/fiscal hash or AEAT synthesis.
7. **POSTFLIGHT_AND_REPORT** — Verify counts, exact values, lineage/orphans, journal replay and excluded/conflicted rows. Keep environment functional validation and future controlled application separate.

## Bloquejos de classificació

Cap camp o taula d’origen sense classificació acreditada. Això no autoritza importar ni activar circuits.

## Revisions i DDL pendent

- `TARGET_DDL_PENDING:gestio_dev.legacy_facts_rels_snapshot`
- `TARGET_DDL_PENDING:sif_dev.historical_invoice_legacy_coverage`

El JSON associat conserva totes les correspondències camp a camp, els grups de derivació, els camps nous que es deixen per defecte/NULL, i els SHA de les fonts i evidències. Cap valor de files ni ruta privada s’hi publica.
