-- DEV only. Manual fresh-table alternative to the 25/12 SQL guards.
-- NO trigger, function, procedure, GRANT or business-data change.
-- Inspect web_dev first. Execute only the section for a genuinely absent table;
-- do not rerun ALTER or replace an existing marker/journal. Stop all writers.
-- The old column-based fence must be independently reconciled, not dropped.
-- Requires the existing UC006 journal, InnoDB parents and exact unique edition
-- key, leading inscripcions.IDPAG index and SIF specialist approval table.
-- Set/check DATABASE()='web_dev' before either section; preserve all data.
USE web_dev;

-- Section A: only if intra_cur010_edition_admission does not exist.
CREATE TABLE intra_cur010_edition_admission ENGINE=InnoDB
    AS SELECT `ANY`,MES,CURS FROM curs WHERE 1=0;
ALTER TABLE intra_cur010_edition_admission
    ADD PRIMARY KEY (`ANY`,MES,CURS),
    ADD COLUMN REQUEST_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ADD COLUMN CREATED_AT TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- Section B: only if intra_cur010_specialist_academic does not exist.
CREATE TABLE intra_cur010_specialist_academic (
    enrollment_id INT NOT NULL PRIMARY KEY,
    child_key CHAR(71) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    operation_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    edition_id VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    idpag INT NOT NULL,
    owner ENUM('PACK','GRUP','USOC','REGAL') NOT NULL,
    actor VARCHAR(120) NOT NULL,
    approval_ref CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    decision_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
