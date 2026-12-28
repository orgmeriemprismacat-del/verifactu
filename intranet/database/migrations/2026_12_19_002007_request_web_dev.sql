-- Candidate only. Explicit operator confirmation, separate from monetary authority.
-- No migration executed; review DEV schema before applying.
CREATE TABLE web_dev.intra_course_change_request_2007 (
    source_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    source_idpag BIGINT UNSIGNED NOT NULL,
    actor VARCHAR(120) NOT NULL,
    operation_key VARCHAR(160) CHARACTER SET ascii NOT NULL UNIQUE,
    input_hash CHAR(64) CHARACTER SET ascii NOT NULL,
    reviewed_input JSON NOT NULL,
    reviewed_amounts JSON NOT NULL,
    sif_attempted_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
