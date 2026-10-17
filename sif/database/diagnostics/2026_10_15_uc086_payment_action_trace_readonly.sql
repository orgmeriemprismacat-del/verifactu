-- UC-086 | Payment action audit consistency | READ ONLY | MySQL 8
-- Baseline main: 6f72def5b5b638e0582733a174190da7717bd9c6
-- No DDL, DML, locks, auto-repairs, or payment operations.
-- Execute with a read-only account, against the intended SIF environment.
-- These are REVIEW candidates, not proof that a payment failed or succeeded.
-- Keep the original audit rows unchanged and correlate with transaction,
-- allocations, external receipts and channel evidence before any recovery.

-- A. Aged request groups with fewer terminal results than REQUESTED entries.
-- Installment UC-023 may use CREATE_REQUEST for the request and CREATE for
-- its terminal; grouping by ACTION would incorrectly report an orphan.
-- An untrusted or reused request ID may also group unrelated operations:
-- investigate individual chronological rows, do not auto-create terminals.
-- Group by known operation family and actor: direct VIEW/ACCESS_DENIED events
-- must not hide a missing CREATE terminal. UC-023 changes terminal ACTION.
-- Reused request identifiers can still mask attempts; this is not a pairing proof.
WITH audit_families AS (
    SELECT *, CASE
        WHEN ACTION IN ('CREATE_REQUEST', 'CREATE', 'IDEMPOTENCY_REUSE')
          OR (ACTION IN ('VALIDATION_REJECTED', 'MARK_ERROR')
              AND REASON_CODE IN ('UC023_REJECTED', 'UC023_FAILED'))
        THEN 'CREATE' ELSE ACTION END AS ACTION_FAMILY
    FROM payment_action_event
)
SELECT
    REQUEST_ID,
    CORRELATION_ID,
    SOURCE_ENVIRONMENT,
    SOURCE_CHANNEL,
    ACTOR_TYPE, ACTOR_ID, ACTOR_ROLE, ACTION_FAMILY,
    COUNT(*) AS EVENTS_TOTAL,
    SUM(CASE WHEN RESULT = 'REQUESTED' AND IS_TERMINAL = 0 THEN 1 ELSE 0 END)
        AS REQUESTED_COUNT,
    SUM(CASE WHEN RESULT <> 'REQUESTED' AND IS_TERMINAL = 1 THEN 1 ELSE 0 END)
        AS TERMINAL_COUNT,
    MIN(CASE WHEN RESULT = 'REQUESTED' THEN RECORDED_AT END)
        AS FIRST_REQUEST_RECORDED_AT,
    MAX(RECORDED_AT) AS LAST_EVENT_RECORDED_AT
FROM audit_families
GROUP BY REQUEST_ID, CORRELATION_ID, SOURCE_ENVIRONMENT, SOURCE_CHANNEL,
         ACTOR_TYPE, ACTOR_ID, ACTOR_ROLE, ACTION_FAMILY
HAVING REQUESTED_COUNT > TERMINAL_COUNT
   AND FIRST_REQUEST_RECORDED_AT < NOW(6) - INTERVAL 15 MINUTE
ORDER BY FIRST_REQUEST_RECORDED_AT, REQUEST_ID;

-- B. Storage-level violations of the repository's result/terminal contract.
SELECT ID, UUID_EVENT, UUID_PAYMENT, REQUEST_ID, CORRELATION_ID,
       ACTION, RESULT, IS_TERMINAL, SOURCE_CHANNEL, RECORDED_AT
FROM payment_action_event
WHERE (RESULT = 'REQUESTED' AND IS_TERMINAL <> 0)
   OR (RESULT <> 'REQUESTED' AND IS_TERMINAL <> 1)
ORDER BY RECORDED_AT, ID;

-- C. CREATE/REUSE terminal events without a linked payment UUID.
-- Check whether an action deliberately has no economic payment before
-- classifying a finding as an integrity incident.
SELECT ID, UUID_EVENT, REQUEST_ID, CORRELATION_ID,
       ACTION, RESULT, PAYMENT_IDEMPOTENCY_KEY,
       SOURCE_CHANNEL, RECORDED_AT
FROM payment_action_event
WHERE ACTION IN ('CREATE', 'IDEMPOTENCY_REUSE')
  AND RESULT IN ('SUCCEEDED', 'REUSED')
  AND UUID_PAYMENT IS NULL
ORDER BY RECORDED_AT, ID;

-- D. Reconstruct the chronological audit for a reviewed correlation.
-- E below is exact for new REQUEST_CAUSE_V1 events; A remains a legacy heuristic.
-- Replace the value with a test/review identifier; run read-only.
-- SELECT ID, UUID_EVENT, UUID_PAYMENT, PAYMENT_IDEMPOTENCY_KEY,
--        REQUEST_ID, CORRELATION_ID, ACTION, RESULT, IS_TERMINAL,
--        SOURCE_ENVIRONMENT, SOURCE_CHANNEL, ACTOR_TYPE, ACTOR_ID,
--        ACTOR_ROLE, REASON_CODE, ERROR_CODE, OCCURRED_AT, RECORDED_AT
-- FROM payment_action_event
-- WHERE CORRELATION_ID = '<correlation-id>'
-- ORDER BY RECORDED_AT, ID;

-- E. New-format requests missing their own terminal (unique request event UUID).
-- Legacy rows without the marker are intentionally not classified here.
-- Never infer a bank outcome or synthesize audit events from this result.
SELECT r.ID, r.UUID_EVENT, r.REQUEST_ID, r.CORRELATION_ID,
       r.ACTION, r.SOURCE_CHANNEL, r.RECORDED_AT
FROM payment_action_event r
WHERE r.RESULT = 'REQUESTED' AND r.IS_TERMINAL = 0
  AND JSON_UNQUOTE(JSON_EXTRACT(r.CHANGESET_JSON, '$.payment_audit_contract')) = 'REQUEST_CAUSE_V1'
  AND r.RECORDED_AT < NOW(6) - INTERVAL 15 MINUTE
  AND NOT EXISTS (
      SELECT 1 FROM payment_action_event t
      WHERE t.CAUSATION_ID = r.UUID_EVENT
        AND t.RESULT <> 'REQUESTED' AND t.IS_TERMINAL = 1
  )
ORDER BY r.RECORDED_AT, r.ID;
