-- SOURCE_ONLY: aplicar amb prepare_idpag_sequence_schema.py, no amb import directe.
-- Fase separada, amb writers IDPAG aturats, lock de l'assignador i postflight.
-- No canvia LAST_IDPAG, no crea files i no reserva cap ID.
-- source: web/database/migrations/2026_10_29_idpag_sequence_singleton_guard.sql
-- source_sha256: 1700401972377855c1614862c92d3e16f67be947c95ec9a063eaf25a75a6b1e9
ALTER TABLE idpag_sequence
  ADD CONSTRAINT chk_idpag_sequence_singleton CHECK (ID = 1);
