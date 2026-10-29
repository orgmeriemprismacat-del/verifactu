-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql
-- Canonical SHA256: 68e87360efb93afb4cd0b0468095fe760f300753a95c370a20fc9abca61d1a9c
-- Review group: 29_review_fragments

-- Canonical source lines 4-13
ALTER TABLE withdrawn_course_debt_authorization
  ADD COLUMN LINK_TOKEN_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  ADD COLUMN LINK_EXPIRES_AT DATETIME(6) NULL,
  ADD COLUMN UUID_INTENT CHAR(36) NULL,
  ADD COLUMN DS_ORDER VARCHAR(40) NULL,
  ADD COLUMN BILLING_SNAPSHOT_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  ADD COLUMN PAYER_SNAPSHOT_JSON JSON NULL,
  ADD UNIQUE KEY uq_withdrawn_link_token (LINK_TOKEN_SHA256),
  ADD UNIQUE KEY uq_withdrawn_intent (UUID_INTENT),
  ADD UNIQUE KEY uq_withdrawn_order (DS_ORDER);

-- Canonical source lines 18-22
ALTER TABLE withdrawn_course_debt_authorization
  ADD CONSTRAINT chk_withdrawn_auth_state CHECK (
    STATE IN ('PREPARED_NOT_PAYABLE', 'LINK_ISSUED',
              'REDSYS_PENDING', 'SETTLED', 'CANCELLED', 'REVIEW_REQUIRED')
  );

-- Canonical source lines 29-33
ALTER TABLE withdrawn_course_debt_authorization
  MODIFY COLUMN ACTIVE_ID_INSC BIGINT GENERATED ALWAYS AS (
    CASE WHEN STATE IN ('PREPARED_NOT_PAYABLE', 'LINK_ISSUED', 'REDSYS_PENDING')
      THEN ID_INSC ELSE NULL END
  ) STORED;
