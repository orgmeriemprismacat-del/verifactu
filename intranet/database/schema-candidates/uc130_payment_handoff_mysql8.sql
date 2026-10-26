-- REVIEW CANDIDATE ONLY. Do not apply to hosting without explicit approval.
-- Durable commercial outbox; no payment_transaction/CHARGE/factura writes.
CREATE TABLE uc130_payment_handoff (
    handoff_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    group_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    commercial_version BIGINT UNSIGNED NOT NULL,
    recipient_reference VARCHAR(128) NOT NULL,
    recipient_version CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    snapshot_json JSON NOT NULL,
    state ENUM('QUEUED','ACKNOWLEDGED','REVIEW') NOT NULL DEFAULT 'QUEUED',
    created_by VARCHAR(120) NOT NULL,
    request_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    owner_intent_uuid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    owner_snapshot_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    owner_receipt_json JSON NULL,
    acknowledged_at DATETIME(6) NULL,
    PRIMARY KEY(handoff_id),
    UNIQUE KEY uc130_handoff_snapshot(payload_hash),
    KEY uc130_handoff_group(group_id,created_at,handoff_id),
    CONSTRAINT uc130_handoff_group FOREIGN KEY(group_id) REFERENCES uc130_commercial_group(group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE uc130_payment_handoff_request (
    group_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    request_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    actor VARCHAR(120) NOT NULL,
    operation VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    handoff_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    result_json JSON NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY(group_id,request_id),
    CONSTRAINT uc130_handoff_request_group FOREIGN KEY(group_id) REFERENCES uc130_commercial_group(group_id),
    CONSTRAINT uc130_handoff_request_row FOREIGN KEY(handoff_id) REFERENCES uc130_payment_handoff(handoff_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
