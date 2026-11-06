-- MySQL 8 / phpMyAdmin. Select the database in the UI before running.
-- SELECT-only metadata diagnostic: this DOES NOT execute the generated queries.
-- It enumerates declared physical FKs, never infers a relationship by a name.
-- Run the returned SELECTs separately under the later controlled review and
-- retain each result with its schema/table/constraint. No data is changed.
-- Composite FKs use MySQL MATCH SIMPLE: if ANY child column is NULL, that row
-- does not require a parent. A zero-FK inventory means zero FKs enumerated,
-- not zero orphans and not complete coverage of PHP/cross-service references.
SELECT DATABASE() AS selected_schema, @@server_uuid AS server_uuid,
       VERSION() AS mysql_version, @@SESSION.group_concat_max_len AS concat_limit;

WITH declared_columns AS (
  SELECT k.TABLE_SCHEMA, k.TABLE_NAME, k.CONSTRAINT_NAME, k.ORDINAL_POSITION,
         k.REFERENCED_TABLE_SCHEMA, k.REFERENCED_TABLE_NAME, r.MATCH_OPTION,
         CONCAT('c.`', REPLACE(k.COLUMN_NAME, '`', '``'), '` IS NOT NULL') AS child_nonnull,
         CONCAT('p.`', REPLACE(k.REFERENCED_COLUMN_NAME, '`', '``'), '` = c.`',
                REPLACE(k.COLUMN_NAME, '`', '``'), '`') AS parent_match
  FROM information_schema.KEY_COLUMN_USAGE AS k
  JOIN information_schema.REFERENTIAL_CONSTRAINTS AS r
    ON BINARY r.CONSTRAINT_SCHEMA=BINARY k.CONSTRAINT_SCHEMA
   AND BINARY r.CONSTRAINT_NAME=BINARY k.CONSTRAINT_NAME AND BINARY r.TABLE_NAME=BINARY k.TABLE_NAME
  WHERE BINARY k.TABLE_SCHEMA=BINARY DATABASE() AND k.REFERENCED_TABLE_NAME IS NOT NULL
), declared_fks AS (
  SELECT TABLE_SCHEMA, TABLE_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_SCHEMA,
         REFERENCED_TABLE_NAME, MATCH_OPTION, COUNT(*) AS fk_column_count,
         SUM(OCTET_LENGTH(child_nonnull)) + (COUNT(*)-1)*5 AS child_predicate_bytes,
         SUM(OCTET_LENGTH(parent_match)) + (COUNT(*)-1)*5 AS join_predicate_bytes,
         GROUP_CONCAT(child_nonnull ORDER BY ORDINAL_POSITION SEPARATOR ' AND ') AS nonnull_predicate,
         GROUP_CONCAT(parent_match ORDER BY ORDINAL_POSITION SEPARATOR ' AND ') AS join_predicate
  FROM declared_columns
  GROUP BY TABLE_SCHEMA, TABLE_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_SCHEMA,
           REFERENCED_TABLE_NAME, MATCH_OPTION
)
SELECT TABLE_SCHEMA, TABLE_NAME, CONSTRAINT_NAME, REFERENCED_TABLE_SCHEMA,
       REFERENCED_TABLE_NAME, fk_column_count,
       'DECLARED_PHYSICAL_FOREIGN_KEY' AS relationship_kind,
       CASE
         WHEN BINARY REFERENCED_TABLE_SCHEMA<>BINARY TABLE_SCHEMA THEN 'OUTSIDE_SELECTED_SCHEMA_REVIEW'
         WHEN MATCH_OPTION NOT IN ('NONE','SIMPLE') THEN 'MATCH_OPTION_REVIEW'
         WHEN child_predicate_bytes>@@SESSION.group_concat_max_len
           OR join_predicate_bytes>@@SESSION.group_concat_max_len THEN 'CONCAT_LIMIT_REVIEW'
         ELSE 'QUERY_PREPARED_NOT_EXECUTED'
       END AS diagnostic_status,
       CASE
         WHEN BINARY REFERENCED_TABLE_SCHEMA=BINARY TABLE_SCHEMA AND MATCH_OPTION IN ('NONE','SIMPLE')
          AND child_predicate_bytes<=@@SESSION.group_concat_max_len
          AND join_predicate_bytes<=@@SESSION.group_concat_max_len
         THEN CONCAT(
           'SELECT CONVERT(0x', HEX(CONSTRAINT_NAME), ' USING utf8mb4) AS constraint_name, ',
           'COUNT(*) AS orphan_rows FROM `', REPLACE(TABLE_SCHEMA,'`','``'), '`.`',
           REPLACE(TABLE_NAME,'`','``'), '` AS c WHERE ', nonnull_predicate,
           ' AND NOT EXISTS (SELECT 1 FROM `', REPLACE(REFERENCED_TABLE_SCHEMA,'`','``'), '`.`',
           REPLACE(REFERENCED_TABLE_NAME,'`','``'), '` AS p WHERE ', join_predicate, ');')
         ELSE NULL
       END AS orphan_count_select
FROM declared_fks
ORDER BY TABLE_SCHEMA, TABLE_NAME, CONSTRAINT_NAME;
