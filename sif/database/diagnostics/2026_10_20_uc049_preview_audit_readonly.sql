-- UC-049 · operator-only READ-ONLY diagnosis of PREVIEW audit results.
-- Execute only against the explicitly selected SIF DB with authorized read
-- access. This is NOT a migration, repair command or release authorization.
-- The audit is append-only: REQUESTED is not proof of a completed preview.
-- No recipient email, payload, body, secret, hash or PDF is selected.

-- 1. Aggregate PREVIEW evidence by signed request + exact invoice/document.
-- One REQUESTED and one terminal outcome is the expected completed shape.
SELECT
    REQUEST_ID,
    UUID_FACTURA,
    FACTURA_DOCUMENT_ID,
    COUNT(*) AS total_rows,
    SUM(RESULT = 'REQUESTED') AS requested_count,
    SUM(RESULT IN ('ALLOWED', 'DENIED', 'FAILED')) AS terminal_count,
    MIN(RECORDED_AT) AS first_recorded_at,
    MAX(RECORDED_AT) AS last_recorded_at,
    CASE
        WHEN SUM(RESULT = 'REQUESTED') = 1
         AND SUM(RESULT IN ('ALLOWED', 'DENIED', 'FAILED')) = 1
         AND COUNT(*) = 2 THEN 'PAIR_RECORDED'
        WHEN SUM(RESULT = 'REQUESTED') = 1
         AND SUM(RESULT IN ('ALLOWED', 'DENIED', 'FAILED')) = 0
         AND COUNT(*) = 1 THEN 'IN_FLIGHT_OR_ABANDONED_REVIEW'
        ELSE 'REVIEW_REQUIRED'
    END AS audit_diagnostic
FROM fiscal_document_access
WHERE ACTION = 'PREVIEW'
GROUP BY REQUEST_ID, UUID_FACTURA, FACTURA_DOCUMENT_ID
ORDER BY last_recorded_at DESC
LIMIT 100;

-- 2. Only anomalous/missing/duplicate PREVIEW pairs.
-- REVIEW_REQUIRED rows must never trigger an automatic SMTP send or retry.
SELECT
    REQUEST_ID,
    UUID_FACTURA,
    FACTURA_DOCUMENT_ID,
    COUNT(*) AS audit_rows,
    SUM(RESULT = 'REQUESTED') AS requested_count,
    SUM(RESULT IN ('ALLOWED', 'DENIED', 'FAILED')) AS terminal_count,
    MAX(RECORDED_AT) AS last_recorded_at
FROM fiscal_document_access
WHERE ACTION = 'PREVIEW'
GROUP BY REQUEST_ID, UUID_FACTURA, FACTURA_DOCUMENT_ID
HAVING NOT (
    COUNT(*) = 2
    AND SUM(RESULT = 'REQUESTED') = 1
    AND SUM(RESULT IN ('ALLOWED', 'DENIED', 'FAILED')) = 1
)
ORDER BY last_recorded_at DESC
LIMIT 100;

-- 3. Delayed/unreconciled REQUESTED rows. Still READ-ONLY.
-- A missing terminal may be a crash, audit insert failure or an active
-- request. Do not automatically mark it ALLOWED or resend any email.
SELECT
    REQUEST_ID,
    UUID_FACTURA,
    FACTURA_DOCUMENT_ID,
    MIN(RECORDED_AT) AS requested_at,
    TIMESTAMPDIFF(MINUTE, MIN(RECORDED_AT), CURRENT_TIMESTAMP) AS age_minutes
FROM fiscal_document_access
WHERE ACTION = 'PREVIEW'
GROUP BY REQUEST_ID, UUID_FACTURA, FACTURA_DOCUMENT_ID
HAVING SUM(RESULT = 'REQUESTED') = 1
   AND SUM(RESULT IN ('ALLOWED', 'DENIED', 'FAILED')) = 0
   AND MIN(RECORDED_AT) < (CURRENT_TIMESTAMP - INTERVAL 5 MINUTE)
ORDER BY requested_at DESC
LIMIT 100;
