-- PrisMa UC020b/UC116: preflight read-only PAY-DEV (MySQL 8).
-- Executar des de phpMyAdmin seleccionant sif_dev. No modifica cap dada.
SELECT DATABASE() AS schema_checked, VERSION() AS mysql_version;
SELECT TABLE_NAME,ENGINE,TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME IN (
  'commercial_operation','commercial_operation_party','discount_validation',
  'discount_evidence','discount_evidence_access_grant','discount_evidence_work',
  'uc020b_operation_request_grant','internal_api_request')
ORDER BY TABLE_NAME;
SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE,IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND (
  (TABLE_NAME='commercial_operation' AND COLUMN_NAME IN
   ('UUID_OPERATION','IDEMPOTENCY_KEY','SOURCE_TYPE','SOURCE_ID','SOURCE_CHANNEL',
    'PRICE_SNAPSHOT_JSON','STATUS','NET_AMOUNT','UUID_PAYMENT','UUID_FACTURA','UUID_INTENT'))
 OR (TABLE_NAME='discount_validation' AND COLUMN_NAME IN
   ('UUID_VALIDATION','UUID_OPERATION','SUBJECT_PARTY_KEY','DISCOUNT_TYPE',
    'STATUS','IDEMPOTENCY_KEY','RULE_SNAPSHOT_JSON','VALIDATED_AT'))
 OR (TABLE_NAME='discount_evidence_access_grant' AND COLUMN_NAME IN
   ('UUID_VALIDATION','ACTOR_ID','ACTION_CODE','GRANTED_BY','EXPIRES_AT','REVOKED_AT'))
 OR (TABLE_NAME='discount_evidence' AND COLUMN_NAME IN
   ('UUID_EVIDENCE','UUID_VALIDATION','STORAGE_STATUS','CONTENT_HASH',
    'DELETE_AFTER','DELETED_AT','RETENTION_POLICY_CODE'))
 OR (TABLE_NAME='uc020b_operation_request_grant' AND COLUMN_NAME IN
   ('UUID_OPERATION','SUBJECT_PARTY_KEY','ACTOR_ID','ACTION_CODE','EXPIRES_AT','REVOKED_AT'))
)
ORDER BY TABLE_NAME,COLUMN_NAME;
SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns_indexed
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE()
AND TABLE_NAME IN ('commercial_operation','discount_validation',
 'discount_evidence','discount_evidence_access_grant','uc020b_operation_request_grant')
GROUP BY TABLE_NAME,INDEX_NAME,NON_UNIQUE
ORDER BY TABLE_NAME,INDEX_NAME;
-- No usar aquí claus HMAC ni carregar documents reals. Confirma en un segon
-- preflight manual l'arrel privada fora de public i l'execució del worker de purga.
