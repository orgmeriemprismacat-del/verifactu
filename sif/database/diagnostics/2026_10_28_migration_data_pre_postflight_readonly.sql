-- 28/10/2026 · SIF historical/current facts reconciliation. SELECT-ONLY.
-- Run AFTER schema-preflight confirms all referenced tables exist. Export only
-- aggregates/technical keys, privately. Re-run unchanged as POSTFLIGHT.
-- No inferred issuance, AEAT record, CHARGE/REFUND, balance or VERIFIED state.

SELECT DATABASE() AS selected_schema,
       CASE WHEN DATABASE()='sif_dev' THEN 'EXPECTED_DEV'
            ELSE 'STOP_WRONG_DATABASE' END AS environment_gate;

-- The actual ledger is authoritative; compare filename + SHA256 offline with
-- main manifest. The 13/10 ledger was 58 rows, NOT today's expected count.
SELECT MIGRATION_FILE, SHA256, APPLIED_AT
FROM sif_schema_migration ORDER BY MIGRATION_FILE;
SELECT COUNT(*) AS applied_migrations FROM sif_schema_migration;

-- HISTORICAL and NO_VERIFACTU must be paired, never silently normalized.
SELECT ESTAT_FACTURA, ESTAT_AEAT, SOURCE_CHANNEL,
       COUNT(*) AS invoice_count, COALESCE(SUM(TOTAL),0) AS total_amount
FROM factura
GROUP BY ESTAT_FACTURA, ESTAT_AEAT, SOURCE_CHANNEL
ORDER BY ESTAT_FACTURA, ESTAT_AEAT, SOURCE_CHANNEL;
SELECT COUNT(*) AS historical_classification_conflicts
FROM factura
WHERE (ESTAT_FACTURA='HISTORICAL' AND ESTAT_AEAT<>'NO_VERIFACTU')
   OR (ESTAT_AEAT='NO_VERIFACTU' AND ESTAT_FACTURA<>'HISTORICAL');
SELECT COUNT(*) AS historical_invoices_with_fiscal_records
FROM factura AS f
WHERE f.ESTAT_FACTURA='HISTORICAL'
  AND (EXISTS (SELECT 1 FROM factura_registres AS r
               WHERE r.UUID_FACTURA=f.UUID_FACTURA)
       OR EXISTS (SELECT 1 FROM fiscal_queue AS q
                  WHERE q.UUID_FACTURA=f.UUID_FACTURA));

-- Never equate electronic invoicing E_FACT with before-payment issuance.
SELECT E_FACT, EMESA_ABANS_COBRAMENT, COUNT(*) AS count_rows
FROM factura GROUP BY E_FACT, EMESA_ABANS_COBRAMENT;

-- Material invoice identity: each historical source -> exactly one UUID,
-- one UUID -> one historical source; an extra identical row also needs review.
SELECT SOURCE_ID, COUNT(*) AS source_rows,
       COUNT(DISTINCT UUID_FACTURA) AS invoice_uuids
FROM fact_rels
WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES'
GROUP BY SOURCE_ID
HAVING SOURCE_ID IS NULL OR SOURCE_ID <= 0
    OR COUNT(*) <> 1 OR COUNT(DISTINCT UUID_FACTURA) <> 1;
SELECT UUID_FACTURA, COUNT(DISTINCT SOURCE_ID) AS legacy_ids
FROM fact_rels WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES'
GROUP BY UUID_FACTURA HAVING COUNT(DISTINCT SOURCE_ID) <> 1;
SELECT SOURCE_TYPE, RELATION_TYPE, COUNT(*) AS rows_count
FROM fact_rels
WHERE UPPER(TRIM(SOURCE_TYPE))='HISTORIC_WEB_FACTURES'
GROUP BY SOURCE_TYPE, RELATION_TYPE;
SELECT COUNT(*) AS unclaimed_historical_relation_rows
FROM fact_rels AS fr
WHERE fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
  AND NOT EXISTS (
    SELECT 1 FROM historical_invoice_legacy_coverage AS c
    WHERE c.SOURCE_TYPE=fr.SOURCE_TYPE
      AND c.SOURCE_ID=fr.SOURCE_ID
      AND c.UUID_FACTURA=fr.UUID_FACTURA
  );
