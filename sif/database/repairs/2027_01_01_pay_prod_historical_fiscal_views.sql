-- PAY PROD only: recover views after a partial schema import.
-- Explicit manual operation via phpMyAdmin on factures. No migration ledger,
-- business table, record, trigger, payment, invoice, or flag is written.
-- Empty confirmed stand-in tables may be renamed (never dropped).
-- Canonical 2026-12-28 collation-safe views + both 2026-12-27 extensions.
-- Run as schema administrator in one session, outside active migration APPLY.
-- All installed families must have their physical source contract; an absent
-- optional family stays absent. Never overwrite or discard a base table.
USE `factures`;
SET @hf_previous_lock_wait_timeout=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;
SET @hf_lock_name=CONCAT('sif:schema-migrate:',LEFT(SHA2(DATABASE(),256),32));
SET @hf_lock=IF(DATABASE()='factures',GET_LOCK(@hf_lock_name,0),0);
SET @hf_comp=EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_compensation_fiscal_binding');
SET @hf_scope=EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_consumption_scope');
SET @hf_logical=(@hf_scope OR EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_logical_lot') OR EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_provenance_logical_lot')
 OR EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_slice' AND COLUMN_NAME='UUID_LOT') OR EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_provenance' AND COLUMN_NAME='SOURCE_FISCAL_LINE_ID') OR EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_provenance' AND COLUMN_NAME='SOURCE_FISCAL_SCOPE'));
SET @hf_slice=(@hf_logical OR @hf_comp OR EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_slice') OR EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_binding') OR EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_fiscal_attribution'));
SET @hf_link=(@hf_slice OR EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_link') OR EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_fiscal'));
SET @hf_link_ready=(NOT @hf_link OR ((EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement') AND EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement' AND TABLE_TYPE='BASE TABLE')
 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement' AND COLUMN_NAME IN ('ID', 'UUID_MOVEMENT', 'IDEMPOTENCY_KEY', 'MOVEMENT_TYPE', 'ORDRE', 'UUID_PAYMENT', 'UUID_CREDIT', 'UUID_FACTURA', 'ID_FACTURA_LINIA', 'ID_INSC_ORIGEN', 'ID_INSC_DESTI', 'IMPORT', 'CURRENCY', 'UUID_OPERATION', 'CORRELATION_ID', 'REVERSES_UUID_MOVEMENT', 'NOTES', 'CREATED_AT', 'SOURCE_UUID_FACTURA', 'DESTINATION_UUID_FACTURA'))=20) AND (EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_link') AND EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_link' AND TABLE_TYPE='BASE TABLE')
 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_link' AND COLUMN_NAME IN ('UUID_MOVEMENT', 'UUID_FACTURA', 'ID_FACTURA_LINIA', 'COMMAND_ID', 'CREATED_AT'))=5) AND EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_link' AND NON_UNIQUE=0 GROUP BY INDEX_NAME HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='UUID_MOVEMENT')));
SET @hf_slice_ready=(NOT @hf_slice OR ((EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_slice') AND EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_slice' AND TABLE_TYPE='BASE TABLE')
 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_slice' AND COLUMN_NAME IN ('UUID_MOVEMENT', 'UUID_FACTURA', 'ID_FACTURA_LINIA', 'IMPORT', 'COMMAND_ID', 'CREATED_AT'))=6) AND EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_slice' AND NON_UNIQUE=0 GROUP BY INDEX_NAME HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='UUID_MOVEMENT,ID_FACTURA_LINIA')));
SET @hf_logical_ready=(NOT @hf_logical OR ((EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_slice') AND EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_slice' AND TABLE_TYPE='BASE TABLE')
 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_slice' AND COLUMN_NAME IN ('UUID_LOT'))=1) AND EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_slice' AND NON_UNIQUE=0 GROUP BY INDEX_NAME HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='UUID_LOT') AND (EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_provenance') AND EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_provenance' AND TABLE_TYPE='BASE TABLE')
 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_provenance' AND COLUMN_NAME IN ('ID', 'UUID_MOVEMENT', 'UUID_SOURCE_MOVEMENT', 'RELATION_TYPE', 'ORDRE', 'IMPORT', 'CREATED_AT', 'SOURCE_FISCAL_LINE_ID', 'SOURCE_FISCAL_SCOPE'))=9) AND EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_provenance' AND NON_UNIQUE=0 GROUP BY INDEX_NAME HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='UUID_MOVEMENT,UUID_SOURCE_MOVEMENT,RELATION_TYPE,SOURCE_FISCAL_SCOPE')));
SET @hf_comp_ready=(NOT @hf_comp OR ((EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_compensation_fiscal_binding') AND EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_compensation_fiscal_binding' AND TABLE_TYPE='BASE TABLE')
 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_compensation_fiscal_binding' AND COLUMN_NAME IN ('UUID_MOVEMENT', 'UUID_FACTURA', 'ID_FACTURA_LINIA', 'COMMAND_ID', 'EVIDENCE_SHA256', 'CREATED_AT'))=6) AND EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_compensation_fiscal_binding' AND NON_UNIQUE=0 GROUP BY INDEX_NAME HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='UUID_MOVEMENT')));
