-- WEB_DEV ADDITIVE PHASE FROM CANONICAL SOURCE; NOT AUTO-RUN.
-- Original web/database/migrations/2026_10_24_uc091_group_tier_lookup_index.sql (Git blob 5c374f17ae68dc37f850e5ac72ede901d8cada77).
-- This file is intentionally review-only: check triggers/index and MySQL8 grants first.
USE `web_dev`;

-- UC-091 / UC-118: CANDIDATE PHYSICAL INDEX, NOT APPLIED OR APPROVED FOR DEPLOYMENT.
-- Requires explicit DBA review of information_schema.STATISTICS, engines,
-- existing indexes and real EXPLAIN plans before applying to WEB DEV/TEST/PRE.
-- Do NOT execute alongside uncoordinated tariff-admin writers.
-- The index alone does NOT prove phantom-free pricing; validate two-session
-- REPEATABLE READ + FOR SHARE/UPDATE tests against the real MySQL 8 server.
-- If an equivalent ID_PREU-leading index already exists, avoid a duplicate.

ALTER TABLE descomptes_grup
  ADD INDEX ix_uc091_group_tier_lookup
  (ID_PREU, NUM_ALUMN_MIN, NUM_ALUMN_MAX, DATAI, DATAF);

-- Rollback, only if index was introduced by this migration and no owner uses it:
-- ALTER TABLE descomptes_grup DROP INDEX ix_uc091_group_tier_lookup;
