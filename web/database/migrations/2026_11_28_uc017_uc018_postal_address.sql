-- #2063: candidate migration. Select and verify web_dev/web_pre/gestio before executing.
-- Apply once per database, after backup and checking the read-only preflight.
-- MySQL ALTER TABLE implicitly commits. No historic country is inferred.
-- Keep Spanish population catalog unchanged. Do not apply to SIF fiscal tables.
ALTER TABLE regal
    MODIFY COLUMN CPC VARCHAR(50) NOT NULL,
    MODIFY COLUMN POBLEC VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    ADD COLUMN PAIS_DOMICILI CHAR(2) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL;

ALTER TABLE inscripcions
    MODIFY COLUMN Codi_Postal VARCHAR(50) DEFAULT NULL,
    MODIFY COLUMN Poblacio VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    ADD COLUMN PAIS_DOMICILI CHAR(2) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL;
