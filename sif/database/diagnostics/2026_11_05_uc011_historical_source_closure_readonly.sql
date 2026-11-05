-- Executar sobre la còpia SIF seleccionada. Només SELECT; compatible phpMyAdmin.
-- Aquests recomptes no substitueixen la comparació privada del conjunt exacte
-- d'IDs d'origen ni la verificació material dels documents nous. No són PASS.

SELECT DATABASE() AS selected_schema, VERSION() AS server_version;

SELECT COUNT(*) AS claims, COUNT(DISTINCT SOURCE_ID) AS source_ids,
       COUNT(DISTINCT UUID_FACTURA) AS invoice_uuids
FROM historical_invoice_legacy_coverage
WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES';

SELECT SOURCE_ID, COUNT(*) AS claim_count
FROM historical_invoice_legacy_coverage
WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES'
GROUP BY SOURCE_ID HAVING COUNT(*)<>1;

SELECT UUID_FACTURA, COUNT(*) AS source_claim_count
FROM historical_invoice_legacy_coverage
WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES'
GROUP BY UUID_FACTURA HAVING COUNT(*)<>1;

SELECT COUNT(*) AS orphan_claims
FROM historical_invoice_legacy_coverage c
LEFT JOIN factura f ON f.UUID_FACTURA=c.UUID_FACTURA
WHERE c.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND f.UUID_FACTURA IS NULL;

SELECT COUNT(*) AS divergent_claim_idempotency
FROM historical_invoice_legacy_coverage c JOIN factura f ON f.UUID_FACTURA=c.UUID_FACTURA
WHERE c.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
  AND NOT (c.IDEMPOTENCY_KEY <=> f.IDEMPOTENCY_KEY);

SELECT COUNT(*) AS divergent_historical_provenance
FROM historical_invoice_legacy_coverage c JOIN factura f ON f.UUID_FACTURA=c.UUID_FACTURA
WHERE c.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
  AND (f.ESTAT_FACTURA<>'HISTORICAL' OR f.ESTAT_AEAT<>'NO_VERIFACTU' OR f.SOURCE_CHANNEL<>'MIGRACIO');

SELECT c.SOURCE_ID, COUNT(r.ID) AS exact_source_relations
FROM historical_invoice_legacy_coverage c
LEFT JOIN fact_rels r ON r.UUID_FACTURA=c.UUID_FACTURA
 AND r.SOURCE_TYPE=c.SOURCE_TYPE AND r.SOURCE_ID=c.SOURCE_ID AND r.RELATION_TYPE='HISTORIC_LINK'
WHERE c.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
GROUP BY c.SOURCE_ID HAVING COUNT(r.ID)<>1;

SELECT COUNT(*) AS historical_alias_without_claim
FROM fact_rels r LEFT JOIN historical_invoice_legacy_coverage c
 ON c.SOURCE_TYPE=r.SOURCE_TYPE AND c.SOURCE_ID=r.SOURCE_ID AND c.UUID_FACTURA=r.UUID_FACTURA
WHERE r.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND c.ID IS NULL;

SELECT COUNT(*) AS orphan_lines FROM factura_linia l
LEFT JOIN factura f ON f.UUID_FACTURA=l.UUID_FACTURA WHERE f.UUID_FACTURA IS NULL;

SELECT COUNT(*) AS orphan_relations FROM fact_rels r
LEFT JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA WHERE f.UUID_FACTURA IS NULL;

SELECT COUNT(*) AS orphan_raw_rectification_edges FROM factura_rectificacio r
LEFT JOIN factura child ON child.UUID_FACTURA=r.UUID_FACTURA_RECTIFICATIVA
LEFT JOIN factura parent ON parent.UUID_FACTURA=r.UUID_FACTURA_RECTIFICADA
WHERE child.UUID_FACTURA IS NULL OR parent.UUID_FACTURA IS NULL;

SELECT COUNT(*) AS invalid_historical_material_hashes
FROM historical_invoice_legacy_coverage c JOIN factura f ON f.UUID_FACTURA=c.UUID_FACTURA
WHERE c.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
 AND (f.IDEMPOTENCY_PAYLOAD_HASH IS NULL OR f.IDEMPOTENCY_PAYLOAD_HASH NOT REGEXP '^[0-9a-f]{64}$');

SELECT TIPUS_SERIE,COUNT(*) AS historical_documents
FROM factura WHERE SOURCE_CHANNEL='MIGRACIO' GROUP BY TIPUS_SERIE ORDER BY TIPUS_SERIE;

-- Anotacions additives: les arestes físiques continuen intactes.
SELECT ACTION,COUNT(*) AS technical_audits,COUNT(DISTINCT RESOURCE_ID) AS documents
FROM sif_audit_event WHERE ACTION='CORRECTED_HISTORICAL_LINEAGE' GROUP BY ACTION;

SELECT OPERATION_TYPE,COUNT(*) AS technical_events,COUNT(DISTINCT UUID_FACTURA) AS documents
FROM operational_event WHERE OPERATION_TYPE='CORRECTED_HISTORICAL_LINEAGE' GROUP BY OPERATION_TYPE;

SELECT * FROM fiscal_sequence ORDER BY ID;
SELECT * FROM fiscal_chain_state ORDER BY ID;
