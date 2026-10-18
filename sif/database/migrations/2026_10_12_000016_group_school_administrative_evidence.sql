-- Additive evidence for the authenticated administrative connector.
-- Existing rows retain NULL: never invent an old administrative statement.
ALTER TABLE group_school_payer_assumption
    ADD COLUMN ADMINISTRATIVE_DECISION_JSON JSON NULL;
