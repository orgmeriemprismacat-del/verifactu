-- Candidate only. SIF PRE, no automatic DDL. Dedicated private owner grants:
-- SELECT, INSERT (enrollment_id,approval_hash,approval_json), UPDATE (ack_json).
CREATE TABLE sif_pre.individual_specialist_cancellation (
 enrollment_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 approval_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 approval_json LONGTEXT NOT NULL,
 ack_json LONGTEXT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CHECK (JSON_VALID(approval_json)),
 CHECK (ack_json IS NULL OR JSON_VALID(ack_json))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
