-- UC-019 · ordinary USOC affiliate discount inventory, MySQL 8.
-- READ ONLY. This file performs no DDL, DML, locking, session-variable changes,
-- fiscal operation or automatic correction of historic prices.
-- Requires WEB classification migration, CURS/PREU/DESCOMPTES with current schema.
-- Scope deliberately limited to the 500 latest validated affiliate enrollments.
-- Report ID_INSC/IDPAG and reason only, no personal names or documents.
-- Not a proof of the original price at enrollment (the live tariff can change).
WITH affiliate_sample AS (
    SELECT i.ID AS ID_INSC, i.IDPAG, i.`ANY` AS COURSE_YEAR,
           i.MES AS EDITION, i.CURS AS COURSE_CODE, i.A_PAGAR AS PAYABLE
    FROM inscripcions AS i
    WHERE i.TIPUS_DESC = 4 AND i.VALID_DESC = 1
      AND i.USOC_PAYMENT_MODEL = 'AFFILIATE_DISCOUNT'
    ORDER BY i.ID DESC
    LIMIT 500
), enrollment_scope AS (
    SELECT s.*,
           (SELECT COUNT(*) FROM inscripcions AS other
            WHERE other.IDPAG = s.IDPAG) AS IDPAG_ROWS,
           (SELECT COUNT(*) FROM curs AS check_course
            WHERE check_course.`ANY` = s.COURSE_YEAR
              AND check_course.MES = s.EDITION
              AND check_course.CURS = s.COURSE_CODE) AS COURSE_ROWS
    FROM affiliate_sample AS s
), matching_tariffs AS (
    SELECT s.ID_INSC, s.IDPAG, s.IDPAG_ROWS, s.COURSE_ROWS,
           COUNT(d.ID) AS TARIFF_ROWS,
           SUM(CASE WHEN d.ID IS NOT NULL
                 AND (d.PREU <> s.PAYABLE OR p.IMPORT <= d.PREU)
               THEN 1 ELSE 0 END) AS PRICE_CONFLICTS
    FROM enrollment_scope AS s
    LEFT JOIN curs AS c
      ON c.`ANY` = s.COURSE_YEAR AND c.MES = s.EDITION
     AND c.CURS = s.COURSE_CODE
    LEFT JOIN preu AS p
      ON p.ID = c.ID_PREU
     AND p.DATAI <= CURRENT_TIMESTAMP
     AND (p.DATAF IS NULL OR CURRENT_TIMESTAMP <= p.DATAF)
    LEFT JOIN descomptes AS d
      ON d.ID_PREU = p.ID AND d.TIPUS = 4
     AND (d.CURS = 'TOTS' OR d.CURS = s.COURSE_CODE
       OR d.CURS = c.HORES)
     AND (d.MES = 'TOTS' OR d.MES = s.EDITION)
     AND d.DATAI <= CURRENT_TIMESTAMP
     AND (d.DATAF IS NULL OR CURRENT_TIMESTAMP <= d.DATAF)
    GROUP BY s.ID_INSC, s.IDPAG, s.IDPAG_ROWS, s.COURSE_ROWS
)
SELECT ID_INSC, IDPAG, IDPAG_ROWS, COURSE_ROWS, TARIFF_ROWS,
       PRICE_CONFLICTS,
       CASE
         WHEN IDPAG_ROWS <> 1 THEN 'SHARED_IDPAG_REVIEW'
         WHEN COURSE_ROWS <> 1 THEN 'COURSE_SCOPE_REVIEW'
         WHEN TARIFF_ROWS = 0 THEN 'MISSING_TARIFF_REVIEW'
         WHEN TARIFF_ROWS > 1 THEN 'AMBIGUOUS_TARIFF_REVIEW'
         WHEN PRICE_CONFLICTS > 0 THEN 'CURRENT_PRICE_MISMATCH_REVIEW'
         ELSE 'NOT_AN_INCIDENT'
       END AS REVIEW_REASON
FROM matching_tariffs
WHERE IDPAG_ROWS <> 1 OR COURSE_ROWS <> 1
   OR TARIFF_ROWS <> 1 OR PRICE_CONFLICTS > 0
ORDER BY ID_INSC DESC;
