-- UC017 / #2137 / #2138. Read-only WEB preflight; no PII output, no writes.
SELECT DATABASE() AS selected_schema;
SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal';
SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, EXTRA
FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='regal'
AND COLUMN_NAME IN ('NOMC','NIFC','MAILC','ADRECAC','CPC','POBLEC','PAIS_DOMICILI','TIPUS_DOCUMENT_COMPRADOR','PAIS_EMISSOR_DOCUMENT_COMPRADOR','DADES_FISCALS_COMPRADOR','FACT_REL');
-- Run only after prior postal/document migrations are confirmed.
SELECT COUNT(*) AS gifts,
SUM(PAIS_DOMICILI IS NULL OR PAIS_DOMICILI='') AS unknown_country,
SUM(TIPUS_DOCUMENT_COMPRADOR IS NULL OR PAIS_EMISSOR_DOCUMENT_COMPRADOR IS NULL) AS unknown_document_type
FROM regal;
-- After metadata migration: verify nullable JSON column, no automatic backfill.
-- Review aggregate counts only; historical records remain unchanged.
