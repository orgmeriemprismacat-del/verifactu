-- UC-111 A111-03: additive indexes for the fail-closed outbox membership check.
-- Do not mutate the immutable 000038 or 000039 migration files.
-- No student, recipient or SMTP data is recorded here.
ALTER TABLE novice_secretary_decision_journal
    ADD INDEX idx_uc111_journal_student_notice (STUDENT_UUID_NOTIFICATION),
    ADD INDEX idx_uc111_journal_secretary_notice (SECRETARY_UUID_NOTIFICATION);
