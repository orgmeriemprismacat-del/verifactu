-- Four-DB incremental snapshot 2026-10-29; GESTIO_DEV staging OPTIONAL.
-- The legacy gestio.facts_rels export contains ZERO INSERT rows; do not manufacture any.
-- Execute only if staging absent and required by UC011; inspect schema first.
-- Canonical file retained at gestio/database/migrations/2026_10_11_legacy_facts_rels_snapshot_dev_only.sql
-- UC-011 / WEB PROD -> GESTIO_DEV : snapshot de la taula antiga facts_rels.
-- Una taula de STAGING només per a tests i conciliacio d'historic.
-- NO es la nova web_dev.fact_rels ni la sif_dev.fact_rels.
-- Executar Nomes a gestio_dev, DESPRES de comprobar els noms i obtenir backup.
-- Idempotent en taula buida. No fa copia de dades ni altera produccio.
-- L'ETL verificara columnes exactes abans de copiar qualsevol fila.
USE `gestio_dev`;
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
