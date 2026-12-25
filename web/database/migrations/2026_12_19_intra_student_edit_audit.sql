-- DEV: deploy before routing personal/academic edits through the audit.
-- Original WEB values never stored in clear text in the journal.
CREATE TABLE intra_student_edit_audit (
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 actor VARCHAR(255) NOT NULL,
 enrollment_id BIGINT NOT NULL,
 scope ENUM('general','enrollment','payment') NOT NULL,
 fields_json JSON NOT NULL,
 nonce_hex CHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 encrypted_change MEDIUMTEXT CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 outcome ENUM('UNKNOWN','APPLIED','CONFLICT') NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 finished_at TIMESTAMP NULL,
 INDEX student_edit_history (enrollment_id,created_at,request_key),
 INDEX student_edit_unresolved (outcome,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
