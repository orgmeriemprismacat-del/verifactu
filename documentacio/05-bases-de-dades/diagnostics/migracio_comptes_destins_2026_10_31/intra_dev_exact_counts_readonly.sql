-- SELECT-only exact row counts; generated from the reviewed planned target inventory.
-- Execute only AFTER all selected structure is applied and with separate environment authorization.
-- Requires a consistent snapshot and reviewed writer quiescence; this SQL does not establish either.
-- A missing table is an error, never zero. Counts alone do not prove all data migrated or reconciled.
-- Empty runtime/policy tables may be correct; do not create records just to make these counts positive.
-- No USE, DDL, DML, seeds, ledger writes or fiscal activation.
SELECT 'intra_dev.apartats' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`apartats`
UNION ALL
SELECT 'intra_dev.codis_errors_intranet' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`codis_errors_intranet`
UNION ALL
SELECT 'intra_dev.entitats' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`entitats`
UNION ALL
SELECT 'intra_dev.entitats_resp' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`entitats_resp`
UNION ALL
SELECT 'intra_dev.funcionalitats' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`funcionalitats`
UNION ALL
SELECT 'intra_dev.intra_apartat_permission' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`intra_apartat_permission`
UNION ALL
SELECT 'intra_dev.intra_role_permission' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`intra_role_permission`
UNION ALL
SELECT 'intra_dev.intra_sif_action_journal' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`intra_sif_action_journal`
UNION ALL
SELECT 'intra_dev.intra_user_role' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`intra_user_role`
UNION ALL
SELECT 'intra_dev.motiu_canvi' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`motiu_canvi`
UNION ALL
SELECT 'intra_dev.notificacions' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`notificacions`
UNION ALL
SELECT 'intra_dev.notificacions_usuaris' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`notificacions_usuaris`
UNION ALL
SELECT 'intra_dev.params' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`params`
UNION ALL
SELECT 'intra_dev.pendents' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`pendents`
UNION ALL
SELECT 'intra_dev.rols' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`rols`
UNION ALL
SELECT 'intra_dev.uc130_audit_event' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`uc130_audit_event`
UNION ALL
SELECT 'intra_dev.uc130_commercial_draft' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`uc130_commercial_draft`
UNION ALL
SELECT 'intra_dev.uc130_commercial_group' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`uc130_commercial_group`
UNION ALL
SELECT 'intra_dev.uc130_commercial_line' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`uc130_commercial_line`
UNION ALL
SELECT 'intra_dev.uc130_confirmation_journal' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`uc130_confirmation_journal`
UNION ALL
SELECT 'intra_dev.uc130_membership' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`uc130_membership`
UNION ALL
SELECT 'intra_dev.uc130_owner_checkout_request' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`uc130_owner_checkout_request`
UNION ALL
SELECT 'intra_dev.uc130_payment_handoff' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`uc130_payment_handoff`
UNION ALL
SELECT 'intra_dev.uc130_payment_handoff_request' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`uc130_payment_handoff_request`
UNION ALL
SELECT 'intra_dev.uc130_uc107_association' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`uc130_uc107_association`
UNION ALL
SELECT 'intra_dev.usuaris' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`usuaris`
UNION ALL
SELECT 'intra_dev.xarxes_dates' AS target_table, COUNT(*) AS row_count FROM `intra_dev`.`xarxes_dates`;
