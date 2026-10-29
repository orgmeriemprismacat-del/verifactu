-- SELECT-only MySQL8 / phpMyAdmin. Select the intended WEB schema in the UI.
-- No ID is reserved; no sequence, enrollment or group is modified.
-- Run metadata first. If a required table/column is absent, STOP for schema review.
SELECT TABLE_NAME,ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('idpag_sequence','inscripcions','respGrups')
ORDER BY TABLE_NAME;

SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE()
  AND ((TABLE_NAME='idpag_sequence' AND COLUMN_NAME IN ('ID','LAST_IDPAG'))
       OR (TABLE_NAME IN ('inscripcions','respGrups') AND COLUMN_NAME='IDPAG'))
ORDER BY TABLE_NAME,ORDINAL_POSITION;

-- The following SELECTs require all three physical tables above.
SELECT 'inscripcions' AS source_table,COUNT(*) AS source_rows,
       COALESCE(MAX(IDPAG),0) AS max_idpag,COALESCE(SUM(IDPAG<0),0) AS negative_idpags
FROM inscripcions
UNION ALL
SELECT 'respGrups',COUNT(*),COALESCE(MAX(IDPAG),0),COALESCE(SUM(IDPAG<0),0)
FROM respGrups;

SELECT (SELECT COUNT(*) FROM idpag_sequence) AS sequence_rows,
       (SELECT LAST_IDPAG FROM idpag_sequence WHERE ID=1) AS sequence_highwater,
       GREATEST((SELECT COALESCE(MAX(IDPAG),0) FROM inscripcions),
                (SELECT COALESCE(MAX(IDPAG),0) FROM respGrups)) AS minimum_highwater,
       CASE WHEN (SELECT COUNT(*) FROM idpag_sequence)=1
         AND (SELECT LAST_IDPAG FROM idpag_sequence WHERE ID=1)>=
             GREATEST((SELECT COALESCE(MAX(IDPAG),0) FROM inscripcions),
                      (SELECT COALESCE(MAX(IDPAG),0) FROM respGrups))
       THEN 'HIGHWATER_NOT_BEHIND' ELSE 'REVIEW_REQUIRED' END AS highwater_state;

SELECT IS_FREE_LOCK('prisma_inscripcions_idpag_allocator') AS allocator_lock_currently_free;
-- A free lock is not proof that legacy/import writers are quiesced.
-- After a reviewed data import, reconcile through reconcile_idpag_highwater.py
-- under the same named lock as PHP allocators and explicit writer quiescence.
