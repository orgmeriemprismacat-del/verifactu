-- Reparació additiva del contracte canònic de 2026_10_14_idpag_sequence.sql.
-- Executar només amb prepare_idpag_sequence_schema.py: comprova l'esquema,
-- l'absència de claus divergents, el singleton i la quiescència dels writers.
-- No inicialitza ni modifica LAST_IDPAG; el high-water és una fase separada.
ALTER TABLE idpag_sequence
  ADD CONSTRAINT chk_idpag_sequence_singleton CHECK (ID = 1);
