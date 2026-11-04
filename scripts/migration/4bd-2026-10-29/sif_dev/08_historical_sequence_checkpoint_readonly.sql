-- SELECT-only UC011 checkpoint diagnostics for a separately authorized SIF snapshot.
-- Prepared for phpMyAdmin; this file does not authorize execution on a real DB.
-- Checkpoint values are not permission to import, reserve or issue a number.
-- Compare reviewed candidate series/year/sequence with these values through
-- the existing HistoricalInvoiceMigrationPreflight. Do not advance LAST_NUM,
-- call FiscalSequenceRepository::next(), or bypass its coexistence guard.
SELECT DATABASE() AS connected_database, VERSION() AS mysql_version;

SELECT s.TIPUS_SERIE, s.ANY_FACT, s.LAST_NUM,
       COUNT(f.UUID_FACTURA) AS existing_invoice_rows,
       MAX(f.NUM_SEQ) AS greatest_existing_invoice_sequence
FROM sif_dev.fiscal_sequence s
LEFT JOIN sif_dev.factura f
  ON f.TIPUS_SERIE = s.TIPUS_SERIE AND f.ANY_FACT = s.ANY_FACT
GROUP BY s.TIPUS_SERIE, s.ANY_FACT, s.LAST_NUM
ORDER BY s.TIPUS_SERIE, s.ANY_FACT;

-- Existing invoices ahead of the checkpoint also require review; do not repair
-- their number, material hash or checkpoint from this diagnostic.
SELECT f.TIPUS_SERIE, f.ANY_FACT, s.LAST_NUM,
       COUNT(*) AS existing_rows_ahead_of_checkpoint,
       MIN(f.NUM_SEQ) AS first_sequence_ahead,
       MAX(f.NUM_SEQ) AS last_sequence_ahead
FROM sif_dev.factura f
JOIN sif_dev.fiscal_sequence s
  ON s.TIPUS_SERIE = f.TIPUS_SERIE AND s.ANY_FACT = f.ANY_FACT
WHERE f.NUM_SEQ > s.LAST_NUM
GROUP BY f.TIPUS_SERIE, f.ANY_FACT, s.LAST_NUM
ORDER BY f.TIPUS_SERIE, f.ANY_FACT;

-- A missing checkpoint has a distinct canonical rule, including current-year
-- protection. An empty result does not certify coexistence or cutover readiness.
SELECT f.TIPUS_SERIE, f.ANY_FACT, COUNT(*) AS existing_invoice_rows,
       MAX(f.NUM_SEQ) AS greatest_existing_invoice_sequence
FROM sif_dev.factura f
LEFT JOIN sif_dev.fiscal_sequence s
  ON s.TIPUS_SERIE = f.TIPUS_SERIE AND s.ANY_FACT = f.ANY_FACT
WHERE s.TIPUS_SERIE IS NULL
GROUP BY f.TIPUS_SERIE, f.ANY_FACT
ORDER BY f.TIPUS_SERIE, f.ANY_FACT;
