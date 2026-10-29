-- UC-011 lifecycle source inventory, SELECT-only. These are NOT a transfer
-- ledger. Review evidence and original/target relationship before building
-- optional lifecycle CSV; names/notes are deliberately omitted.
SELECT SOURCE_ENROLLMENT_ID, TARGET_ENROLLMENT_ID, ORIGINAL_AMOUNT,
       TARGET_AMOUNT, MANAGEMENT_FEE, DIFFERENCE_AMOUNT,
       ECONOMIC_DECISION, CREATED_AT
FROM course_change_event_legacy_20260915 ORDER BY ID;

SELECT ENROLLMENT_ID, ECONOMIC_DECISION, RETURN_AMOUNT, CREDIT_AMOUNT,
       UUID_REFUND_PAYMENT, UUID_CREDIT, EFFECTIVE_AT
FROM enrollment_cancellation_event ORDER BY ID;
