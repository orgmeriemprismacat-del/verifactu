-- Només en una instal·lació futura aprovada. No modifica les taules fiscals.
CREATE TABLE web.prisma_web_origin (
 table_name VARCHAR(64) CHARACTER SET ascii NOT NULL,
 key_hash CHAR(64) CHARACTER SET ascii NOT NULL,
 row_hash CHAR(64) CHARACTER SET ascii NOT NULL,
 batch_hash CHAR(64) CHARACTER SET ascii NOT NULL,
 PRIMARY KEY (table_name,key_hash)
) ENGINE=InnoDB;
CREATE TABLE web.prisma_migration_v3 (
 job_key CHAR(64) CHARACTER SET ascii PRIMARY KEY,
 body_hash CHAR(64) CHARACTER SET ascii NOT NULL,
 plan_hash CHAR(64) CHARACTER SET ascii NOT NULL,
 job_type VARCHAR(24) NOT NULL,
 evidence CHAR(64) CHARACTER SET ascii NULL UNIQUE,
 committed_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
) ENGINE=InnoDB;
CREATE TABLE factures.prisma_migration_v3 (
 job_key CHAR(64) CHARACTER SET ascii PRIMARY KEY,
 body_hash CHAR(64) CHARACTER SET ascii NOT NULL,
 plan_hash CHAR(64) CHARACTER SET ascii NOT NULL,
 job_type VARCHAR(24) NOT NULL,
 evidence CHAR(64) CHARACTER SET ascii NULL UNIQUE,
 committed_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
) ENGINE=InnoDB;
