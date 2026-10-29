-- SELECT ONLY. Physical PK confirmed in the pinned source and target dumps
-- and isolated MySQL 8.4 reconstruction on 2026-10-29.
-- Supersedes the prior erroneous claim that informe_tutor had no PK.
-- Five absent source IDs are handled by the private missing-PK generator.
-- No ADD PRIMARY KEY statement is required or authorized by this diagnostic.
-- Live physical PK and conflicts must still pass the nonfiscal runner preflight.
SELECT DATABASE() AS selected_schema;
SELECT COUNT(*) AS physical_rows,COUNT(DISTINCT `id`) AS distinct_ids,
       SUM(`id` IS NULL) AS null_ids FROM `gestio_dev`.`informe_tutor`;
SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='gestio_dev' AND TABLE_NAME='informe_tutor'
ORDER BY INDEX_NAME,SEQ_IN_INDEX;
