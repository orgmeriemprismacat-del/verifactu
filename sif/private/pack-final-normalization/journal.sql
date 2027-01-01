-- Future explicit deployment only. Run separately against WEB and factures.
-- Never run as part of the existing migration, never run automatically.
CREATE TABLE IF NOT EXISTS pack_final_normalization_journal (
    idpag BIGINT NOT NULL PRIMARY KEY,
    plan_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    case_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    payload JSON NOT NULL,
    state VARCHAR(20) NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT chk_pack_final_state CHECK (state IN ('SIF_PREPARED','WEB_APPLIED','ACK'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
