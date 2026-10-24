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
