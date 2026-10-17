-- UC-020c: READ ONLY. Execute only on the intended WEB environment after
-- checking DATABASE(), not on SIF or GESTIO. Never run UPDATE/DDL here.
-- Aggregates only: no students, coupon codes, personal data or monetary rows.
SELECT DATABASE() AS inspected_database,
       @@session.time_zone AS session_time_zone,
       @@session.transaction_isolation AS session_isolation,
       CURRENT_TIMESTAMP AS observed_at;

-- UC-020c new checkout preflight rejects non-REPEATABLE-READ and absence
-- of the index with this precise name and leftmost prefix (ID_PREU,DATAI).
-- No ALTER/CREATE here; a zero means inspect the WEB schema before cutover.
SELECT COUNT(*) AS expected_price_window_indexes
FROM (
  SELECT INDEX_NAME
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'descomptes'
    AND INDEX_NAME = 'idx_desc_price_window'
  GROUP BY INDEX_NAME
  HAVING SUM(CASE WHEN COLUMN_NAME = 'ID_PREU' AND SEQ_IN_INDEX = 1
                  THEN 1 ELSE 0 END) = 1
     AND SUM(CASE WHEN COLUMN_NAME = 'DATAI' AND SEQ_IN_INDEX = 2
                  THEN 1 ELSE 0 END) = 1
) AS indexed_range;

SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('descomptes', 'preu', 'inscripcions',
                     'course_enrollment_pricing_snapshot');

SELECT COUNT(*) AS temporal_rules_total,
       SUM(CASE WHEN DATAI <= CURRENT_TIMESTAMP
                 AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)
                THEN 1 ELSE 0 END) AS temporal_rules_active,
       SUM(CASE WHEN TIPUS = 15 THEN 1 ELSE 0 END) AS type_15_requires_separate_priority_check,
       SUM(CASE WHEN DATAF IS NOT NULL AND DATAF < DATAI
                THEN 1 ELSE 0 END) AS invalid_date_windows,
       SUM(CASE WHEN PERCENTATGE NOT BETWEEN 0 AND 100
                THEN 1 ELSE 0 END) AS invalid_percent_values
FROM descomptes
WHERE TIPUS BETWEEN 11 AND 99;

-- A count is a review signal, not an authorization or automated fix.
SELECT COUNT(*) AS rows_requiring_price_review,
       SUM(CASE WHEN p.ID IS NOT NULL
                 AND d.PERCENTATGE BETWEEN 1 AND 100
                 AND d.PREU <> ROUND(p.IMPORT * (100 - d.PERCENTATGE) / 100, 2)
                THEN 1 ELSE 0 END) AS stored_percentage_net_disagreements
FROM descomptes d
LEFT JOIN preu p ON p.ID = d.ID_PREU
WHERE d.TIPUS BETWEEN 11 AND 99
  AND (p.ID IS NULL OR d.PREU < 0 OR d.PREU >= p.IMPORT
       OR (d.PERCENTATGE BETWEEN 1 AND 100
           AND d.PREU <> ROUND(p.IMPORT * (100 - d.PERCENTATGE) / 100, 2)));

-- Potential duplicate valid offers: same tariff/type with intersecting
-- course, edition and timestamp windows. Not every pair is necessarily a
-- defect: report for business priority review; do not mutate catalogue data.
SELECT COUNT(*) AS potentially_overlapping_rule_pairs
FROM descomptes a
JOIN descomptes b
  ON a.ID < b.ID AND a.ID_PREU = b.ID_PREU AND a.TIPUS = b.TIPUS
 AND (a.CURS = b.CURS OR a.CURS = 'TOTS' OR b.CURS = 'TOTS')
 AND (a.MES = b.MES OR a.MES = 'TOTS' OR b.MES = 'TOTS')
 AND (a.DATAF IS NULL OR a.DATAF >= b.DATAI)
 AND (b.DATAF IS NULL OR b.DATAF >= a.DATAI)
WHERE a.TIPUS BETWEEN 11 AND 99;
