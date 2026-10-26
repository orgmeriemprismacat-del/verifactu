-- REVIEW CANDIDATE ONLY. Do not apply to hosting without authorization.
-- INTRA commercial bookkeeping only; no academic or fiscal mutation.
CREATE TABLE uc130_uc107_association (
    association_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    group_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    actor VARCHAR(120) NOT NULL,
    enrollment_id BIGINT UNSIGNED NOT NULL,
    register_request_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    register_payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    uc107_request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    uc107_payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    uc107_channel VARCHAR(16) NOT NULL,
    origin_idpag BIGINT UNSIGNED NOT NULL,
    state ENUM('READY','STAGING','STAGED','REVIEW') NOT NULL,
    last_client_request_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NULL,
    last_stage_request_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NULL,
    last_stage_payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    staged_draft_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    last_error VARCHAR(100) NULL,
    error_status SMALLINT UNSIGNED NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    PRIMARY KEY (association_id),
    UNIQUE KEY uc130_association_register (group_id, actor, register_request_id),
    UNIQUE KEY uc130_association_resume (group_id, actor, last_client_request_id),
    KEY uc130_association_pending (group_id, actor, state, created_at),
    CONSTRAINT uc130_association_group FOREIGN KEY (group_id) REFERENCES uc130_commercial_group(group_id),
    CHECK (enrollment_id > 0 AND origin_idpag > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
