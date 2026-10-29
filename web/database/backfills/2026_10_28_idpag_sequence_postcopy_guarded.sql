-- WEB · Idempotent post-copy reconciliation of every evidenced IDPAG source.
-- PREPARED ONLY, NOT EXECUTED; requires WEB schema + ALL 26 main WEB migrations
-- at baseline main@ab65afea8a6fbf55f2415f5cb43deccd30980f7a.
-- Additional migrations must be re-inventoried before this file is applied.
--
-- Unlike the original 2026_10_14_idpag_sequence.sql (inscripcions +
-- respGrups only), this also preserves high-water marks in durable checkout
-- journals, accepted group quotes, confirmation receipts and frozen price
-- evidence. These tables do NOT grant additional checkout/payment authority.
-- A durable orphan is a REVIEW candidate, not permission to re-use IDPAG.
-- No enrollment, group, snapshot, payment or SIF row is created/modified.
--
-- REQUIRED:
-- 1) SELECT-only WEB preflight including existence/shape of all source tables,
--    source maxima, uint/int compatibility, and independently issued IDs.
-- 2) Stop all IDPAG writers (WEB + legitimate INTRANET allocators).
-- 3) Read-only cross-system reconciliation, backup and approval.
-- 4) Require STRICT_ALL_TABLES, foreign_key_checks=1 and unique_checks=1
--    in the same MySQL session; refuse silent integer coercion/overflow.
-- 5) Run against EXACTLY web_dev, same SQL session as approval.
--    Set @IDPAG_POSTCOPY_APPROVED externally to
--      'APPROVE_IDPAG_SEQUENCE_DEV_ONLY'
--    The script NEVER grants itself approval. Unset approval -> no INSERT.
-- If any source table is missing, the SQL deliberately fails: fix DDL first.
-- An IDPAG may legitimately repeat across PACK/GRUP members. Do not
-- renumber, delete, or classify repetitions as collisions by themselves.

SELECT DATABASE() AS selected_schema;

-- Audit every available source independently. Preserve the unaggregated
-- maxima for review; an unexpectedly high value still needs an explanation.
SELECT source_name, max_idpag
FROM (
  SELECT 'inscripcions' AS source_name, MAX(IDPAG) AS max_idpag FROM inscripcions
  UNION ALL SELECT 'respGrups', MAX(IDPAG) FROM respGrups
  UNION ALL SELECT 'group_enrollment_attempts', MAX(IDPAG) FROM group_enrollment_attempts
  UNION ALL SELECT 'course_enrollment_attempt_journal', MAX(IDPAG) FROM course_enrollment_attempt_journal
  UNION ALL SELECT 'uc107_enrollment_receipt', MAX(IDPAG) FROM uc107_enrollment_receipt
  UNION ALL SELECT 'uc091_group_quote_snapshot', MAX(IDPAG) FROM uc091_group_quote_snapshot
  UNION ALL SELECT 'course_enrollment_pricing_snapshot', MAX(IDPAG) FROM course_enrollment_pricing_snapshot
  UNION ALL SELECT 'course_enrollment_temporal_snapshot', MAX(IDPAG) FROM course_enrollment_temporal_snapshot
  UNION ALL SELECT 'course_enrollment_stacked_coupon_snapshot', MAX(IDPAG) FROM course_enrollment_stacked_coupon_snapshot
  UNION ALL SELECT 'usoc_enrollment_contract_quote', MAX(IDPAG) FROM usoc_enrollment_contract_quote
  UNION ALL SELECT 'usoc_secretary_denial_offer', MAX(IDPAG) FROM usoc_secretary_denial_offer
  UNION ALL SELECT 'discount_documentary_projection', MAX(IDPAG) FROM discount_documentary_projection
  UNION ALL SELECT 'discount_documentary_acceptance', MAX(IDPAG) FROM discount_documentary_acceptance
  UNION ALL SELECT 'usoc_affiliate_enrollment_price_snapshot', MAX(IDPAG) FROM usoc_affiliate_enrollment_price_snapshot
) AS existing_maxima
ORDER BY source_name;

-- The derived SELECT returns exactly one high-water mark. The approval gate
-- is placed OUTSIDE its aggregate, so an absent approval yields zero rows,
-- not a fake "1, 0" row (a subtle aggregate SQL safety hazard).
INSERT INTO idpag_sequence (ID, LAST_IDPAG)
SELECT 1, src.max_idpag
FROM (
  SELECT COALESCE(MAX(x.idpag),0) AS max_idpag
  FROM (
    SELECT MAX(IDPAG) AS idpag FROM inscripcions
    UNION ALL SELECT MAX(IDPAG) FROM respGrups
    UNION ALL SELECT MAX(IDPAG) FROM group_enrollment_attempts
    UNION ALL SELECT MAX(IDPAG) FROM course_enrollment_attempt_journal
    UNION ALL SELECT MAX(IDPAG) FROM uc107_enrollment_receipt
    UNION ALL SELECT MAX(IDPAG) FROM uc091_group_quote_snapshot
    UNION ALL SELECT MAX(IDPAG) FROM course_enrollment_pricing_snapshot
    UNION ALL SELECT MAX(IDPAG) FROM course_enrollment_temporal_snapshot
    UNION ALL SELECT MAX(IDPAG) FROM course_enrollment_stacked_coupon_snapshot
    UNION ALL SELECT MAX(IDPAG) FROM usoc_enrollment_contract_quote
    UNION ALL SELECT MAX(IDPAG) FROM usoc_secretary_denial_offer
    UNION ALL SELECT MAX(IDPAG) FROM discount_documentary_projection
    UNION ALL SELECT MAX(IDPAG) FROM discount_documentary_acceptance
    UNION ALL SELECT MAX(IDPAG) FROM usoc_affiliate_enrollment_price_snapshot
  ) AS x
) AS src
WHERE DATABASE()='web_dev'
  AND @IDPAG_POSTCOPY_APPROVED = 'APPROVE_IDPAG_SEQUENCE_DEV_ONLY'
  AND FIND_IN_SET('STRICT_ALL_TABLES', @@SESSION.sql_mode) > 0
  AND @@SESSION.foreign_key_checks = 1
  AND @@SESSION.unique_checks = 1
ON DUPLICATE KEY UPDATE LAST_IDPAG =
  GREATEST(idpag_sequence.LAST_IDPAG, VALUES(LAST_IDPAG));

SELECT ROW_COUNT() AS rows_affected_this_session;
SELECT ID,LAST_IDPAG FROM idpag_sequence WHERE ID=1;
-- Acceptance: exactly one singleton row and LAST_IDPAG >= EVERY source
-- maximum. Postflight must compare all source maxima again, not two.
-- An unapplied migration/absent table is NO-GO, never an implicit zero.
-- Never reset the sequence to MAX when LAST_IDPAG is already higher.
