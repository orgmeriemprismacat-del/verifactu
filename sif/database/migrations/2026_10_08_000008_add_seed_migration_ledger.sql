-- Infraestructura de seeds versionats.
-- A partir d'aquest punt els seeds executables tenen ledger SHA-256 propi.

CREATE TABLE IF NOT EXISTS sif_seed_migration (
    SEED_FILE VARCHAR(255) NOT NULL PRIMARY KEY,
    SHA256 CHAR(64) NOT NULL,
    APPLIED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
