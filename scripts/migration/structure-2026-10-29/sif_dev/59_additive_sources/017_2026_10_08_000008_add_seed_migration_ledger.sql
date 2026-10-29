-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_08_000008_add_seed_migration_ledger.sql
-- Canonical SHA256: ca8ff02e16e3660e368be8ef61c14b456aed4db5a93db18e7ba91c107165f5c6
-- Review group: 59_additive_sources

-- Infraestructura de seeds versionats.
-- A partir d'aquest punt els seeds executables tenen ledger SHA-256 propi.

CREATE TABLE IF NOT EXISTS sif_seed_migration (
    SEED_FILE VARCHAR(255) NOT NULL PRIMARY KEY,
    SHA256 CHAR(64) NOT NULL,
    APPLIED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
