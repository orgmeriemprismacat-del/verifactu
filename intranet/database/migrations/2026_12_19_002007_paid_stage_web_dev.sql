-- Candidate only, WEB DEV. Never backfill evidence for historical rows.
-- Stage proof stores only non-PII scope/hash and a reference to the independent fence.
ALTER TABLE web_dev.intra_course_change_2007 ADD COLUMN paid_stage JSON NULL;
