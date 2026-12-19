-- DEV only. Apply once after inventory, never provision privileges by default.
CREATE TABLE pending_refund_case (
 case_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 origin_key BINARY(32) NOT NULL UNIQUE,
 input_hash BINARY(32) NOT NULL,
 display_json JSON NOT NULL,
 state VARCHAR(24) NOT NULL,
 requested_cents BIGINT UNSIGNED NOT NULL,
 authorized_cents BIGINT UNSIGNED NOT NULL,
 confirmed_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
 reserved_cents BIGINT UNSIGNED NOT NULL,
 version INT UNSIGNED NOT NULL DEFAULT 1,
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 CHECK (confirmed_cents <= authorized_cents AND authorized_cents <= requested_cents)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pending_refund_lot (
 case_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 enrollment_id BIGINT UNSIGNED NOT NULL,
 lot_uuid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 reserved_cents BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(case_id,lot_uuid), KEY by_lot(lot_uuid), KEY by_enrollment(enrollment_id),
 FOREIGN KEY (case_id) REFERENCES pending_refund_case(case_id)
) ENGINE=InnoDB;

CREATE TABLE pending_refund_access (
 case_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_id VARBINARY(480) NOT NULL,
 can_manage BOOLEAN NOT NULL DEFAULT FALSE,
 can_decide BOOLEAN NOT NULL DEFAULT FALSE,
 PRIMARY KEY(actor_id,case_id),
 FOREIGN KEY (case_id) REFERENCES pending_refund_case(case_id)
) ENGINE=InnoDB;

CREATE TABLE pending_refund_event (
 case_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 version INT UNSIGNED NOT NULL,
 action_name VARCHAR(32) NOT NULL,
 actor_id VARBINARY(480) NOT NULL,
 actor_name VARCHAR(180) NOT NULL,
 reason VARCHAR(1000) NOT NULL,
 allocation_json JSON NULL,
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 PRIMARY KEY(case_id,version),
 FOREIGN KEY (case_id) REFERENCES pending_refund_case(case_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- UC-028 external identity is unique across all FAC-044 cases.
CREATE TABLE pending_refund_settlement (
 registration_id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 uuid_payment CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 case_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 version INT UNSIGNED NOT NULL,
 cents BIGINT UNSIGNED NOT NULL,
 UNIQUE KEY by_event (case_id,version),
 FOREIGN KEY (case_id,version) REFERENCES pending_refund_event(case_id,version),
 CHECK (cents>0)
) ENGINE=InnoDB;
