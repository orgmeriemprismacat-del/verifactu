-- UC-019 / ordinary affiliate discount: WEB-owned, write-once enrollment price.
-- PREPARED ONLY. DO NOT EXECUTE before physical DEV schema/grants review and
-- express migration permission. No historical backfill or PROD modifications.
-- Must be deployed before the WEB enrollment writer calls freeze(), and before
-- PAY/SIF switches to the immutable reader. Keep both release gates OFF.
-- Existing inscripcions with no trusted origin remain REVIEW_REQUIRED, not
-- retroactively certified using present-day preu/descomptes.
-- Requires InnoDB for inscripcions, curs, preu, descomptes and this new table.
CREATE TABLE IF NOT EXISTS usoc_affiliate_enrollment_price_snapshot (
  ID_INSC BIGINT UNSIGNED NOT NULL,
  IDPAG BIGINT UNSIGNED NOT NULL,
  ID_PREU BIGINT UNSIGNED NOT NULL,
  COURSE_YEAR INT UNSIGNED NOT NULL,
  COURSE_MONTH VARCHAR(20) NOT NULL,
  COURSE_CODE VARCHAR(80) NOT NULL,
  COURSE_HOURS INT UNSIGNED NOT NULL,
  DISCOUNT_REF_ID BIGINT UNSIGNED NOT NULL,
  BASE_AMOUNT DECIMAL(12,2) NOT NULL,
  DISCOUNT_AMOUNT DECIMAL(12,2) NOT NULL,
  NET_AMOUNT DECIMAL(12,2) NOT NULL,
  CREATED_AT TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (ID_INSC),
  UNIQUE KEY uq_uc019_affiliate_idpag (IDPAG),
  CONSTRAINT chk_uc019_affiliate_identity CHECK
    (ID_INSC > 0 AND IDPAG > 0 AND ID_PREU > 0 AND COURSE_YEAR >= 2000
     AND COURSE_HOURS > 0 AND DISCOUNT_REF_ID > 0),
  CONSTRAINT chk_uc019_affiliate_money CHECK
    (BASE_AMOUNT > 0 AND NET_AMOUNT > 0 AND DISCOUNT_AMOUNT > 0
     AND BASE_AMOUNT = DISCOUNT_AMOUNT + NET_AMOUNT),
  CONSTRAINT chk_uc019_affiliate_course CHECK
    (CHAR_LENGTH(COURSE_MONTH) > 0 AND CHAR_LENGTH(COURSE_CODE) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Append-only physically enforced even if a writer receives UPDATE/DELETE
-- privilege by mistake. MySQL 8 CREATE TRIGGER requires one-time migration;
-- examine existing triggers before execution. Do not DROP to redeploy.
DELIMITER $$
CREATE TRIGGER trg_uc019_affiliate_price_no_update
BEFORE UPDATE ON usoc_affiliate_enrollment_price_snapshot
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC019 affiliate price snapshot is immutable';
END$$
CREATE TRIGGER trg_uc019_affiliate_price_no_delete
BEFORE DELETE ON usoc_affiliate_enrollment_price_snapshot
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'UC019 affiliate price snapshot cannot be deleted';
END$$
DELIMITER ;

-- Permissions, separate authorized operation: WEB insertion-only to this
-- table; PAY/SIF SELECT-only; nobody in WEB runtime gets UPDATE or DELETE.
-- DBA postflight must check both triggers, InnoDB, unique indexes, grants,
-- strict SQL mode, curs/preu/descomptes scope, and two-session concurrency.
