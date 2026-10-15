-- UC-015, 12/10/2026. READ ONLY: web_dev / gestio_dev via phpMyAdmin.
-- SELECT CURRENT DATABASE FIRST. Execute only against a controlled DEV copy.
-- This is WEB legacy inventory, NOT the SIF authoritative financial balance.
-- No mutation, no PII row dumps. Multiple distinct documents may indicate
-- different fiscal recipients but do not establish the legal invoice recipient.
SELECT DATABASE() AS inspected_database, CURRENT_TIMESTAMP AS checked_at;

SELECT
    i.IDPAG AS legacy_payment_group,
    COUNT(*) AS enrollment_rows,
    COUNT(DISTINCT i.ID) AS distinct_enrollments,
    COUNT(DISTINCT NULLIF(
        UPPER(REPLACE(REPLACE(REPLACE(TRIM(i.DNI), ' ', ''), '.', ''), '-', '')), ''
    )) AS distinct_declared_documents,
    COUNT(DISTINCT CONCAT_WS('|', i.NOM, i.COGNOMS, i.DNI, i.ADRECA, i.Codi_Postal, i.Poblacio))
        AS distinct_legacy_recipient_snapshots,
    SUM(CAST(i.A_PAGAR AS DECIMAL(16,2))) AS web_projected_contract_eur,
    SUM(CAST(COALESCE(i.PAGAMENT, 0) AS DECIMAL(16,2))) AS web_projected_paid_eur,
    SUM(CASE WHEN i.FACTURA_RELACIONADA IS NOT NULL
                  AND TRIM(CAST(i.FACTURA_RELACIONADA AS CHAR)) NOT IN ('', '0')
             THEN 1 ELSE 0 END) AS with_existing_legacy_invoice,
    MIN(i.ID) AS first_enrollment_id,
    MAX(i.ID) AS last_enrollment_id
FROM inscripcions AS i
WHERE i.TIPUS_INSC = 'P'
  AND i.IDPAG IS NOT NULL
  AND i.`INSC CURS` IN ('0', '1', 'M')
GROUP BY i.IDPAG
HAVING COUNT(DISTINCT i.ID) >= 2
ORDER BY distinct_declared_documents DESC, i.IDPAG
LIMIT 1000;

-- A second report identifies which legacy PACK groups MUST NOT be routed
-- as full-charge/one-recipient checkouts, regardless of what browser submitted.
SELECT
    t.classification,
    COUNT(*) AS pack_groups
FROM (
    SELECT i.IDPAG,
      CASE
        WHEN COUNT(DISTINCT NULLIF(
            UPPER(REPLACE(REPLACE(REPLACE(TRIM(i.DNI), ' ', ''), '.', ''), '-', '')), ''
        )) > 1 THEN 'REVIEW_MULTIPLE_DECLARED_DOCUMENTS'
        WHEN SUM(CASE WHEN i.FACTURA_RELACIONADA IS NOT NULL
                          AND TRIM(CAST(i.FACTURA_RELACIONADA AS CHAR)) NOT IN ('', '0')
                      THEN 1 ELSE 0 END) > 0 THEN 'REVIEW_EXISTING_LEGACY_INVOICE'
        WHEN SUM(CAST(COALESCE(i.PAGAMENT, 0) AS DECIMAL(16,2))) > 0
             THEN 'REVIEW_WEB_PROJECTED_PARTIAL_PAYMENT'
        ELSE 'CANDIDATE_ONLY_REQUIRES_SIF_RECONCILIATION'
      END AS classification
    FROM inscripcions AS i
    WHERE i.TIPUS_INSC = 'P'
      AND i.IDPAG IS NOT NULL
      AND i.`INSC CURS` IN ('0', '1', 'M')
    GROUP BY i.IDPAG
    HAVING COUNT(DISTINCT i.ID) >= 2
) AS t
GROUP BY t.classification
ORDER BY t.classification;
