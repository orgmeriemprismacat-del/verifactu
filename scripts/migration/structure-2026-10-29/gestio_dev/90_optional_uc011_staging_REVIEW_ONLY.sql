-- OPTIONAL UC011 OWNER REVIEW ONLY; excluded from required application.
-- IF NOT EXISTS does not validate an existing physical table.
-- Source: gestio/database/migrations/2026_10_11_legacy_facts_rels_snapshot_dev_only.sql
CREATE TABLE IF NOT EXISTS `legacy_facts_rels_snapshot` (
  `ID` INT NOT NULL,
  `FACTURA_RELACIONADA` INT NOT NULL,
  `TIPUS` VARCHAR(1) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT 'A',
  `ANY` INT NOT NULL,
  `ORDRE` INT NOT NULL,
  `ENTITAT` VARCHAR(5) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Asso',
  `FORMA_PAGAMENT` VARCHAR(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `OBS` TEXT COLLATE utf8mb4_unicode_ci NOT NULL,
  `ESTAT` VARCHAR(12) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'no_generada',
  `E_FACT` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`ID`),
  KEY `idx_legacy_facts_rels_document` (`ENTITAT`, `TIPUS`, `ANY`, `ORDRE`),
  KEY `idx_legacy_facts_rels_group` (`FACTURA_RELACIONADA`),
  KEY `idx_legacy_facts_rels_status` (`ESTAT`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Copia temporal històrica de facts_rels de WEB PROD, només per proves DEV';
