-- UC-020c / DEC-UC020C-2026-10-17-01 — READ ONLY.
-- Run on an expressly approved WEB database only. No PII, UPDATE,
-- migration, flag activation or authorization to use stacked promotions.
SELECT DATABASE() AS web_database_checked;

-- PERCENTATGE is the reduction on preu.IMPORT; count invalid/ambiguous
-- catalogue rows before considering a promotion cutover.
SELECT COUNT(*) AS temporal_rows,
       COALESCE(SUM(CASE WHEN d.PERCENTATGE <= 0 OR d.PERCENTATGE >= 100
                          THEN 1 ELSE 0 END),0) AS invalid_percentage_rows,
       COALESCE(SUM(CASE WHEN p.ID IS NULL OR p.IMPORT <= 0
                          THEN 1 ELSE 0 END),0) AS missing_base_price,
       COALESCE(SUM(CASE WHEN p.ID IS NOT NULL
                           AND d.PERCENTATGE BETWEEN 1 AND 99
                           AND d.PREU <> ROUND(p.IMPORT * (100-d.PERCENTATGE)/100,2)
                          THEN 1 ELSE 0 END),0) AS percentage_net_mismatch,
       COALESCE(SUM(CASE WHEN d.PREU <= 0 THEN 1 ELSE 0 END),0)
           AS zero_or_negative_net
FROM descomptes AS d
LEFT JOIN preu AS p ON p.ID = d.ID_PREU
WHERE d.TIPUS BETWEEN 11 AND 99;

-- Distinguish the ACUM permission flag from actual stacked invoicing:
-- these are only aggregate rows. A code with ACUM=1 is a *candidate*
-- for a future approved two-component fiscal contract, not a charge.
SELECT ACUM, TIPUS_CALC, COUNT(*) AS code_rows,
       COALESCE(SUM(CASE WHEN USED = 0 THEN 1 ELSE 0 END),0) AS unused_rows
FROM promocions
GROUP BY ACUM, TIPUS_CALC
ORDER BY ACUM, TIPUS_CALC;

-- Meeting codes in trobades have no promocions.ACUM source: no stacking
-- permission can be inferred from their presence.
