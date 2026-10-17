-- UC-020c: read-only postmigration audit. NEVER run as part of PR review.
-- Intended WEB database only (web_dev / web_pre, after DBA-approved DDL).
-- Outputs aggregates and no DNI, name, email, canonical coupon or IDPAG.
-- A missing table should cause SQL failure, NOT be treated as zero errors.
SELECT DATABASE() AS inspected_web_schema;

SELECT COUNT(*) AS stacked_rows,
       COALESCE(SUM(CASE WHEN i.ID IS NULL THEN 1 ELSE 0 END),0)
           AS missing_inscription,
       COALESCE(SUM(CASE WHEN t.ID_INSC IS NULL THEN 1 ELSE 0 END),0)
           AS missing_temporal_snapshot,
       COALESCE(SUM(CASE WHEN i.ID IS NOT NULL
                          AND (CAST(i.IDPAG AS UNSIGNED) <> s.IDPAG
                          OR CAST(i.A_PAGAR AS DECIMAL(12,2)) <> s.FINAL_NET_AMOUNT)
                         THEN 1 ELSE 0 END),0) AS enrollment_identity_or_net_mismatch,
       COALESCE(SUM(CASE WHEN t.ID_INSC IS NOT NULL
                          AND (t.IDPAG <> s.IDPAG
                          OR BINARY t.RULE_FINGERPRINT <> BINARY s.TEMPORAL_RULE_FINGERPRINT
                          OR t.BASE_AMOUNT <> s.BASE_AMOUNT
                          OR t.NET_AMOUNT <> s.TEMPORAL_NET_AMOUNT
                          OR t.DISCOUNT_AMOUNT <> s.TEMPORAL_DISCOUNT_AMOUNT)
                         THEN 1 ELSE 0 END),0) AS original_temporal_proof_mismatch,
       COALESCE(SUM(CASE WHEN s.COUPON_ACUM <> 1
                          OR s.COUPON_BASIS_AMOUNT <> s.TEMPORAL_NET_AMOUNT
                          OR s.BASE_AMOUNT <> s.TEMPORAL_DISCOUNT_AMOUNT + s.TEMPORAL_NET_AMOUNT
                          OR s.TEMPORAL_NET_AMOUNT <> s.COUPON_DISCOUNT_AMOUNT + s.FINAL_NET_AMOUNT
                          OR s.TOTAL_DISCOUNT_AMOUNT <> s.TEMPORAL_DISCOUNT_AMOUNT + s.COUPON_DISCOUNT_AMOUNT
                         THEN 1 ELSE 0 END),0) AS component_arithmetic_mismatch
FROM course_enrollment_stacked_coupon_snapshot AS s
LEFT JOIN inscripcions AS i ON i.ID = s.ID_INSC
LEFT JOIN course_enrollment_temporal_snapshot AS t ON t.ID_INSC = s.ID_INSC;

-- No AUTO-REPAIR and no historic backfill: mismatch must stay NO-GO
-- until investigated manually under the fiscal change-control process.
