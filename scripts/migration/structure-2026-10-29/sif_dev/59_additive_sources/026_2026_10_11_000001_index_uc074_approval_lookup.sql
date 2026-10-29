-- SOURCE ONLY: structure review, NOT an execution entrypoint.
-- Do not import this file into a database or mark its ledger manually.
-- Canonical runner integration and file-level preflight remain required.
-- Canonical source: sif/database/migrations/2026_10_11_000001_index_uc074_approval_lookup.sql
-- Canonical SHA256: 0b113aa68d5f83bc794ee74c37d13220f296072fc966fb4ebd0404aa1e344512
-- Review group: 59_additive_sources

-- UC-074: indexed functional approval lookup.
-- sif_audit_event.REQUEST_ID is NOT unique (general-purpose append-only audit),
-- and the approval writer serializes a functional request using MySQL GET_LOCK.
-- Keep lookup efficient without imposing a false uniqueness constraint on
-- unrelated audit actions or multiple PREVIEW/CONFIRM events.
ALTER TABLE sif_audit_event
    ADD INDEX idx_sif_audit_uc074_lookup (ACTION, REQUEST_ID, ID);
