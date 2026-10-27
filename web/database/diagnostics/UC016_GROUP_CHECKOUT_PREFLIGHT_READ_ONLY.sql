-- UC-016 · WEB/legacy checkout GROUP preflight — READ ONLY (2026-10-17)
--
-- Run manually, only after an authorized environment selection, against
-- WEB-DEV / WEB-PRE or the confirmed WEB database; never against SIF as a
-- substitute. No DDL, INSERT, UPDATE, DELETE, sessions, email or fiscal writes.
-- Does NOT infer SIF coverage, invoice ownership, payer/fiscal recipient
-- equality, or correct preexisting legacy balances.
--
-- Legacy source columns used by PAY GroupBillingScopeReader:
-- inscripcions.ID, IDPAG, TIPUS_INSC, A_PAGAR, PAGAMENT, `INSC CURS`;
-- respGrups.IDPAG. Valid active states are '0','1','M'.
--
-- 1) Find an active row whose monetary state cannot authorize a new checkout.
-- No casts to FLOAT/DOUBLE. Money must be reconciled per inscription, not
-- netted across other participants in the same IDPAG.
SELECT
    i.IDPAG,
    i.ID AS ID_INSC,
    i.TIPUS_INSC,
    i.A_PAGAR,
    i.PAGAMENT,
    CASE
        WHEN i.A_PAGAR IS NULL OR i.PAGAMENT IS NULL
          THEN 'NULL_MONEY'
        WHEN i.A_PAGAR < 0 OR i.PAGAMENT < 0
          THEN 'NEGATIVE_MONEY'
        WHEN i.PAGAMENT > i.A_PAGAR
          THEN 'PARTICIPANT_OVERPAID'
        ELSE 'REVIEW'
    END AS UC016_DIAGNOSTIC
FROM inscripcions AS i
WHERE i.IDPAG IS NOT NULL
  AND i.`INSC CURS` IN ('0', '1', 'M')
  AND (
      i.A_PAGAR IS NULL
      OR i.PAGAMENT IS NULL
      OR i.A_PAGAR < 0
      OR i.PAGAMENT < 0
      OR i.PAGAMENT > i.A_PAGAR
  )
ORDER BY i.IDPAG, i.ID
LIMIT 250;

-- 2) Detect incomplete/mixed or oversized GROUP/PACK active scope.
-- 2000 members is the upper bound in the PAY scope reader.
SELECT
    i.IDPAG,
    COUNT(*) AS ACTIVE_ENROLLMENTS,
    COUNT(DISTINCT i.TIPUS_INSC) AS DISTINCT_TYPES,
    MIN(i.TIPUS_INSC) AS FIRST_TYPE,
    MAX(i.TIPUS_INSC) AS LAST_TYPE,
    CAST(SUM(i.A_PAGAR) AS DECIMAL(20,2)) AS TOTAL_GROSS_DUE,
    CAST(SUM(i.PAGAMENT) AS DECIMAL(20,2)) AS TOTAL_LEGACY_PAID
FROM inscripcions AS i
WHERE i.IDPAG IS NOT NULL
  AND i.`INSC CURS` IN ('0', '1', 'M')
GROUP BY i.IDPAG
HAVING ACTIVE_ENROLLMENTS > 2000
    OR DISTINCT_TYPES <> 1
    OR FIRST_TYPE NOT IN ('G', 'P')
    OR TOTAL_GROSS_DUE IS NULL
    OR TOTAL_LEGACY_PAID IS NULL
    OR TOTAL_GROSS_DUE <= 0
    OR TOTAL_LEGACY_PAID >= TOTAL_GROSS_DUE
ORDER BY i.IDPAG
LIMIT 250;

-- 3) Distinguish no/duplicate responsible from valid one for active groups.
-- Counts only; never exports personal data or a fiscal identity.
SELECT
    i.IDPAG,
    COUNT(DISTINCT i.ID) AS ACTIVE_GROUP_MEMBERS,
    COALESCE(r.RESPONSIBLE_ROWS, 0) AS RESPONSIBLE_ROWS
FROM inscripcions AS i
LEFT JOIN (
    SELECT IDPAG, COUNT(*) AS RESPONSIBLE_ROWS
    FROM respGrups
    GROUP BY IDPAG
) AS r ON r.IDPAG = i.IDPAG
WHERE i.IDPAG IS NOT NULL
  AND i.TIPUS_INSC = 'G'
  AND i.`INSC CURS` IN ('0', '1', 'M')
GROUP BY i.IDPAG, r.RESPONSIBLE_ROWS
HAVING RESPONSIBLE_ROWS <> 1
ORDER BY i.IDPAG
LIMIT 250;

-- Interpretation: a nonempty result means REVIEW; it does not grant permission
-- to update web. A zero-row result cannot certify SIF fiscal coverage,
-- payment ownership, valid prior invoices, double-worker isolation or E2E.
