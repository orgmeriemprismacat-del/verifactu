-- Instal·lació separada i explícita, només al servidor DEV corresponent.
CREATE TABLE gestio_dev.prisma_migration_v3 (
 job_key CHAR(64) CHARACTER SET ascii PRIMARY KEY,
 body_hash CHAR(64) CHARACTER SET ascii NOT NULL,
 plan_hash CHAR(64) CHARACTER SET ascii NOT NULL,
 job_type VARCHAR(24) NOT NULL,
 evidence CHAR(64) CHARACTER SET ascii NULL UNIQUE,
 committed_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
) ENGINE=InnoDB;
