-- WEB DEV only. Apply after 2026_12_12_002007_course_change_web_dev.sql.
-- Paid preparation reserves an identity but does not publish an enrollment.
ALTER TABLE web_dev.intra_course_change_2007
    MODIFY COLUMN phase ENUM('PAY_PENDING','MOODLE_PENDING','COMPLETE','PAID_PREPARED','PAID_PAY_BLOCKED','PAID_DESTINATION_STAGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED') NOT NULL,
    ADD COLUMN paid_preparation JSON NULL,
    ADD COLUMN paid_academic JSON NULL,
    ADD COLUMN paid_moodle JSON NULL;
