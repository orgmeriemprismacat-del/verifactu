-- Candidate sif_dev only. Independent immutable administrative access receipts.
-- No balance, fund, invoice, or contact backfill.
CREATE TABLE course_payer_withdrawal (
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 authorization_uuid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 enrollment_id BIGINT UNSIGNED NOT NULL,
 idpag BIGINT UNSIGNED NOT NULL,
 actor VARCHAR(255) NOT NULL,
 reason VARCHAR(255) NOT NULL,
 digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 KEY payer_withdrawal_scope(enrollment_id,idpag,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
