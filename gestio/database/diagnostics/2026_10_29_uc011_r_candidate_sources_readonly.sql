-- UC-011 R REVIEW: export UTF-8 CSV with headers. SOURCE_ONLY, never fiscal proof.
-- Extract in one frozen GESTIO cut. No personal identifiers or payment rows.
-- Used with preview-uc011-rectification-candidates.php via private bundle.
SELECT id, tipus, entitat, factura_relacionada, num
FROM factures
WHERE UPPER(TRIM(tipus)) IN ('A', 'R')
ORDER BY id;
