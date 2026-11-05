-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_27_000001_add_legacy_reconciliation_commands.sql
-- Canonical SHA256: 1737b49d3bf787cfe917b8bc6d807f52872210663acc304d93634694a881f872
-- Review group: 59_additive_sources

-- UC-082: durable command identity across independent SIF/WEB commits.
CREATE TABLE IF NOT EXISTS legacy_reconciliation_command (
    COMMAND_KEY VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    UUID_ITEM CHAR(36) NOT NULL,
    ACTION VARCHAR(30) NOT NULL,
    INPUT_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    EXPECTED_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    REQUEST_ID VARCHAR(120) NOT NULL,
    CORRELATION_ID VARCHAR(120) NOT NULL,
    REASON_CODE VARCHAR(80) NOT NULL,
    STATUS VARCHAR(30) NOT NULL DEFAULT 'PENDING',
    RESULT_JSON JSON NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_legacy_reconciliation_item (UUID_ITEM),
    CONSTRAINT fk_legacy_reconciliation_command_item FOREIGN KEY (UUID_ITEM) REFERENCES reconciliation_item(UUID_ITEM)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
