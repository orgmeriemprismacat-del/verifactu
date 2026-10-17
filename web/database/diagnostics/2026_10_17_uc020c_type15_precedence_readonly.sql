-- UC-020c — PRIORITY INVESTIGATION ONLY. READ ONLY.
-- Confirm DATABASE() on the intended WEB environment before running.
-- Does not approve a commercial priority rule, create discounts, or expose PII.
SELECT DATABASE() AS inspected_database, @@session.time_zone AS session_time_zone;

-- Overlapping periods and scopes where an active or future TYPE=15 offer
-- could collide with another temporal type. A pair is a review candidate,
-- NOT necessarily an error. Do not auto-select a winning commercial rule.
SELECT COUNT(*) AS type15_cross_type_overlap_candidates,
       SUM(CASE WHEN a.TIPUS < b.TIPUS THEN 1 ELSE 0 END)
          AS type15_lower_priority_candidates,
       SUM(CASE WHEN a.TIPUS > b.TIPUS THEN 1 ELSE 0 END)
          AS type15_higher_priority_candidates
FROM descomptes AS a
JOIN descomptes AS b
  ON a.ID_PREU = b.ID_PREU
 AND a.ID <> b.ID
 AND a.TIPUS = 15 AND b.TIPUS BETWEEN 11 AND 99 AND b.TIPUS <> 15
 AND (a.CURS = b.CURS OR a.CURS = 'TOTS' OR b.CURS = 'TOTS')
 AND (a.MES = b.MES OR a.MES = 'TOTS' OR b.MES = 'TOTS')
 AND (a.DATAF IS NULL OR a.DATAF >= b.DATAI)
 AND (b.DATAF IS NULL OR b.DATAF >= a.DATAI);

-- Same TYPE=15 with overlapping scope/window: an ID cannot be selected
-- unambiguously by the current frozen quote contract.
SELECT COUNT(*) AS ambiguous_type15_row_pairs
FROM descomptes AS a
JOIN descomptes AS b
  ON a.ID < b.ID
 AND a.ID_PREU = b.ID_PREU
 AND a.TIPUS = 15 AND b.TIPUS = 15
 AND (a.CURS = b.CURS OR a.CURS = 'TOTS' OR b.CURS = 'TOTS')
 AND (a.MES = b.MES OR a.MES = 'TOTS' OR b.MES = 'TOTS')
 AND (a.DATAF IS NULL OR a.DATAF >= b.DATAI)
 AND (b.DATAF IS NULL OR b.DATAF >= a.DATAI);

-- Require an approved decision before resolving priority or stacking.
