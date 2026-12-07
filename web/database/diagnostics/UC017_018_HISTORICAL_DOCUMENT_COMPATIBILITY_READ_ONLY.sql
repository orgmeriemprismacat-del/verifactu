-- UC017/018 #2062: read-only aggregate historical document compatibility.
-- Run AFTER the separate schema preflight and authorized additive migrations.
-- Both document metadata columns must exist on each table. No backfill.
-- Run on the selected WEB TEST/PRE schema; no individual identifiers exported.
-- Snapshot before cutover, compare against a controlled postcutover snapshot.
SELECT DATABASE() AS selected_database;
SELECT 'regal' AS source_table, COUNT(*) AS total_rows,
 COALESCE(SUM(TIPUS_DOCUMENT_COMPRADOR IS NULL AND PAIS_EMISSOR_DOCUMENT_COMPRADOR IS NULL),0) AS legacy_unknown,
 COALESCE(SUM((TIPUS_DOCUMENT_COMPRADOR IS NULL) <> (PAIS_EMISSOR_DOCUMENT_COMPRADOR IS NULL)),0) AS partial_metadata,
 COALESCE(SUM(TIPUS_DOCUMENT_COMPRADOR IS NOT NULL AND PAIS_EMISSOR_DOCUMENT_COMPRADOR IS NOT NULL
  AND (BINARY TIPUS_DOCUMENT_COMPRADOR NOT IN ('DNI','NIE','PASSAPORT','DOC_ID_ESTRANGER','ALTRE_ACREDITATIU')
       OR PAIS_EMISSOR_DOCUMENT_COMPRADOR NOT REGEXP '^[A-Za-z]{2}$'
       OR BINARY PAIS_EMISSOR_DOCUMENT_COMPRADOR <> BINARY UPPER(PAIS_EMISSOR_DOCUMENT_COMPRADOR)
       OR (TIPUS_DOCUMENT_COMPRADOR IN ('DNI','NIE') AND BINARY PAIS_EMISSOR_DOCUMENT_COMPRADOR <> 'ES'))),0) AS suspect_typed_metadata,
 COALESCE(SUM(TIPUS_DOCUMENT_COMPRADOR IS NULL AND PAIS_EMISSOR_DOCUMENT_COMPRADOR IS NULL
  AND (NIFC IS NULL OR CHAR_LENGTH(TRIM(NIFC)) = 0 OR CHAR_LENGTH(TRIM(NIFC)) > 30
       OR NIFC REGEXP '[^ -~]')),0) AS legacy_replay_input_review,
 COALESCE(SUM(TIPUS_DOCUMENT_COMPRADOR IS NULL AND PAIS_EMISSOR_DOCUMENT_COMPRADOR IS NULL
  AND (NIFC IS NULL OR CHAR_LENGTH(TRIM(NIFC)) NOT BETWEEN 3 AND 30
       OR TRIM(NIFC) NOT REGEXP '^[A-Za-z0-9][A-Za-z0-9 ./-]*[A-Za-z0-9]$')),0) AS legacy_payer_format_review
FROM regal;
-- Linked redemptions only; EXISTS avoids multiplying enrollment rows.
-- Not a complete historical gift entitlement reconciliation.
SELECT 'inscripcions_linked_by_regal_USAT' AS source_table, COUNT(*) AS total_rows,
 COALESCE(SUM(TIPUS_DOCUMENT IS NULL AND PAIS_EMISSOR_DOCUMENT IS NULL),0) AS legacy_unknown,
 COALESCE(SUM((TIPUS_DOCUMENT IS NULL) <> (PAIS_EMISSOR_DOCUMENT IS NULL)),0) AS partial_metadata,
 COALESCE(SUM(TIPUS_DOCUMENT IS NOT NULL AND PAIS_EMISSOR_DOCUMENT IS NOT NULL
  AND (BINARY TIPUS_DOCUMENT NOT IN ('DNI','NIE','PASSAPORT','DOC_ID_ESTRANGER','ALTRE_ACREDITATIU')
       OR PAIS_EMISSOR_DOCUMENT NOT REGEXP '^[A-Za-z]{2}$'
       OR BINARY PAIS_EMISSOR_DOCUMENT <> BINARY UPPER(PAIS_EMISSOR_DOCUMENT)
       OR (TIPUS_DOCUMENT IN ('DNI','NIE') AND BINARY PAIS_EMISSOR_DOCUMENT <> 'ES'))),0) AS suspect_typed_metadata,
 COALESCE(SUM(TIPUS_DOCUMENT IS NULL AND PAIS_EMISSOR_DOCUMENT IS NULL
  AND (DNI IS NULL OR CHAR_LENGTH(TRIM(DNI)) = 0 OR CHAR_LENGTH(TRIM(DNI)) > 30
       OR DNI REGEXP '[^ -~]')),0) AS legacy_replay_input_review
FROM inscripcions i WHERE EXISTS (SELECT 1 FROM regal r WHERE r.USAT=i.ID);
-- Counts are screening indicators, not full PHP/ISO/checksum validation.
-- Unknown NULL/NULL is valid historical state; partial/invalid fields need
-- authorized investigation, never guessed issuer or automatic reclassification.
-- No INSERT, UPDATE, DELETE, DDL, fiscal change or entitlement recovery.
