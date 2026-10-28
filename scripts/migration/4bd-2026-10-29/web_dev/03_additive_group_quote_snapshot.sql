-- SNAPSHOT-CANDIDATE 2026-10-29; web_dev existing populated schema ONLY.
-- DBA REVIEW REQUIRED. Original canonical migrations from SHA 6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7.
-- Do not run if schema already has these objects or another migration path applied them.
USE `web_dev`;

-- ===== 2026_10_24_uc091_group_quote_snapshot.sql | source blob 58bdda577adcd15eb0e14dda42580e772a510743 =====
-- UC-091 preparatory ADDITIVE DDL, NOT EXECUTED.
-- Target only the authoritative WEB database after explicit migration approval.
-- The table is kept separate from existing group_enrollment_attempts to avoid
-- rewriting an already-committed enrollment journal or fiscal ledgers.
-- The initial schema and its only writer enforce REVISION = 1. Future
-- revisions require a separately approved additive migration, accepted
-- quote/actor/consent and DS_ORDER bank-evidence reconciliation.

CREATE TABLE IF NOT EXISTS uc091_group_quote_snapshot (
  IDPAG BIGINT UNSIGNED NOT NULL,
  REVISION INT UNSIGNED NOT NULL,
  REQUEST_KEY CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  SNAPSHOT_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  SNAPSHOT_JSON LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  -- Digest of the first verified signed commercial acceptance bearer token.
  -- Never persist token, HMAC key, browser session ID or customer personal fields here.
  ACCEPTANCE_TOKEN_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ACCEPTANCE_VERIFIED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (IDPAG, REVISION),
  UNIQUE KEY uq_uc091_quote_request_key (REQUEST_KEY),
  CONSTRAINT chk_uc091_quote_revision CHECK (REVISION = 1),
  CONSTRAINT chk_uc091_quote_json CHECK (JSON_VALID(SNAPSHOT_JSON))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- A read-only production preflight must validate this table/ENGINE/DDL,
-- writer privileges and group members before enabling any checkout.
-- Do not grant UPDATE or DELETE to the application writer. The SQL itself
-- does not make privileged DBA updates impossible.

