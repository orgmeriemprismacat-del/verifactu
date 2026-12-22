-- DEV: additive only. Do not copy, split or rewrite legacy OBSERVACIONS /
-- COMENTARIS: current and historical consumers still parse those bytes.
ALTER TABLE inscripcions ADD COLUMN OBSERVACIONS_HUMANES TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL;
