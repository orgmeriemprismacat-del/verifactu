-- REVIEW ONLY / GESTIO_DEV. informe_tutor has id NOT NULL but NO
-- physical PRIMARY KEY in the 28/10 source/target DDL.
-- Original dump 3245 / 3245 unique id; GESTIO_DEV 3240 / 3240.
-- Five missing records remain REVIEW pending MySQL8 uniqueness/owner.
SELECT DATABASE() AS selected_schema;
SELECT COUNT(*) AS physical_rows,COUNT(DISTINCT id) AS distinct_ids,
       SUM(id IS NULL) AS null_ids FROM `gestio_dev`.`informe_tutor`;
SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='gestio_dev' AND TABLE_NAME='informe_tutor'
ORDER BY INDEX_NAME,SEQ_IN_INDEX;
-- DBA review only: prove no duplicate/null IDs across source and target,
-- no conflicting owner use, backup + rollback plan.
-- ALTER TABLE `gestio_dev`.`informe_tutor` ADD PRIMARY KEY (`id`);
-- After physical acceptance, amend verified_pk_map and regenerate private
-- delta of 5 original IDs. Never add fiscal columns or SIF effects.
