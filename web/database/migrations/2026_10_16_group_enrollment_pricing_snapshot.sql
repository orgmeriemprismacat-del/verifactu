-- UC-016: immutable original/discount/net unit price for *new* GRUP registrations.
-- PR-only staging. NO SQL is executed by this migration file.
-- Apply to WEB schema (web_dev/web_pre/future web), NEVER to SIF database.
-- Required BEFORE deploying the corresponding WEB writer.
-- Source: preu.IMPORT and descomptes_grup.preu at registration, not today's tariffs
-- when preparing fiscal documents. Historical memberships without a snapshot
-- must remain identifiable as such; do not backfill from current list prices.
CREATE TABLE IF NOT EXISTS group_enrollment_pricing_snapshot (
  ID_INSC BIGINT UNSIGNED NOT NULL,
  IDPAG BIGINT UNSIGNED NOT NULL,
  BASE_AMOUNT DECIMAL(12,2) NOT NULL,
  DISCOUNT_AMOUNT DECIMAL(12,2) NOT NULL,
  NET_AMOUNT DECIMAL(12,2) NOT NULL,
  DISCOUNT_SOURCE VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  TIER_MIN INT UNSIGNED NOT NULL,
  TIER_MAX INT UNSIGNED NULL,
  GROUP_SIZE INT UNSIGNED NOT NULL,
  SOURCE_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (ID_INSC),
  KEY idx_group_pricing_idpag (IDPAG),
  CONSTRAINT chk_group_pricing_unit CHECK (
    BASE_AMOUNT >= NET_AMOUNT AND NET_AMOUNT > 0
    AND DISCOUNT_AMOUNT >= 0
    AND BASE_AMOUNT = NET_AMOUNT + DISCOUNT_AMOUNT
  ),
  CONSTRAINT chk_group_pricing_source CHECK (DISCOUNT_SOURCE = 'GROUP_TIER'),
  CONSTRAINT chk_group_pricing_tier CHECK (
    TIER_MIN > 0 AND GROUP_SIZE >= TIER_MIN
    AND (TIER_MAX IS NULL OR (TIER_MAX >= TIER_MIN AND GROUP_SIZE <= TIER_MAX))
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Read-only installation check; do not alter the historical data by inference.
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'group_enrollment_pricing_snapshot';
