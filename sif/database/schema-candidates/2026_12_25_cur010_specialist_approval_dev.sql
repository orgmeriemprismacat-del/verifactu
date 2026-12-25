-- DEV ONLY, manually applied to sif_dev. No runtime DDL or flag change.
-- Approval payload is LONGTEXT deliberately: MySQL JSON would reorder keys.
CREATE TABLE cur010_specialist_approval (
    child_key CHAR(71) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    approval_ref CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    decision_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    approval_json LONGTEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (JSON_VALID(approval_json))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Only dedicated private CUR010 SIF owner receives SELECT, INSERT.
-- No UPDATE or DELETE grants; maintain existing canonical event/FAC044 grants.

