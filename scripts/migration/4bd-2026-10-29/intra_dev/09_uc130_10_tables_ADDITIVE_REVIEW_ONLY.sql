-- ADDITIVE UC130 / REVIEW-ONLY PHASE, not enabled in automated deployment.
-- Derived verbatim from the four canonical schema-candidates files in main.
-- Each CREATE TABLE fails if already present; NO IF NOT EXISTS masking drift.
-- Never apply to production; backup, MySQL8 clone and owner contract review required.
-- No invoice, bank, SIF or user rows are seeded here. Only INTRA commercial state.
USE `intra_dev`;

-- ORIGINAL SOURCE intranet/database/schema-candidates/uc130_commercial_groups_mysql8.sql (blob b95c38037a9fa1fd05b56bf298d36da1537019f0)
-- REVIEW CANDIDATE ONLY. Not a migration runner; DO NOT APPLY.
-- Target proposed: commercial domain in INTRANET, MySQL 8 / InnoDB.
-- No WEB/SIF cross-server foreign keys; no historical identifiers are changed.
-- Requires model/retention/grants review and explicit application authorization.
CREATE TABLE uc130_commercial_group (
    group_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    company_reference VARCHAR(128) NOT NULL,
    label VARCHAR(160) NOT NULL,
    responsible_reference VARCHAR(128) NOT NULL DEFAULT '',
    commercial_version BIGINT UNSIGNED NOT NULL DEFAULT 0,
    editor_state ENUM('DRAFT','ACTIVE','LOCKED','REVIEW') NOT NULL DEFAULT 'DRAFT',
    first_receipt_reference VARCHAR(128) NULL,
    created_by VARCHAR(120) NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (group_id),
    KEY company_search (company_reference, group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One current active commercial group per WEB ID_INSC, enforced by the DB.
-- source_system makes the origin explicit; confirm its canonical deployment ID.
-- The source ID is a relation, never a replacement for ID_INSC or IDPAG.
CREATE TABLE uc130_membership (
    membership_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    source_system VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    enrollment_id BIGINT UNSIGNED NOT NULL,
    started_version BIGINT UNSIGNED NOT NULL,
    ended_version BIGINT UNSIGNED NULL,
    started_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    ended_at DATETIME(6) NULL,
    -- Generated expressions may only refer to columns defined earlier.
    active_enrollment_id BIGINT UNSIGNED GENERATED ALWAYS AS
        (CASE WHEN ended_at IS NULL THEN enrollment_id ELSE NULL END) STORED,
    PRIMARY KEY (membership_id),
    UNIQUE KEY exclusive_active_enrollment (source_system, active_enrollment_id),
    KEY group_history (group_id, membership_id),
    CONSTRAINT uc130_membership_group FOREIGN KEY (group_id) REFERENCES uc130_commercial_group(group_id),
    CHECK (enrollment_id > 0),
    CHECK ((ended_at IS NULL AND ended_version IS NULL) OR
           (ended_at IS NOT NULL AND ended_version IS NOT NULL AND ended_version > started_version))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Immutable per-version snapshots: membership AND prices published together.
CREATE TABLE uc130_commercial_line (
    group_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    commercial_version BIGINT UNSIGNED NOT NULL,
    source_system VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    enrollment_id BIGINT UNSIGNED NOT NULL,
    display_name VARCHAR(200) NOT NULL DEFAULT '',
    course_edition_reference VARCHAR(128) NOT NULL,
    origin_idpag_reference VARCHAR(128) NULL,
    commercial_cents BIGINT UNSIGNED NOT NULL,
    price_basis ENUM('tariff','agreed') NOT NULL,
    source_reference VARCHAR(128) NOT NULL,
    tariff_version VARCHAR(128) NOT NULL,
    agreement_reason VARCHAR(500) NULL,
    agreement_actor VARCHAR(120) NULL,
    agreement_valid_from DATETIME(6) NULL,
    agreement_valid_until DATETIME(6) NULL,
    PRIMARY KEY (group_id, commercial_version, source_system, enrollment_id),
    CONSTRAINT uc130_line_group FOREIGN KEY (group_id) REFERENCES uc130_commercial_group(group_id),
    CHECK (commercial_cents <= 100000000000),
    CHECK (price_basis <> 'agreed' OR
           (agreement_reason IS NOT NULL AND CHAR_LENGTH(TRIM(agreement_reason)) > 0 AND
            agreement_actor IS NOT NULL AND agreement_valid_from IS NOT NULL AND
            agreement_valid_until IS NOT NULL AND agreement_valid_until > agreement_valid_from))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE uc130_commercial_draft (
    draft_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    group_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    base_version BIGINT UNSIGNED NOT NULL,
    draft_version BIGINT UNSIGNED NOT NULL,
    payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    proposed_snapshot JSON NOT NULL,
    state ENUM('DRAFT','CONFIRMED','DISCARDED','REVIEW') NOT NULL,
    actor VARCHAR(120) NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    expires_at DATETIME(6) NOT NULL,
    PRIMARY KEY (draft_id),
    KEY group_draft (group_id, state, draft_id),
    CONSTRAINT uc130_draft_group FOREIGN KEY (group_id) REFERENCES uc130_commercial_group(group_id),
    CHECK (expires_at > created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Claim/commit journal must share the single commercial DB transaction.
-- After uncertain COMMIT read this durable journal before retrying.
CREATE TABLE uc130_confirmation_journal (
    group_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    request_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    actor VARCHAR(120) NOT NULL,
    payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    state ENUM('REQUESTED','COMMITTED','REVIEW') NOT NULL,
    result_version BIGINT UNSIGNED NULL,
    result_json JSON NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (group_id, request_id),
    CONSTRAINT uc130_journal_group FOREIGN KEY (group_id) REFERENCES uc130_commercial_group(group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Proposed append-only table. Review INSERT/SELECT-only service grants;
-- the CREATE TABLE itself does NOT enforce append-only access.
CREATE TABLE uc130_audit_event (
    event_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    request_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NULL,
    actor VARCHAR(120) NOT NULL,
    event_type VARCHAR(64) NOT NULL,
    commercial_version BIGINT UNSIGNED NOT NULL,
    details JSON NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (event_id),
    KEY group_events (group_id, event_id),
    CONSTRAINT uc130_audit_group FOREIGN KEY (group_id) REFERENCES uc130_commercial_group(group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ORIGINAL SOURCE intranet/database/schema-candidates/uc130_owner_checkout_mysql8.sql (blob f3d1bf8e3db2039920ce1e8f4a618ad0a75230e9)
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


-- ORIGINAL SOURCE intranet/database/schema-candidates/uc130_payment_handoff_mysql8.sql (blob a8be27c45f9cfba6a070ee29b2bdfff100aa8904)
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


-- ORIGINAL SOURCE intranet/database/schema-candidates/uc130_uc107_association_mysql8.sql (blob 664bba5a4635454a9a5caef18c1db837eb3416cd)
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
