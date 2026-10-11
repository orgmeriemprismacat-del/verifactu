-- Serialize all Redsys course installment intents for one enrollment.
-- One row per enrollment, not one row per DS_ORDER.
CREATE TABLE IF NOT EXISTS redsys_course_balance_lock (
    ID_INSC BIGINT NOT NULL PRIMARY KEY,
    IDPAG INT NOT NULL,
    CONTRACT_TOTAL DECIMAL(12,2) NOT NULL,
    CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_redsys_course_balance_idpag (IDPAG)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

