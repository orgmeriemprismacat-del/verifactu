-- UC-074: indexed functional approval lookup.
-- sif_audit_event.REQUEST_ID is NOT unique (general-purpose append-only audit),
-- and the approval writer serializes a functional request using MySQL GET_LOCK.
-- Keep lookup efficient without imposing a false uniqueness constraint on
-- unrelated audit actions or multiple PREVIEW/CONFIRM events.
ALTER TABLE sif_audit_event
    ADD INDEX idx_sif_audit_uc074_lookup (ACTION, REQUEST_ID, ID);
