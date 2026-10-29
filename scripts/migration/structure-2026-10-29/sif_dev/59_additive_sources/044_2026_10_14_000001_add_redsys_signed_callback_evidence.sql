-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_14_000001_add_redsys_signed_callback_evidence.sql
-- Canonical SHA256: 25613904686e931d5f011514e6f39a5c746c573f5fc783c7ccefd542b0b4c7ba
-- Review group: 59_additive_sources

-- Canonical SIF custody for signed Redsys notifications, including orders
-- initiated before an intent was registered in SIF. Never auto-settle these rows.
CREATE TABLE IF NOT EXISTS redsys_signed_callback_evidence (
    ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    DS_ORDER VARCHAR(40) COLLATE utf8mb4_bin NOT NULL,
    PAYLOAD_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    IMPORT DECIMAL(12,2) NOT NULL,
    RESPONSE_CODE VARCHAR(4) NOT NULL,
    SIGNATURE_VERSION VARCHAR(30) NOT NULL,
    SIGNED_PAYLOAD_JSON JSON NOT NULL,
    STATUS VARCHAR(30) NOT NULL DEFAULT 'CAPTURED',
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_redsys_signed_evidence_order_hash (DS_ORDER, PAYLOAD_HASH),
    KEY idx_redsys_signed_evidence_review (STATUS, CREATED_AT),
    KEY idx_redsys_signed_evidence_order (DS_ORDER)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
