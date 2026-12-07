-- UC087 academic PARTICIPANT storage: PREPARED / NOT EXECUTED.
-- Selected SIF database only. Review metadata and back up before an authorized
-- migration run; DDL implicitly commits. Never import over the historical ledger.
-- No row rewrite, document transformation, fiscal limit or identity-key change.
-- Physical NIF_CIF is shared; runtime retains fiscal/nonparticipant max20 and
-- academic max30. factura.BILLING_NIF_CIF and NIF9/IDOtro20 remain unchanged.

-- Aggregates also reset all metadata variables when the column is absent.
SELECT MAX(DATA_TYPE), MAX(CHARACTER_MAXIMUM_LENGTH), MAX(IS_NULLABLE),
       MAX(CHARACTER_SET_NAME), MAX(COLLATION_NAME), MAX(COLUMN_DEFAULT),
       MAX(COLUMN_COMMENT), MAX(EXTRA)
INTO @uc087_sif_party_type, @uc087_sif_party_length, @uc087_sif_party_nullable,
     @uc087_sif_party_charset, @uc087_sif_party_collation,
     @uc087_sif_party_default, @uc087_sif_party_comment, @uc087_sif_party_extra
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='commercial_operation_party'
  AND COLUMN_NAME='NIF_CIF';

SET @uc087_sif_party_ddl = CASE
  WHEN (SELECT ENGINE FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='commercial_operation_party')='InnoDB'
    AND @uc087_sif_party_type='varchar' AND @uc087_sif_party_length>0
    AND @uc087_sif_party_nullable='YES' AND @uc087_sif_party_extra=''
    AND @uc087_sif_party_charset REGEXP '^[A-Za-z0-9_]+$'
    AND @uc087_sif_party_collation REGEXP '^[A-Za-z0-9_]+$'
  THEN CASE
    WHEN @uc087_sif_party_length>=30
      THEN 'DO 0'
    WHEN FIND_IN_SET('NO_BACKSLASH_ESCAPES', @@SESSION.sql_mode)=0
      THEN CONCAT('ALTER TABLE `commercial_operation_party` MODIFY COLUMN `NIF_CIF` VARCHAR(',
        GREATEST(30, @uc087_sif_party_length), ') CHARACTER SET `', @uc087_sif_party_charset,
        '` COLLATE `', @uc087_sif_party_collation, '` ',
        IF(@uc087_sif_party_nullable='YES', 'NULL', 'NOT NULL'),
        IF(@uc087_sif_party_default IS NULL,
          IF(@uc087_sif_party_nullable='YES', ' DEFAULT NULL', ''),
          CONCAT(' DEFAULT ', QUOTE(@uc087_sif_party_default))),
        ' COMMENT ', QUOTE(@uc087_sif_party_comment))
    ELSE 'UC087_SIF_PARTICIPANT_CAPACITY_ABORTED_REVIEW_SCHEMA'
  END
  ELSE 'UC087_SIF_PARTICIPANT_CAPACITY_ABORTED_REVIEW_SCHEMA'
END;

-- Unsupported layouts deliberately fail PREPARE before any ALTER. Preserve the
-- existing charset/collation/default/comment/nullability and any width over30.
-- Keep this file resultless for MigrationRunner's PDO::exec boundary.
PREPARE uc087_sif_party_capacity_ddl FROM @uc087_sif_party_ddl;
EXECUTE uc087_sif_party_capacity_ddl;
DEALLOCATE PREPARE uc087_sif_party_capacity_ddl;

-- Compare saved pre/post metadata and exact existing rows separately. Never
-- roll back by shrinking the column: newly accepted documents could be lost.
