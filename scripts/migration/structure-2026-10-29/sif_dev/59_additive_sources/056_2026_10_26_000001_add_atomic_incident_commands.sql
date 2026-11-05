-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_26_000001_add_atomic_incident_commands.sql
-- Canonical SHA256: 33ec36283362bef77788ec7e574b497291043d9d83611f12f78049e2f6f410a5
-- Review group: 59_additive_sources

-- UC008: additive, inactive protocol. Apply only through the normal migration gate.
CREATE TABLE IF NOT EXISTS sif_incident_command_actor (
    ACTOR_ID VARBINARY(120) NOT NULL PRIMARY KEY
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sif_incident_atomic_command (
    ID BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    UUID_COMMAND CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    ACTOR_ID VARBINARY(120) NOT NULL,
    COMMAND_TYPE VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    REQUESTED_INCIDENT_ID BIGINT NULL,
    INCIDENT_ID BIGINT NULL,
    IDEMPOTENCY_KEY VARBINARY(140) NOT NULL UNIQUE,
    CORRELATION_ID VARBINARY(120) NOT NULL,
    REQUEST_VERSION VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    REQUEST_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    STATE VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ATTEMPT_NONCE CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ATTEMPTED_AT DATETIME(6) NULL,
    COMPLETED_AT DATETIME(6) NULL,
    CANCEL_CODE VARCHAR(80) NULL,
    CANCELLED_AT DATETIME(6) NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY ix_atomic_command_actor (ACTOR_ID, ID),
    CONSTRAINT fk_atomic_command_actor FOREIGN KEY (ACTOR_ID) REFERENCES sif_incident_command_actor(ACTOR_ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sif_incident_command_binding (
    UUID_COMMAND CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    ACTION_ID BIGINT NOT NULL UNIQUE,
    INCIDENT_ID BIGINT NOT NULL,
    REQUEST_VERSION VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    REQUEST_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    JOURNAL_KEY VARBINARY(140) NOT NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_command_binding_command FOREIGN KEY (UUID_COMMAND) REFERENCES sif_incident_atomic_command(UUID_COMMAND),
    CONSTRAINT fk_command_binding_action FOREIGN KEY (ACTION_ID) REFERENCES sif_incident_action(ID),
    CONSTRAINT fk_command_binding_incident FOREIGN KEY (INCIDENT_ID) REFERENCES errors_verifactu(ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
