-- REVIEW CANDIDATE ONLY. No hosting execution is authorized by this file.
-- Commercial coordination only; fiscal confirmation and intents remain in SIF.
CREATE TABLE uc130_owner_checkout_request (
    group_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    request_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    actor VARCHAR(120) NOT NULL,
    operation VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    command_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    state ENUM('PROCESSING','COMMITTED','REVIEW') NOT NULL,
    handoff_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    result_json JSON NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    PRIMARY KEY(group_id,request_id),
    KEY uc130_owner_handoff(group_id,handoff_id),
    CONSTRAINT uc130_owner_request_group FOREIGN KEY(group_id) REFERENCES uc130_commercial_group(group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
