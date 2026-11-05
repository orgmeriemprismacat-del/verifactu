-- SELECT-only exact row counts; generated from the reviewed planned target inventory.
-- Execute only AFTER all selected structure is applied and with separate environment authorization.
-- Requires a consistent snapshot and reviewed writer quiescence; this SQL does not establish either.
-- A missing table is an error, never zero. Counts alone do not prove all data migrated or reconciled.
-- Empty runtime/policy tables may be correct; do not create records just to make these counts positive.
-- No USE, DDL, DML, seeds, ledger writes or fiscal activation.
SELECT 'web_dev.acredit_cdd' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`acredit_cdd`
UNION ALL
SELECT 'web_dev.amigable' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`amigable`
UNION ALL
SELECT 'web_dev.articles' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`articles`
UNION ALL
SELECT 'web_dev.aula' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`aula`
UNION ALL
SELECT 'web_dev.canonica' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`canonica`
UNION ALL
SELECT 'web_dev.codis_errors_web' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`codis_errors_web`
UNION ALL
SELECT 'web_dev.collaboradors' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`collaboradors`
UNION ALL
SELECT 'web_dev.contacte' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`contacte`
UNION ALL
SELECT 'web_dev.contingut' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`contingut`
UNION ALL
SELECT 'web_dev.course_enrollment_attempt_journal' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`course_enrollment_attempt_journal`
UNION ALL
SELECT 'web_dev.course_enrollment_pricing_snapshot' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`course_enrollment_pricing_snapshot`
UNION ALL
SELECT 'web_dev.course_enrollment_stacked_coupon_snapshot' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`course_enrollment_stacked_coupon_snapshot`
UNION ALL
SELECT 'web_dev.course_enrollment_temporal_snapshot' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`course_enrollment_temporal_snapshot`
UNION ALL
SELECT 'web_dev.curs' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`curs`
UNION ALL
SELECT 'web_dev.cursives' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`cursives`
UNION ALL
SELECT 'web_dev.cursos' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`cursos`
UNION ALL
SELECT 'web_dev.descomptes' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`descomptes`
UNION ALL
SELECT 'web_dev.descomptes_grup' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`descomptes_grup`
UNION ALL
SELECT 'web_dev.discount_documentary_acceptance' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`discount_documentary_acceptance`
UNION ALL
SELECT 'web_dev.discount_documentary_projection' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`discount_documentary_projection`
UNION ALL
SELECT 'web_dev.estat' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`estat`
UNION ALL
SELECT 'web_dev.events' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`events`
UNION ALL
SELECT 'web_dev.fact_relation_maintenance_event' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`fact_relation_maintenance_event`
UNION ALL
SELECT 'web_dev.fact_rels' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`fact_rels`
UNION ALL
SELECT 'web_dev.faq' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`faq`
UNION ALL
SELECT 'web_dev.festius_dates' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`festius_dates`
UNION ALL
SELECT 'web_dev.festius_text' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`festius_text`
UNION ALL
SELECT 'web_dev.filtres' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`filtres`
UNION ALL
SELECT 'web_dev.group_enrollment_attempts' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`group_enrollment_attempts`
UNION ALL
SELECT 'web_dev.gtafs_subv' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`gtafs_subv`
UNION ALL
SELECT 'web_dev.head' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`head`
UNION ALL
SELECT 'web_dev.honoraris' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`honoraris`
UNION ALL
SELECT 'web_dev.idpag_sequence' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`idpag_sequence`
UNION ALL
SELECT 'web_dev.imatges' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`imatges`
UNION ALL
SELECT 'web_dev.info_pack' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`info_pack`
UNION ALL
SELECT 'web_dev.info_taller' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`info_taller`
UNION ALL
SELECT 'web_dev.informacio' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`informacio`
UNION ALL
SELECT 'web_dev.inscripcions' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`inscripcions`
UNION ALL
SELECT 'web_dev.inscripcions_reptes' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`inscripcions_reptes`
UNION ALL
SELECT 'web_dev.jornades' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`jornades`
UNION ALL
SELECT 'web_dev.keywords' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`keywords`
UNION ALL
SELECT 'web_dev.mailing' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`mailing`
UNION ALL
SELECT 'web_dev.meta' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`meta`
UNION ALL
SELECT 'web_dev.nivells' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`nivells`
UNION ALL
SELECT 'web_dev.og' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`og`
UNION ALL
SELECT 'web_dev.packs' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`packs`
UNION ALL
SELECT 'web_dev.pagina' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`pagina`
UNION ALL
SELECT 'web_dev.params' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`params`
UNION ALL
SELECT 'web_dev.perfils' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`perfils`
UNION ALL
SELECT 'web_dev.perfils_list' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`perfils_list`
UNION ALL
SELECT 'web_dev.personal' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`personal`
UNION ALL
SELECT 'web_dev.poblacions' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`poblacions`
UNION ALL
SELECT 'web_dev.poblacions_antic' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`poblacions_antic`
UNION ALL
SELECT 'web_dev.poblacions_validar' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`poblacions_validar`
UNION ALL
SELECT 'web_dev.preu' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`preu`
UNION ALL
SELECT 'web_dev.promocions' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`promocions`
UNION ALL
SELECT 'web_dev.provincies' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`provincies`
UNION ALL
SELECT 'web_dev.recent_titulat' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`recent_titulat`
UNION ALL
SELECT 'web_dev.regal' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`regal`
UNION ALL
SELECT 'web_dev.rel_cuho' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`rel_cuho`
UNION ALL
SELECT 'web_dev.reptes' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`reptes`
UNION ALL
SELECT 'web_dev.reptes_enquestes' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`reptes_enquestes`
UNION ALL
SELECT 'web_dev.respGrups' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`respGrups`
UNION ALL
SELECT 'web_dev.sessions_sincrones' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`sessions_sincrones`
UNION ALL
SELECT 'web_dev.sif_legacy_summary_history' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`sif_legacy_summary_history`
UNION ALL
SELECT 'web_dev.sif_legacy_summary_state' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`sif_legacy_summary_state`
UNION ALL
SELECT 'web_dev.sinonims' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`sinonims`
UNION ALL
SELECT 'web_dev.slider' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`slider`
UNION ALL
SELECT 'web_dev.sortejos' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`sortejos`
UNION ALL
SELECT 'web_dev.subscriptors' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`subscriptors`
UNION ALL
SELECT 'web_dev.temes' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`temes`
UNION ALL
SELECT 'web_dev.textos' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`textos`
UNION ALL
SELECT 'web_dev.tramitsDep' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`tramitsDep`
UNION ALL
SELECT 'web_dev.trobades' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`trobades`
UNION ALL
SELECT 'web_dev.twitter' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`twitter`
UNION ALL
SELECT 'web_dev.uc002_payment_note_command' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`uc002_payment_note_command`
UNION ALL
SELECT 'web_dev.uc002_payment_note_outbox' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`uc002_payment_note_outbox`
UNION ALL
SELECT 'web_dev.uc020b_pending_enrollment_request' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`uc020b_pending_enrollment_request`
UNION ALL
SELECT 'web_dev.uc020b_web_projection_receipt' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`uc020b_web_projection_receipt`
UNION ALL
SELECT 'web_dev.uc091_group_quote_snapshot' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`uc091_group_quote_snapshot`
UNION ALL
SELECT 'web_dev.uc107_confirmation_reissue_audit' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`uc107_confirmation_reissue_audit`
UNION ALL
SELECT 'web_dev.uc107_enrollment_receipt' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`uc107_enrollment_receipt`
UNION ALL
SELECT 'web_dev.usoc_affiliate_enrollment_price_snapshot' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`usoc_affiliate_enrollment_price_snapshot`
UNION ALL
SELECT 'web_dev.usoc_enrollment_contract_quote' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`usoc_enrollment_contract_quote`
UNION ALL
SELECT 'web_dev.usoc_enrollment_quote_revocation' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`usoc_enrollment_quote_revocation`
UNION ALL
SELECT 'web_dev.usoc_secretary_denial_offer' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`usoc_secretary_denial_offer`
UNION ALL
SELECT 'web_dev.vals' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`vals`
UNION ALL
SELECT 'web_dev.videos' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`videos`
UNION ALL
SELECT 'web_dev.web_sif_integration_outbox' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`web_sif_integration_outbox`
UNION ALL
SELECT 'web_dev.web_sif_resource_link' AS target_table, COUNT(*) AS row_count FROM `web_dev`.`web_sif_resource_link`;
