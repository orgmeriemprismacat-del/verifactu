-- SELECT ONLY. Physical PK confirmed in the pinned source and target dumps
-- and isolated MySQL 8.4 reconstruction on 2026-10-29.
-- Supersedes the prior erroneous claim that reptes_enquestes had no PK.
-- Seven absent source IDs are handled by the private missing-PK generator.
-- No ADD PRIMARY KEY statement is required or authorized by this diagnostic.
-- Live physical PK and conflicts must still pass the nonfiscal runner preflight.
SELECT DATABASE() AS selected_schema;
SELECT COUNT(*) AS physical_rows,COUNT(DISTINCT `ID`) AS distinct_ids,
       SUM(`ID` IS NULL) AS null_ids FROM `web_dev`.`reptes_enquestes`;
SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='web_dev' AND TABLE_NAME='reptes_enquestes'
ORDER BY INDEX_NAME,SEQ_IN_INDEX;
