-- PAY PROD / FACTURES only, before a new fifth plan preview.
-- Non-fiscal historical source register; no fiscal number, issued invoice or payment.
CREATE TABLE IF NOT EXISTS historical_pending_issue (
  source_id BIGINT UNSIGNED NOT NULL,
  original_reference VARCHAR(32) NOT NULL,
  family_id BIGINT UNSIGNED NOT NULL,
  original_amount DECIMAL(12,2) NOT NULL,
  original_method VARCHAR(64) NOT NULL,
  original_order VARCHAR(64) NOT NULL,
  members_json TEXT NOT NULL,
  owner_source_id BIGINT UNSIGNED NOT NULL,
  owner_uuid CHAR(36) NOT NULL,
  source_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  owner_source_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  entry_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  status VARCHAR(32) NOT NULL,
  PRIMARY KEY (source_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
