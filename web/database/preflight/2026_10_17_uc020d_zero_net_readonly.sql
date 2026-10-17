-- UC-020d: boundary of an approved promotional enrollment with NET_AMOUNT = 0.
-- Read-only and aggregated; no DNI, coupon code, IDPAG, enrollment ID or price
-- values are emitted. This is NOT proof of a fiscal invoice or zero-euro right.
-- Do not run on a live server before the relevant environment authorization.
-- Prerequisites: inspect ENGINE and required columns with the existing
-- 2026_10_16_uc020d_claim_index_time_readonly.sql preflight.
-- No DDL, DML, locks, server configuration or transaction-state changes.
--
-- A 100% PERCENT or 0.00 FIXED offer is allowed by the current WEB guard.
-- SIF's RedsysCoursePaymentIntentService refuses a pending amount <= 0.
-- Only this aggregate is checked here; PAY/SIF and the approval decision are
-- outside the WEB database, and must be qualified separately.
SELECT
    COUNT(*) AS zero_net_snapshot_count,
    COALESCE(SUM(CASE WHEN s.DISCOUNT_KIND = 'UNIQUE' THEN 1 ELSE 0 END),0)
        AS zero_net_unique_count,
    COALESCE(SUM(CASE WHEN s.DISCOUNT_KIND = 'MEETING' THEN 1 ELSE 0 END),0)
        AS zero_net_meeting_count,
    COALESCE(SUM(CASE WHEN s.DISCOUNT_MODE = 'PERCENT'
                       AND s.DISCOUNT_PCT = 100 THEN 1 ELSE 0 END),0)
        AS zero_net_full_percentage_count,
    COALESCE(SUM(CASE WHEN s.DISCOUNT_MODE = 'FIXED' THEN 1 ELSE 0 END),0)
        AS zero_net_fixed_count,
    COALESCE(SUM(CASE WHEN i.ID IS NULL THEN 1 ELSE 0 END),0)
        AS missing_enrollment_count,
    COALESCE(SUM(CASE WHEN i.ID IS NOT NULL
                       AND (i.IDPAG IS NULL OR i.IDPAG <> s.IDPAG
                            OR i.A_PAGAR IS NULL
                            OR i.A_PAGAR <> s.NET_AMOUNT)
                      THEN 1 ELSE 0 END),0)
        AS enrollment_price_or_idpag_mismatch_count
FROM course_enrollment_pricing_snapshot AS s
LEFT JOIN inscripcions AS i ON i.ID = s.ID_INSC
WHERE s.NET_AMOUNT = 0.00;
