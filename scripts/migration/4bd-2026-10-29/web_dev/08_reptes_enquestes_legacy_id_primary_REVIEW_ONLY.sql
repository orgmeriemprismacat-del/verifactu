-- REVIEW ONLY / WEB_DEV. Legacy reptes_enquestes has ID NOT NULL but
-- NO physical PRIMARY KEY in the 28/10 source/target DDL.
-- Original source dump: 337 rows / 337 unique IDs, WEB_DEV: 330 / 330.
-- Missing seven rows remain REVIEW until MySQL8 confirms zero duplicates.
-- Do not execute this file automatically, or treat dump proof as current DB proof.
SELECT DATABASE() AS selected_schema;
SELECT COUNT(*) AS physical_rows,COUNT(DISTINCT ID) AS distinct_ids,
       SUM(ID IS NULL) AS null_ids FROM `web_dev`.`reptes_enquestes`;
SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='web_dev' AND TABLE_NAME='reptes_enquestes'
ORDER BY INDEX_NAME,SEQ_IN_INDEX;
-- Only after backup + same-session DBA approval and exhaustive source/dest
-- identity uniqueness preflight. Adding the primary key is a schema decision.
-- Uncomment and execute separately after reviewing current records:
-- ALTER TABLE `web_dev`.`reptes_enquestes` ADD PRIMARY KEY (`ID`);
-- Re-export information_schema, update verified_pk_map only after acceptance,
-- regenerate private missing-ID delta; NEVER invent a PK in the old dump.