SET @hf_scope_ready=(NOT @hf_scope OR ((EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_consumption_scope') AND EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_consumption_scope' AND TABLE_TYPE='BASE TABLE')
 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_consumption_scope' AND COLUMN_NAME IN ('PROVENANCE_ID', 'UUID_SOURCE_MOVEMENT', 'ID_FACTURA_LINIA', 'COMMAND_ID', 'EVIDENCE_SHA256', 'CREATED_AT'))=6) AND EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_consumption_scope' AND NON_UNIQUE=0 GROUP BY INDEX_NAME HAVING GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')='PROVENANCE_ID')));
-- phpMyAdmin may be browsing information_schema: select the intended PROD
-- database explicitly. The lock and all DDL gates still require factures.
-- Four confirmed view-name collisions may be empty export stand-ins.
-- Preserve them under reserved backup names; never drop them or rename a
-- nonempty, indexed, constrained, triggered or differently shaped table.
SET @hf_base_ready=(COALESCE(@hf_lock,0)=1 AND @hf_link_ready AND @hf_slice_ready
 AND @hf_logical_ready AND @hf_comp_ready AND @hf_scope_ready
 AND COALESCE((SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_fiscal'),'VIEW')='VIEW');
SET @hf_type1=COALESCE((SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_binding'),'ABSENT');
SET @hf_backup_type1=COALESCE((SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_view_standin_20270101_binding'),'ABSENT');
SET @hf_shape1=(
 (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_binding')=5
 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_binding' AND COLUMN_NAME IN ('UUID_MOVEMENT', 'UUID_FACTURA', 'ID_FACTURA_LINIA', 'IMPORT', 'COMMAND_ID'))=5
 AND NOT EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_binding')
 AND NOT EXISTS(SELECT 1 FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='historical_fund_fiscal_binding')
 AND NOT EXISTS(SELECT 1 FROM information_schema.KEY_COLUMN_USAGE WHERE
  (TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_fund_fiscal_binding' AND REFERENCED_TABLE_NAME IS NOT NULL)
  OR (REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='historical_fund_fiscal_binding'))
);
SET @hf_rows1=1;
SET @hf_probe_sql=IF(@hf_base_ready AND @hf_type1='BASE TABLE',
 'SELECT EXISTS(SELECT 1 FROM `historical_fund_fiscal_binding` LIMIT 1) INTO @hf_rows1','SELECT NULL INTO @hf_rows1');
PREPARE hf_probe FROM @hf_probe_sql;
EXECUTE hf_probe;
DEALLOCATE PREPARE hf_probe;
SET @hf_placeholder_ok1=(@hf_type1 IN ('ABSENT','VIEW') OR
 (@hf_type1='BASE TABLE' AND @hf_shape1 AND @hf_rows1=0 AND @hf_backup_type1='ABSENT'));
SET @hf_backup_rows1=1;
SET @hf_probe_sql=IF(@hf_base_ready AND @hf_backup_type1='BASE TABLE',
 'SELECT EXISTS(SELECT 1 FROM `sif_view_standin_20270101_binding` LIMIT 1) INTO @hf_backup_rows1','SELECT NULL INTO @hf_backup_rows1');
PREPARE hf_probe FROM @hf_probe_sql;
EXECUTE hf_probe;
DEALLOCATE PREPARE hf_probe;
SET @hf_backup_ok1=(@hf_backup_type1='ABSENT' OR
 (@hf_backup_type1='BASE TABLE' AND @hf_backup_rows1=0));
SET @hf_type2=COALESCE((SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_fiscal_attribution'),'ABSENT');
SET @hf_backup_type2=COALESCE((SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_view_standin_20270101_attribution'),'ABSENT');
SET @hf_shape2=(
 (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_fiscal_attribution')=20
 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_fiscal_attribution' AND COLUMN_NAME IN ('ID', 'UUID_MOVEMENT', 'IDEMPOTENCY_KEY', 'MOVEMENT_TYPE', 'ORDRE', 'UUID_PAYMENT', 'UUID_CREDIT', 'UUID_FACTURA', 'ID_FACTURA_LINIA', 'ID_INSC_ORIGEN', 'ID_INSC_DESTI', 'IMPORT', 'CURRENCY', 'UUID_OPERATION', 'CORRELATION_ID', 'REVERSES_UUID_MOVEMENT', 'NOTES', 'CREATED_AT', 'ORIGINAL_AMOUNT', 'FISCAL_SLICE_ID'))=20
 AND NOT EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_fiscal_attribution')
 AND NOT EXISTS(SELECT 1 FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='enrollment_fund_movement_fiscal_attribution')
 AND NOT EXISTS(SELECT 1 FROM information_schema.KEY_COLUMN_USAGE WHERE
  (TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_fiscal_attribution' AND REFERENCED_TABLE_NAME IS NOT NULL)
  OR (REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='enrollment_fund_movement_fiscal_attribution'))
);
SET @hf_rows2=1;
SET @hf_probe_sql=IF(@hf_base_ready AND @hf_type2='BASE TABLE',
 'SELECT EXISTS(SELECT 1 FROM `enrollment_fund_movement_fiscal_attribution` LIMIT 1) INTO @hf_rows2','SELECT NULL INTO @hf_rows2');
PREPARE hf_probe FROM @hf_probe_sql;
EXECUTE hf_probe;
DEALLOCATE PREPARE hf_probe;
SET @hf_placeholder_ok2=(@hf_type2 IN ('ABSENT','VIEW') OR
 (@hf_type2='BASE TABLE' AND @hf_shape2 AND @hf_rows2=0 AND @hf_backup_type2='ABSENT'));
SET @hf_backup_rows2=1;
SET @hf_probe_sql=IF(@hf_base_ready AND @hf_backup_type2='BASE TABLE',
 'SELECT EXISTS(SELECT 1 FROM `sif_view_standin_20270101_attribution` LIMIT 1) INTO @hf_backup_rows2','SELECT NULL INTO @hf_backup_rows2');
PREPARE hf_probe FROM @hf_probe_sql;
EXECUTE hf_probe;
DEALLOCATE PREPARE hf_probe;
SET @hf_backup_ok2=(@hf_backup_type2='ABSENT' OR
 (@hf_backup_type2='BASE TABLE' AND @hf_backup_rows2=0));
SET @hf_type3=COALESCE((SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_logical_lot'),'ABSENT');
SET @hf_backup_type3=COALESCE((SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_view_standin_20270101_movement_lot'),'ABSENT');
SET @hf_shape3=(
 (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_logical_lot')=22
 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_logical_lot' AND COLUMN_NAME IN ('ID', 'UUID_MOVEMENT', 'IDEMPOTENCY_KEY', 'MOVEMENT_TYPE', 'ORDRE', 'UUID_PAYMENT', 'UUID_CREDIT', 'UUID_FACTURA', 'ID_FACTURA_LINIA', 'ID_INSC_ORIGEN', 'ID_INSC_DESTI', 'IMPORT', 'CURRENCY', 'UUID_OPERATION', 'CORRELATION_ID', 'REVERSES_UUID_MOVEMENT', 'NOTES', 'CREATED_AT', 'SOURCE_UUID_FACTURA', 'DESTINATION_UUID_FACTURA', 'ORIGINAL_UUID_MOVEMENT', 'SOURCE_FISCAL_LINE_ID'))=22
 AND NOT EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_logical_lot')
 AND NOT EXISTS(SELECT 1 FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='enrollment_fund_movement_logical_lot')
 AND NOT EXISTS(SELECT 1 FROM information_schema.KEY_COLUMN_USAGE WHERE
  (TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_movement_logical_lot' AND REFERENCED_TABLE_NAME IS NOT NULL)
  OR (REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='enrollment_fund_movement_logical_lot'))
);
SET @hf_rows3=1;
SET @hf_probe_sql=IF(@hf_base_ready AND @hf_type3='BASE TABLE',
 'SELECT EXISTS(SELECT 1 FROM `enrollment_fund_movement_logical_lot` LIMIT 1) INTO @hf_rows3','SELECT NULL INTO @hf_rows3');
PREPARE hf_probe FROM @hf_probe_sql;
EXECUTE hf_probe;
DEALLOCATE PREPARE hf_probe;
SET @hf_placeholder_ok3=(@hf_type3 IN ('ABSENT','VIEW') OR
 (@hf_type3='BASE TABLE' AND @hf_shape3 AND @hf_rows3=0 AND @hf_backup_type3='ABSENT'));
SET @hf_backup_rows3=1;
SET @hf_probe_sql=IF(@hf_base_ready AND @hf_backup_type3='BASE TABLE',
 'SELECT EXISTS(SELECT 1 FROM `sif_view_standin_20270101_movement_lot` LIMIT 1) INTO @hf_backup_rows3','SELECT NULL INTO @hf_backup_rows3');
PREPARE hf_probe FROM @hf_probe_sql;
EXECUTE hf_probe;
DEALLOCATE PREPARE hf_probe;
SET @hf_backup_ok3=(@hf_backup_type3='ABSENT' OR
 (@hf_backup_type3='BASE TABLE' AND @hf_backup_rows3=0));
SET @hf_type4=COALESCE((SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_provenance_logical_lot'),'ABSENT');
SET @hf_backup_type4=COALESCE((SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_view_standin_20270101_provenance_lot'),'ABSENT');
SET @hf_shape4=(
 (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_provenance_logical_lot')=9
 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_provenance_logical_lot' AND COLUMN_NAME IN ('ID', 'UUID_MOVEMENT', 'UUID_SOURCE_MOVEMENT', 'RELATION_TYPE', 'ORDRE', 'IMPORT', 'CREATED_AT', 'ORIGINAL_UUID_SOURCE_MOVEMENT', 'SOURCE_FISCAL_LINE_ID'))=9
 AND NOT EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_provenance_logical_lot')
 AND NOT EXISTS(SELECT 1 FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='enrollment_fund_provenance_logical_lot')
 AND NOT EXISTS(SELECT 1 FROM information_schema.KEY_COLUMN_USAGE WHERE
  (TABLE_SCHEMA=DATABASE() AND TABLE_NAME='enrollment_fund_provenance_logical_lot' AND REFERENCED_TABLE_NAME IS NOT NULL)
  OR (REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='enrollment_fund_provenance_logical_lot'))
);
SET @hf_rows4=1;
SET @hf_probe_sql=IF(@hf_base_ready AND @hf_type4='BASE TABLE',
 'SELECT EXISTS(SELECT 1 FROM `enrollment_fund_provenance_logical_lot` LIMIT 1) INTO @hf_rows4','SELECT NULL INTO @hf_rows4');
PREPARE hf_probe FROM @hf_probe_sql;
EXECUTE hf_probe;
DEALLOCATE PREPARE hf_probe;
SET @hf_placeholder_ok4=(@hf_type4 IN ('ABSENT','VIEW') OR
 (@hf_type4='BASE TABLE' AND @hf_shape4 AND @hf_rows4=0 AND @hf_backup_type4='ABSENT'));
SET @hf_backup_rows4=1;
SET @hf_probe_sql=IF(@hf_base_ready AND @hf_backup_type4='BASE TABLE',
 'SELECT EXISTS(SELECT 1 FROM `sif_view_standin_20270101_provenance_lot` LIMIT 1) INTO @hf_backup_rows4','SELECT NULL INTO @hf_backup_rows4');
PREPARE hf_probe FROM @hf_probe_sql;
EXECUTE hf_probe;
DEALLOCATE PREPARE hf_probe;
SET @hf_backup_ok4=(@hf_backup_type4='ABSENT' OR
 (@hf_backup_type4='BASE TABLE' AND @hf_backup_rows4=0));
SET @hf_standins_ready=(@hf_base_ready AND @hf_placeholder_ok1 AND @hf_backup_ok1 AND @hf_placeholder_ok2 AND @hf_backup_ok2 AND @hf_placeholder_ok3 AND @hf_backup_ok3 AND @hf_placeholder_ok4 AND @hf_backup_ok4);
SELECT DATABASE() AS BD_ACTUAL,@hf_base_ready AS PHYSICAL_BASES_READY,@hf_standins_ready AS STANDINS_READY;
SELECT 'historical_fund_fiscal_binding' AS OBJECT_NAME,@hf_type1 AS OBJECT_TYPE,@hf_shape1 AS EMPTY_SHAPE_OK,@hf_rows1 AS HAS_ROWS,@hf_backup_type1 AS BACKUP_TYPE,@hf_placeholder_ok1 AS SLOT_OK,@hf_backup_ok1 AS BACKUP_OK
UNION ALL
SELECT 'enrollment_fund_movement_fiscal_attribution' AS OBJECT_NAME,@hf_type2 AS OBJECT_TYPE,@hf_shape2 AS EMPTY_SHAPE_OK,@hf_rows2 AS HAS_ROWS,@hf_backup_type2 AS BACKUP_TYPE,@hf_placeholder_ok2 AS SLOT_OK,@hf_backup_ok2 AS BACKUP_OK
UNION ALL
SELECT 'enrollment_fund_movement_logical_lot' AS OBJECT_NAME,@hf_type3 AS OBJECT_TYPE,@hf_shape3 AS EMPTY_SHAPE_OK,@hf_rows3 AS HAS_ROWS,@hf_backup_type3 AS BACKUP_TYPE,@hf_placeholder_ok3 AS SLOT_OK,@hf_backup_ok3 AS BACKUP_OK
UNION ALL
SELECT 'enrollment_fund_provenance_logical_lot' AS OBJECT_NAME,@hf_type4 AS OBJECT_TYPE,@hf_shape4 AS EMPTY_SHAPE_OK,@hf_rows4 AS HAS_ROWS,@hf_backup_type4 AS BACKUP_TYPE,@hf_placeholder_ok4 AS SLOT_OK,@hf_backup_ok4 AS BACKUP_OK;
SET @hf_rename_parts=CONCAT_WS(', ',
 IF(@hf_type1='BASE TABLE','`historical_fund_fiscal_binding` TO `sif_view_standin_20270101_binding`',NULL),
 IF(@hf_type2='BASE TABLE','`enrollment_fund_movement_fiscal_attribution` TO `sif_view_standin_20270101_attribution`',NULL),
 IF(@hf_type3='BASE TABLE','`enrollment_fund_movement_logical_lot` TO `sif_view_standin_20270101_movement_lot`',NULL),
 IF(@hf_type4='BASE TABLE','`enrollment_fund_provenance_logical_lot` TO `sif_view_standin_20270101_provenance_lot`',NULL));
-- One atomic RENAME for the entire verified placeholder set. An interrupted
-- run can resume: the reserved backup names are kept and audited, not reused.
SET @hf_rename_sql=IF(@hf_standins_ready AND LENGTH(@hf_rename_parts)>0,
 CONCAT('RENAME TABLE ',@hf_rename_parts),'SELECT ''STANDIN RENAME SKIPPED'' AS REPAIR_STATUS');
PREPARE hf_rename FROM @hf_rename_sql;
EXECUTE hf_rename;
DEALLOCATE PREPARE hf_rename;
SET @hf_backup_type1=COALESCE((SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_view_standin_20270101_binding'),'ABSENT');
SET @hf_backup_rows1=1;
SET @hf_probe_sql=IF(@hf_standins_ready AND @hf_backup_type1='BASE TABLE',
 'SELECT EXISTS(SELECT 1 FROM `sif_view_standin_20270101_binding` LIMIT 1) INTO @hf_backup_rows1','SELECT NULL INTO @hf_backup_rows1');
PREPARE hf_probe FROM @hf_probe_sql;
EXECUTE hf_probe;
DEALLOCATE PREPARE hf_probe;
SET @hf_backup_ok1=(@hf_backup_type1='ABSENT' OR
 (@hf_backup_type1='BASE TABLE' AND @hf_backup_rows1=0));
SET @hf_backup_type2=COALESCE((SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_view_standin_20270101_attribution'),'ABSENT');
SET @hf_backup_rows2=1;
SET @hf_probe_sql=IF(@hf_standins_ready AND @hf_backup_type2='BASE TABLE',
 'SELECT EXISTS(SELECT 1 FROM `sif_view_standin_20270101_attribution` LIMIT 1) INTO @hf_backup_rows2','SELECT NULL INTO @hf_backup_rows2');
PREPARE hf_probe FROM @hf_probe_sql;
EXECUTE hf_probe;
DEALLOCATE PREPARE hf_probe;
SET @hf_backup_ok2=(@hf_backup_type2='ABSENT' OR
 (@hf_backup_type2='BASE TABLE' AND @hf_backup_rows2=0));
SET @hf_backup_type3=COALESCE((SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_view_standin_20270101_movement_lot'),'ABSENT');
SET @hf_backup_rows3=1;
SET @hf_probe_sql=IF(@hf_standins_ready AND @hf_backup_type3='BASE TABLE',
 'SELECT EXISTS(SELECT 1 FROM `sif_view_standin_20270101_movement_lot` LIMIT 1) INTO @hf_backup_rows3','SELECT NULL INTO @hf_backup_rows3');
PREPARE hf_probe FROM @hf_probe_sql;
EXECUTE hf_probe;
DEALLOCATE PREPARE hf_probe;
SET @hf_backup_ok3=(@hf_backup_type3='ABSENT' OR
 (@hf_backup_type3='BASE TABLE' AND @hf_backup_rows3=0));
SET @hf_backup_type4=COALESCE((SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_view_standin_20270101_provenance_lot'),'ABSENT');
SET @hf_backup_rows4=1;
SET @hf_probe_sql=IF(@hf_standins_ready AND @hf_backup_type4='BASE TABLE',
 'SELECT EXISTS(SELECT 1 FROM `sif_view_standin_20270101_provenance_lot` LIMIT 1) INTO @hf_backup_rows4','SELECT NULL INTO @hf_backup_rows4');
PREPARE hf_probe FROM @hf_probe_sql;
EXECUTE hf_probe;
DEALLOCATE PREPARE hf_probe;
SET @hf_backup_ok4=(@hf_backup_type4='ABSENT' OR
 (@hf_backup_type4='BASE TABLE' AND @hf_backup_rows4=0));
SET @hf_backups_empty=(@hf_backup_ok1 AND @hf_backup_ok2 AND @hf_backup_ok3 AND @hf_backup_ok4);
SET @hf_view_slots=NOT EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME IN ('enrollment_fund_movement_fiscal', 'historical_fund_fiscal_binding', 'enrollment_fund_movement_fiscal_attribution', 'enrollment_fund_movement_logical_lot', 'enrollment_fund_provenance_logical_lot') AND TABLE_TYPE<>'VIEW');
SET @hf_ready=(@hf_standins_ready AND @hf_backups_empty AND @hf_view_slots);
SELECT DATABASE() AS BD_ACTUAL,@hf_lock AS SCHEMA_LOCK,@hf_ready AS READY,
 @hf_link AS LINK_INSTALLED,@hf_link_ready AS LINK_BASES_OK,
 @hf_slice AS SLICE_INSTALLED,@hf_slice_ready AS SLICE_BASES_OK,
 @hf_logical AS LOGICAL_INSTALLED,@hf_logical_ready AS LOGICAL_BASES_OK,
 @hf_comp AS COMPENSATION_INSTALLED,@hf_comp_ready AS COMPENSATION_BASE_OK,
 @hf_scope AS SCOPE_INSTALLED,@hf_scope_ready AS SCOPE_BASE_OK,@hf_view_slots AS VIEW_NAMES_OK,
 @hf_standins_ready AS STANDINS_READY,@hf_backups_empty AS BACKUPS_EMPTY;
SET @hf_sql=IF(@hf_ready AND @hf_link,IF(@hf_comp,'CREATE OR REPLACE ALGORITHM=MERGE SQL SECURITY INVOKER VIEW enrollment_fund_movement_fiscal AS
SELECT m.ID,m.UUID_MOVEMENT,m.IDEMPOTENCY_KEY,m.MOVEMENT_TYPE,m.ORDRE,
       m.UUID_PAYMENT,m.UUID_CREDIT,
       COALESCE(CONVERT(m.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci,CONVERT(l.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci,CONVERT(c.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci) AS UUID_FACTURA,
       COALESCE(m.ID_FACTURA_LINIA,l.ID_FACTURA_LINIA,c.ID_FACTURA_LINIA) AS ID_FACTURA_LINIA,
       m.ID_INSC_ORIGEN,m.ID_INSC_DESTI,m.IMPORT,m.CURRENCY,m.UUID_OPERATION,
       m.CORRELATION_ID,m.REVERSES_UUID_MOVEMENT,m.NOTES,m.CREATED_AT,m.SOURCE_UUID_FACTURA,m.DESTINATION_UUID_FACTURA
FROM enrollment_fund_movement m
LEFT JOIN historical_fund_fiscal_link l ON l.UUID_MOVEMENT=m.UUID_MOVEMENT
LEFT JOIN historical_compensation_fiscal_binding c ON c.UUID_MOVEMENT=m.UUID_MOVEMENT','CREATE OR REPLACE ALGORITHM=MERGE SQL SECURITY INVOKER VIEW enrollment_fund_movement_fiscal AS
SELECT m.ID,m.UUID_MOVEMENT,m.IDEMPOTENCY_KEY,m.MOVEMENT_TYPE,m.ORDRE,
       m.UUID_PAYMENT,m.UUID_CREDIT,
       COALESCE(CONVERT(m.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci,CONVERT(l.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci) AS UUID_FACTURA,
       COALESCE(m.ID_FACTURA_LINIA,l.ID_FACTURA_LINIA) AS ID_FACTURA_LINIA,
       m.ID_INSC_ORIGEN,m.ID_INSC_DESTI,m.IMPORT,m.CURRENCY,m.UUID_OPERATION,
       m.CORRELATION_ID,m.REVERSES_UUID_MOVEMENT,m.NOTES,m.CREATED_AT,m.SOURCE_UUID_FACTURA,m.DESTINATION_UUID_FACTURA
FROM enrollment_fund_movement m
LEFT JOIN historical_fund_fiscal_link l ON l.UUID_MOVEMENT=m.UUID_MOVEMENT'),'SELECT ''enrollment_fund_movement_fiscal: SKIPPED (not installed or dependencies not ready)'' AS REPAIR_STATUS');
PREPARE hf_stmt FROM @hf_sql;
EXECUTE hf_stmt;
DEALLOCATE PREPARE hf_stmt;
SET @hf_sql=IF(@hf_ready AND @hf_slice,'CREATE OR REPLACE SQL SECURITY INVOKER VIEW historical_fund_fiscal_binding AS
SELECT CONVERT(l.UUID_MOVEMENT USING utf8mb4) COLLATE utf8mb4_unicode_ci AS UUID_MOVEMENT,CONVERT(l.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci AS UUID_FACTURA,l.ID_FACTURA_LINIA,m.IMPORT,CONVERT(l.COMMAND_ID USING utf8mb4) COLLATE utf8mb4_unicode_ci AS COMMAND_ID
FROM historical_fund_fiscal_link l JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=l.UUID_MOVEMENT
UNION ALL
SELECT CONVERT(UUID_MOVEMENT USING utf8mb4) COLLATE utf8mb4_unicode_ci,CONVERT(UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci,ID_FACTURA_LINIA,IMPORT,CONVERT(COMMAND_ID USING utf8mb4) COLLATE utf8mb4_unicode_ci
FROM historical_fund_fiscal_slice','SELECT ''historical_fund_fiscal_binding: SKIPPED (not installed or dependencies not ready)'' AS REPAIR_STATUS');
PREPARE hf_stmt FROM @hf_sql;
EXECUTE hf_stmt;
DEALLOCATE PREPARE hf_stmt;
SET @hf_sql=IF(@hf_ready AND @hf_slice,'CREATE OR REPLACE SQL SECURITY INVOKER VIEW enrollment_fund_movement_fiscal_attribution AS
SELECT m.ID,m.UUID_MOVEMENT,m.IDEMPOTENCY_KEY,m.MOVEMENT_TYPE,m.ORDRE,
       m.UUID_PAYMENT,m.UUID_CREDIT,CONVERT(m.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci AS UUID_FACTURA,m.ID_FACTURA_LINIA,
       m.ID_INSC_ORIGEN,m.ID_INSC_DESTI,m.IMPORT,m.CURRENCY,m.UUID_OPERATION,
       m.CORRELATION_ID,m.REVERSES_UUID_MOVEMENT,m.NOTES,m.CREATED_AT,
       m.IMPORT AS ORIGINAL_AMOUNT,CAST(NULL AS CHAR(80) CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci AS FISCAL_SLICE_ID
FROM enrollment_fund_movement_fiscal m
WHERE NOT EXISTS (SELECT 1 FROM historical_fund_fiscal_slice s WHERE s.UUID_MOVEMENT=m.UUID_MOVEMENT)
UNION ALL
SELECT m.ID,m.UUID_MOVEMENT,m.IDEMPOTENCY_KEY,m.MOVEMENT_TYPE,m.ORDRE,
       m.UUID_PAYMENT,m.UUID_CREDIT,CONVERT(s.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci,s.ID_FACTURA_LINIA,
       m.ID_INSC_ORIGEN,m.ID_INSC_DESTI,s.IMPORT,m.CURRENCY,m.UUID_OPERATION,
       m.CORRELATION_ID,m.REVERSES_UUID_MOVEMENT,m.NOTES,m.CREATED_AT,
       m.IMPORT,CONVERT(CONCAT(m.UUID_MOVEMENT,'':'',s.ID_FACTURA_LINIA) USING utf8mb4) COLLATE utf8mb4_unicode_ci
FROM enrollment_fund_movement_fiscal m
JOIN historical_fund_fiscal_slice s ON s.UUID_MOVEMENT=m.UUID_MOVEMENT','SELECT ''enrollment_fund_movement_fiscal_attribution: SKIPPED (not installed or dependencies not ready)'' AS REPAIR_STATUS');
PREPARE hf_stmt FROM @hf_sql;
EXECUTE hf_stmt;
DEALLOCATE PREPARE hf_stmt;
SET @hf_sql=IF(@hf_ready AND @hf_logical,'CREATE OR REPLACE SQL SECURITY INVOKER VIEW enrollment_fund_movement_logical_lot AS
SELECT m.ID,CONVERT(m.UUID_MOVEMENT USING utf8mb4) COLLATE utf8mb4_unicode_ci AS UUID_MOVEMENT,m.IDEMPOTENCY_KEY,m.MOVEMENT_TYPE,m.ORDRE,
       m.UUID_PAYMENT,m.UUID_CREDIT,CONVERT(m.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci AS UUID_FACTURA,m.ID_FACTURA_LINIA,
       m.ID_INSC_ORIGEN,m.ID_INSC_DESTI,m.IMPORT,m.CURRENCY,m.UUID_OPERATION,
       m.CORRELATION_ID,m.REVERSES_UUID_MOVEMENT,m.NOTES,m.CREATED_AT,
       m.SOURCE_UUID_FACTURA,m.DESTINATION_UUID_FACTURA,
       m.UUID_MOVEMENT AS ORIGINAL_UUID_MOVEMENT, CAST(NULL AS SIGNED) AS SOURCE_FISCAL_LINE_ID
FROM enrollment_fund_movement_fiscal m
WHERE NOT EXISTS (SELECT 1 FROM historical_fund_fiscal_slice s WHERE s.UUID_MOVEMENT=m.UUID_MOVEMENT)
UNION ALL
SELECT m.ID,CONVERT(s.UUID_LOT USING utf8mb4) COLLATE utf8mb4_unicode_ci,m.IDEMPOTENCY_KEY,m.MOVEMENT_TYPE,m.ORDRE,
       m.UUID_PAYMENT,m.UUID_CREDIT,CONVERT(s.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci,s.ID_FACTURA_LINIA,
       m.ID_INSC_ORIGEN,m.ID_INSC_DESTI,s.IMPORT,m.CURRENCY,m.UUID_OPERATION,
       m.CORRELATION_ID,m.REVERSES_UUID_MOVEMENT,m.NOTES,m.CREATED_AT,
       m.SOURCE_UUID_FACTURA,m.DESTINATION_UUID_FACTURA,m.UUID_MOVEMENT,s.ID_FACTURA_LINIA
FROM enrollment_fund_movement_fiscal m
JOIN historical_fund_fiscal_slice s ON s.UUID_MOVEMENT=m.UUID_MOVEMENT','SELECT ''enrollment_fund_movement_logical_lot: SKIPPED (not installed or dependencies not ready)'' AS REPAIR_STATUS');
PREPARE hf_stmt FROM @hf_sql;
EXECUTE hf_stmt;
DEALLOCATE PREPARE hf_stmt;
SET @hf_sql=IF(@hf_ready AND @hf_logical,IF(@hf_scope,'CREATE OR REPLACE SQL SECURITY INVOKER VIEW enrollment_fund_provenance_logical_lot AS
SELECT p.ID,p.UUID_MOVEMENT,COALESCE(CONVERT(s.UUID_LOT USING utf8mb4) COLLATE utf8mb4_unicode_ci,CONVERT(p.UUID_SOURCE_MOVEMENT USING utf8mb4) COLLATE utf8mb4_unicode_ci) AS UUID_SOURCE_MOVEMENT,
       p.RELATION_TYPE,p.ORDRE,p.IMPORT,p.CREATED_AT,
       p.UUID_SOURCE_MOVEMENT AS ORIGINAL_UUID_SOURCE_MOVEMENT,COALESCE(p.SOURCE_FISCAL_LINE_ID,h.ID_FACTURA_LINIA) AS SOURCE_FISCAL_LINE_ID
FROM enrollment_fund_movement_provenance p
LEFT JOIN historical_fund_consumption_scope h ON h.PROVENANCE_ID=p.ID
    AND h.UUID_SOURCE_MOVEMENT=p.UUID_SOURCE_MOVEMENT AND p.SOURCE_FISCAL_LINE_ID IS NULL
LEFT JOIN historical_fund_fiscal_slice s ON s.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT
    AND s.ID_FACTURA_LINIA=COALESCE(p.SOURCE_FISCAL_LINE_ID,h.ID_FACTURA_LINIA)','CREATE OR REPLACE SQL SECURITY INVOKER VIEW enrollment_fund_provenance_logical_lot AS
SELECT p.ID,p.UUID_MOVEMENT,COALESCE(CONVERT(s.UUID_LOT USING utf8mb4) COLLATE utf8mb4_unicode_ci,CONVERT(p.UUID_SOURCE_MOVEMENT USING utf8mb4) COLLATE utf8mb4_unicode_ci) AS UUID_SOURCE_MOVEMENT,
       p.RELATION_TYPE,p.ORDRE,p.IMPORT,p.CREATED_AT,
       p.UUID_SOURCE_MOVEMENT AS ORIGINAL_UUID_SOURCE_MOVEMENT,p.SOURCE_FISCAL_LINE_ID
FROM enrollment_fund_movement_provenance p
LEFT JOIN historical_fund_fiscal_slice s ON s.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT
    AND s.ID_FACTURA_LINIA=p.SOURCE_FISCAL_LINE_ID'),'SELECT ''enrollment_fund_provenance_logical_lot: SKIPPED (not installed or dependencies not ready)'' AS REPAIR_STATUS');
PREPARE hf_stmt FROM @hf_sql;
EXECUTE hf_stmt;
DEALLOCATE PREPARE hf_stmt;

-- Review exact object types; do not infer missing objects are empty records.
SELECT TABLE_NAME,TABLE_TYPE FROM information_schema.TABLES
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('historical_fund_fiscal_link', 'historical_fund_fiscal_slice', 'historical_compensation_fiscal_binding', 'historical_fund_consumption_scope', 'enrollment_fund_movement', 'enrollment_fund_movement_provenance', 'enrollment_fund_movement_fiscal', 'historical_fund_fiscal_binding', 'enrollment_fund_movement_fiscal_attribution', 'enrollment_fund_movement_logical_lot', 'enrollment_fund_provenance_logical_lot') ORDER BY TABLE_NAME;
SELECT TABLE_NAME,SECURITY_TYPE FROM information_schema.VIEWS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('enrollment_fund_movement_fiscal', 'historical_fund_fiscal_binding', 'enrollment_fund_movement_fiscal_attribution', 'enrollment_fund_movement_logical_lot', 'enrollment_fund_provenance_logical_lot') ORDER BY TABLE_NAME;
SELECT TABLE_NAME,TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME IN ('sif_view_standin_20270101_binding', 'sif_view_standin_20270101_attribution', 'sif_view_standin_20270101_movement_lot', 'sif_view_standin_20270101_provenance_lot') ORDER BY TABLE_NAME;
-- Separate inventory of write guards from the original migrations: do not
-- create them implicitly or call any historical writer from this repair.
SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE FROM information_schema.TRIGGERS
 WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME IN
 ('historical_fiscal_provenance_insert_guard','historical_fiscal_raw_reversal_guard',
 'historical_consumption_scope_insert_guard','historical_consumption_scope_update_guard','historical_consumption_scope_delete_guard',
 'historical_compensation_binding_insert_guard','historical_compensation_binding_update_guard','historical_compensation_binding_delete_guard')
 ORDER BY TRIGGER_NAME;
SELECT IF(@hf_lock=1,RELEASE_LOCK(@hf_lock_name),NULL) AS SCHEMA_LOCK_RELEASED;
SET SESSION lock_wait_timeout=@hf_previous_lock_wait_timeout;