SELECT COUNT(*) AS invalid_existing_claims
FROM historical_invoice_legacy_coverage AS c
LEFT JOIN factura AS f ON f.UUID_FACTURA=c.UUID_FACTURA
WHERE c.SOURCE_TYPE<>'HISTORIC_WEB_FACTURES'
   OR f.UUID_FACTURA IS NULL
   OR f.ESTAT_FACTURA<>'HISTORICAL'
   OR f.ESTAT_AEAT<>'NO_VERIFACTU'
   OR f.SOURCE_CHANNEL<>'MIGRACIO'
   OR f.IDEMPOTENCY_KEY<>c.IDEMPOTENCY_KEY
   OR NOT EXISTS (
     SELECT 1 FROM fact_rels AS fr
     WHERE fr.SOURCE_TYPE=c.SOURCE_TYPE AND fr.SOURCE_ID=c.SOURCE_ID
       AND fr.UUID_FACTURA=c.UUID_FACTURA
       AND fr.RELATION_TYPE='HISTORIC_LINK'
   );

-- Referential integrity after a partial DDL/import and disabled FKs.
SELECT COUNT(*) AS orphan_invoice_lines
FROM factura_linia AS l
LEFT JOIN factura AS f ON f.UUID_FACTURA=l.UUID_FACTURA
WHERE f.UUID_FACTURA IS NULL;
SELECT COUNT(*) AS orphan_invoice_relations
FROM fact_rels AS r
LEFT JOIN factura AS f ON f.UUID_FACTURA=r.UUID_FACTURA
WHERE f.UUID_FACTURA IS NULL;
SELECT COUNT(*) AS orphan_allocations
FROM payment_allocation AS a
LEFT JOIN payment_transaction AS p ON p.UUID_PAYMENT=a.UUID_PAYMENT
LEFT JOIN factura AS f ON f.UUID_FACTURA=a.UUID_FACTURA
WHERE p.UUID_PAYMENT IS NULL OR f.UUID_FACTURA IS NULL;
SELECT COUNT(*) AS orphan_rectification_links
FROM factura_rectificacio AS r
LEFT JOIN factura AS original ON original.UUID_FACTURA=r.UUID_FACTURA_RECTIFICADA
LEFT JOIN factura AS corrective ON corrective.UUID_FACTURA=r.UUID_FACTURA_RECTIFICATIVA
WHERE original.UUID_FACTURA IS NULL OR corrective.UUID_FACTURA IS NULL;

-- Invoice header/line and payment/allocation DECIMAL comparisons produce
-- REVIEW candidates, not automatic accounting corrections. Multi-allocation,
-- refunds and balances must be interpreted using their source provenance.
SELECT f.UUID_FACTURA, f.TOTAL AS header_total,
       COALESCE(SUM(l.TOTAL),0) AS lines_total
FROM factura AS f LEFT JOIN factura_linia AS l
  ON l.UUID_FACTURA=f.UUID_FACTURA
GROUP BY f.UUID_FACTURA,f.TOTAL
HAVING ABS(f.TOTAL-COALESCE(SUM(l.TOTAL),0)) >= 0.01;
SELECT p.UUID_PAYMENT,p.TIPUS_MOVIMENT,p.ESTAT,p.IMPORT,
       COALESCE(SUM(a.IMPORT_ASSIGNAT),0) AS allocated_amount
FROM payment_transaction AS p
LEFT JOIN payment_allocation AS a ON a.UUID_PAYMENT=p.UUID_PAYMENT
GROUP BY p.UUID_PAYMENT,p.TIPUS_MOVIMENT,p.ESTAT,p.IMPORT
HAVING ABS(p.IMPORT-COALESCE(SUM(a.IMPORT_ASSIGNAT),0)) >= 0.01;

-- Real provenance, not a declared WEB forma_pagament.
SELECT TIPUS_MOVIMENT,METODE,SOURCE_CHANNEL,ESTAT,
       COUNT(*) AS transactions_count,
       COALESCE(SUM(IMPORT),0) AS transaction_amount
FROM payment_transaction
GROUP BY TIPUS_MOVIMENT,METODE,SOURCE_CHANNEL,ESTAT;
SELECT STATUS,COUNT(*) AS outbox_rows
FROM web_invoice_relation_outbox GROUP BY STATUS;
SELECT COUNT(*) AS historical_invoice_documents
FROM factura_documents AS d JOIN factura AS f
 ON f.UUID_FACTURA=d.UUID_FACTURA
WHERE f.ESTAT_FACTURA='HISTORICAL';
SELECT COUNT(*) AS historical_invoices_without_documents
FROM factura AS f WHERE f.ESTAT_FACTURA='HISTORICAL'
 AND NOT EXISTS (SELECT 1 FROM factura_documents AS d
  WHERE d.UUID_FACTURA=f.UUID_FACTURA);
-- Documents absent is an evidence gap, not permission to synthesize PDFs.
