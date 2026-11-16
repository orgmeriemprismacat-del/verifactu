-- Only intra_dev. Before running, back up entitats, entitats_resp and audit.
-- NO changes to legacy entitats / entitats_resp columns.
-- Migrations must be applied and tested manually before writer opt-in.
USE intra_dev;
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('entitats','entitats_resp');
SELECT CIF, COUNT(*) AS duplicats FROM entitats WHERE CIF IS NOT NULL AND CIF<>''
 GROUP BY CIF HAVING COUNT(*)>1;
SELECT ID_RESP, COUNT(*) AS responsables_actius
 FROM entitats_resp WHERE DATAI<=CURRENT_TIMESTAMP
   AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)
 GROUP BY ID_RESP HAVING COUNT(*)>1;
-- Do not enable the writer if either report has unexpected rows or if the
-- existing tables are not both InnoDB. Creation below is additive only.
CREATE TABLE IF NOT EXISTS intra_manual_invoice_entity_fiscal (
  ID_ENTITAT INT NOT NULL PRIMARY KEY,
  PROVINCIA VARCHAR(100) NOT NULL,
  PAIS CHAR(2) NOT NULL,
  IDENT_TIPUS VARCHAR(4) NOT NULL,
  IDENT_PAIS CHAR(2) NULL,
  MODIFICAT_A_UTC DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
      ON UPDATE CURRENT_TIMESTAMP(6),
  CONSTRAINT ck_manual_invoice_entity_country CHECK (PAIS REGEXP '^[A-Z]{2}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS intra_manual_invoice_entity_audit (
  COMMAND_ID CHAR(36) NOT NULL PRIMARY KEY,
  OPERATION VARCHAR(8) NOT NULL,
  ENTITY_ID INT NOT NULL,
  INPUT_SHA256 CHAR(64) NOT NULL,
  PREVIOUS_SHA256 CHAR(64) NULL,
  RESULT_SHA256 CHAR(64) NOT NULL,
  ACTOR_ID VARCHAR(120) NOT NULL,
  CREATED_UTC DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  KEY idx_mi_audit_entity (ENTITY_ID, CREATED_UTC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE 'intra_manual_invoice_entity_%';
-- Use restricted writer credentials only on these four tables.
-- Required after DDL: INTRA_MANUAL_ENTITY_WRITE_DSN/USER/PASSWORD and
-- explicit INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED=1 in private runtime.
