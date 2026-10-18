-- UC-002: dedicated WEB-only non-economic notes and notification intent.
-- ADDITIVE / REVIEW ONLY. NEVER auto-apply from an HTTP endpoint or checkout.
-- Audit WEB.inscripcions ID/column types, privileges and current DDL first.
-- No fiscal ledger, CHARGE, invoice or legacy payment write is part of this migration.
CREATE TABLE IF NOT EXISTS uc002_payment_note_command (
  COMMAND_UUID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ID_INSC INT NOT NULL,
  ACTOR_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ACTION VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  INTENT_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  BEFORE_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  AFTER_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (COMMAND_UUID),
  KEY idx_uc002_note_inscription (ID_INSC, CREATED_AT),
  CONSTRAINT chk_uc002_note_action CHECK (ACTION IN ('SAVE','SAVE_SEND')),
  CONSTRAINT chk_uc002_note_id CHECK (ID_INSC > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Revisions cancel superseded HOLD_POLICY intents in the same WEB transaction.
-- Duplicate SAVE_SEND for an unchanged note version records CANCELLED, never
-- a second HOLD. Grant the dedicated note writer UPDATE(STATUS) on this outbox
-- in addition to SELECT/INSERT; never grant DELETE or fiscal table writes.
-- This is a durable HOLD, not an SMTP delivery queue. Recipient/template
-- policy of legacy "enviarNotificacioObsPagament" is NOT approved/resolved.
-- No email or plaintext notes reside here and no generic notice worker
-- must consume these rows. The separate, future UC002 consumer must
-- re-read current WEB state and require explicit policy before any delivery.
CREATE TABLE IF NOT EXISTS uc002_payment_note_outbox (
  COMMAND_UUID CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ID_INSC INT NOT NULL,
  NOTES_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  STATUS VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (COMMAND_UUID),
  KEY idx_uc002_note_hold (STATUS, CREATED_AT),
  CONSTRAINT fk_uc002_note_outbox_command FOREIGN KEY (COMMAND_UUID)
    REFERENCES uc002_payment_note_command (COMMAND_UUID)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT chk_uc002_note_hold CHECK (STATUS IN ('HOLD_POLICY','CANCELLED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- NOT APPLIED. IF NOT EXISTS does not verify an existing table's columns.
-- The approved migration process must compare INFORMATION_SCHEMA for BOTH
-- tables, collations, PK/FK, grants and InnoDB before allowing this writer.
