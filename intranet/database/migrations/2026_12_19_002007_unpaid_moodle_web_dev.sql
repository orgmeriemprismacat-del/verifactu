-- Candidate only, WEB DEV. Do not infer communication receipts for old COMPLETE rows.
ALTER TABLE web_dev.intra_course_change_2007
    MODIFY COLUMN phase ENUM('PAY_PENDING','MOODLE_PENDING','COMPLETE','PAID_PREPARED','PAID_PAY_BLOCKED',
        'PAID_DESTINATION_STAGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED','UNPAID_MOODLE_ACKNOWLEDGED') NOT NULL,
    ADD COLUMN unpaid_moodle JSON NULL,
    ADD COLUMN unpaid_notice_context JSON NULL,
    ADD COLUMN unpaid_notice_ack JSON NULL;
