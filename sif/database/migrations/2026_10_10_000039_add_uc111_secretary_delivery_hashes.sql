-- UC-111 A111-03: additive evidence for the pre-claim journal gate.
-- This is a NEW migration, not an edit to the already-versioned journal DDL.
-- No email address, DNI/NIF or SMTP body is stored.
ALTER TABLE novice_secretary_decision_journal
    ADD COLUMN STUDENT_RECIPIENT_HASH CHAR(64) NULL,
    ADD COLUMN SECRETARY_RECIPIENT_HASH CHAR(64) NULL;
