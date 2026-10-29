-- UC-011 REVIEW ONLY. Export result as UTF-8 CSV WITH COLUMN HEADERS.
-- Run on the frozen original GESTIO source; no SELECT * / no customer fields.
-- Do not compare against a SIF snapshot from a different extraction cut.
SELECT id, num, tipus, any, ordre
FROM factures
ORDER BY id;
