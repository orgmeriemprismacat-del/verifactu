-- PrisMa UC020b / UC116: preflight read-only WEB-DEV (MySQL 8).
-- Executar des de phpMyAdmin seleccionant web_dev. No modifica cap dada.
-- Si una taula falta, aplicar migracions ADDITIVES després de revisió.
SELECT DATABASE() AS schema_checked, VERSION() AS mysql_version;
SELECT TABLE_NAME,ENGINE,TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME IN (
   'inscripcions','uc020b_pending_enrollment_request',
   'uc020b_web_projection_receipt','uc107_enrollment_receipt',
   'discount_documentary_projection','discount_documentary_acceptance')
ORDER BY TABLE_NAME;
SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE,IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE()
AND (
  (TABLE_NAME='inscripcions' AND COLUMN_NAME IN
    ('ID','IDPAG','TIPUS_DESC','VALID_DESC','PAGAMENT','GENERAT','FACTURA_RELACIONADA',
     'DNI','CURS','ANY','MES','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'))
  OR
  (TABLE_NAME='uc020b_pending_enrollment_request' AND COLUMN_NAME IN
    ('REQUEST_HASH','ACADEMIC_KEY','ID_INSC','QUOTE_FINGERPRINT','DISCOUNT_TYPE',
     'GROSS_AMOUNT','NET_AMOUNT','CREATED_AT'))
  OR (TABLE_NAME='uc020b_web_projection_receipt' AND COLUMN_NAME IN
    ('ID_INSC','UUID_VALIDATION','UUID_OPERATION','REQUEST_ID','DECISION_CODE','RECEIPT_SHA256'))
)
ORDER BY TABLE_NAME,COLUMN_NAME;
SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns_indexed
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME IN ('inscripcions','uc020b_pending_enrollment_request','uc020b_web_projection_receipt')
GROUP BY TABLE_NAME,INDEX_NAME,NON_UNIQUE
ORDER BY TABLE_NAME,INDEX_NAME;
-- Inscripcions amb IDPAG antic o inconsistències: només comptar, no exposar dades personals.
-- Executar només si inscripcions existeix i s'ha comprovat l'esquema.
-- SELECT COUNT(*) AS pending_documentary_missing_idpag
-- FROM inscripcions WHERE TIPUS_DESC IN (5,6,7,8) AND (IDPAG IS NULL OR IDPAG=0);
-- Repetir amb un conjunt de dades sintètiques per provar idempotència i locks.
