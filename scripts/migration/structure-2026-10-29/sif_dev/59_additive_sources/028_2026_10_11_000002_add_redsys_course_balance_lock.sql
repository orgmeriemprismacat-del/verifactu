-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_11_000002_add_redsys_course_balance_lock.sql
-- Canonical SHA256: 355674897ce1da4b90b3db66e349e9ee5f460d8e1684dbc82495b8e74de369f4
-- Review group: 59_additive_sources

-- Serialize all Redsys course installment intents for one enrollment.
-- One row per enrollment, not one row per DS_ORDER.
CREATE TABLE IF NOT EXISTS redsys_course_balance_lock (
    ID_INSC BIGINT NOT NULL PRIMARY KEY,
    IDPAG INT NOT NULL,
    CONTRACT_TOTAL DECIMAL(12,2) NOT NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_redsys_course_balance_idpag (IDPAG)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
