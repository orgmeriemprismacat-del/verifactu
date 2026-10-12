-- Extension ONLY of the existing nonpayable authorization.
-- Future PAY token/billing-confirmation staging is feature gated;
-- none of these columns makes a PREPARED case payable by itself.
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

ALTER TABLE withdrawn_course_debt_authorization
  DROP CHECK chk_withdrawn_auth_state;

ALTER TABLE withdrawn_course_debt_authorization
  ADD CONSTRAINT chk_withdrawn_auth_state CHECK (
    STATE IN ('PREPARED_NOT_PAYABLE', 'LINK_ISSUED',
              'REDSYS_PENDING', 'SETTLED', 'CANCELLED', 'REVIEW_REQUIRED')
  );

-- A new link is a distinct permission; it never restores the old link.
-- Link tokens are random and stored only as SHA-256 digests in the database.

-- Preserve one live application for an original enrollment across every
-- pre-settlement state, not just the original PREPARED state.
ALTER TABLE withdrawn_course_debt_authorization
  MODIFY COLUMN ACTIVE_ID_INSC BIGINT GENERATED ALWAYS AS (
    CASE WHEN STATE IN ('PREPARED_NOT_PAYABLE', 'LINK_ISSUED', 'REDSYS_PENDING')
      THEN ID_INSC ELSE NULL END
  ) STORED;

-- Fiscal receipt registration never changes the original course link.
