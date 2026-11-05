-- Guarded conversion of the existing legacy table for transactional backfill.
-- The actual target has widened columns and utf8mb4_0900_ai_ci; preserve them.
-- Use prepare_gestio_estat_engine.py after reviewed metadata/data fingerprints,
-- a backup and confirmed quiescence of all writers. DDL implicitly commits.
-- No data INSERT/UPDATE, no IDs/counters, charset or column changes.
ALTER TABLE estat ENGINE=InnoDB;
