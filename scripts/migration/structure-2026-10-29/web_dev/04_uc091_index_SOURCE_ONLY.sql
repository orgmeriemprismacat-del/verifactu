-- WEB · índex de cerca de trams GRUP
-- SOURCE_ONLY: DDL canònic per revisar; NO importar aquest fitxer directament.
-- Aplicació: additive_schema_runner.py amb pla físic revisat.
-- L'executor conserva objectes equivalents i atura parcials/divergents.
-- Cap dades, seed, recompte IDPAG ni escriptura al ledger.

-- operation: alter:uc091_group_tier_lookup
-- source: web/database/migrations/2026_10_24_uc091_group_tier_lookup_index.sql
-- source_sha256: b121475f979880e41ad5ec6902a4ca0d17da3c215076f5218812405e66ba5e0b
ALTER TABLE descomptes_grup
  ADD INDEX ix_uc091_group_tier_lookup
  (ID_PREU, NUM_ALUMN_MIN, NUM_ALUMN_MAX, DATAI, DATAF);
