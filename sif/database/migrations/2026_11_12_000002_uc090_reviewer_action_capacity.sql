-- UC090 action-code capacity, additive schema hardening.
-- The original CREATE uses VARCHAR(30), yet a later CHECK accepts a 35-char code.
-- Preserve existing widths of 40 or more, and charset, collation, default,
-- comment and nullability. Never mutate grants or any invoice/payment row.
-- Manual reconciliation of historical migrations is a separate process.
SELECT MAX(DATA_TYPE), MAX(CHARACTER_MAXIMUM_LENGTH), MAX(IS_NULLABLE),
       MAX(CHARACTER_SET_NAME), MAX(COLLATION_NAME), MAX(COLUMN_DEFAULT),
       MAX(COLUMN_COMMENT), MAX(EXTRA)
INTO @uc090_action_type, @uc090_action_length, @uc090_action_nullable,
     @uc090_action_charset, @uc090_action_collation, @uc090_action_default,
     @uc090_action_comment, @uc090_action_extra
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'uc090_postpayment_reviewer_grant'
  AND COLUMN_NAME = 'ACTION_CODE';

SET @uc090_action_ddl = CASE
  WHEN (SELECT ENGINE FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE()
          AND TABLE_NAME='uc090_postpayment_reviewer_grant')='InnoDB'
    AND @uc090_action_type='varchar'
    AND @uc090_action_length > 0
    AND @uc090_action_nullable='NO'
    AND @uc090_action_extra=''
    AND @uc090_action_charset REGEXP '^[A-Za-z0-9_]+$'
    AND @uc090_action_collation REGEXP '^[A-Za-z0-9_]+$'
  THEN CASE
    WHEN @uc090_action_length >= 40 THEN 'DO 0'
    WHEN FIND_IN_SET('NO_BACKSLASH_ESCAPES', @@SESSION.sql_mode)=0
    THEN CONCAT('ALTER TABLE `uc090_postpayment_reviewer_grant` MODIFY COLUMN `ACTION_CODE` VARCHAR(',
      GREATEST(@uc090_action_length, 40), ') CHARACTER SET `',
      @uc090_action_charset, '` COLLATE `', @uc090_action_collation,
      '` NOT NULL',
      IF(@uc090_action_default IS NULL, '', CONCAT(' DEFAULT ', QUOTE(@uc090_action_default))),
      ' COMMENT ', QUOTE(@uc090_action_comment))
    ELSE 'UC090_REVIEWER_ACTION_WIDTH_REQUIRES_MANUAL_REVIEW'
  END
  ELSE 'UC090_REVIEWER_ACTION_WIDTH_REQUIRES_MANUAL_REVIEW'
END;

PREPARE uc090_action_width_stmt FROM @uc090_action_ddl;
EXECUTE uc090_action_width_stmt;
DEALLOCATE PREPARE uc090_action_width_stmt;
