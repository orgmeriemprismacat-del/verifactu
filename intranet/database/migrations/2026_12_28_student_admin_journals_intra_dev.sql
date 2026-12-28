-- DEC-INTRA-STUDENT-JOURNAL-OWNER-2026-12-28-01. DEV only; do not execute automatically.
-- New installations: use this file instead of the three superseded WEB audit/terms DDL.
-- Preserve old rows and encrypted formats by copying them before releasing code.
CREATE TABLE IF NOT EXISTS intra_dev.intra_student_edit_audit (
 audit_kind ENUM('GENERAL_V1','MODAL_V1','PAYMENT_NOTE_V1') NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor VARCHAR(255) NOT NULL,
 enrollment_id BIGINT NOT NULL,
 scope ENUM('general','enrollment','payment') NOT NULL,
 fields_json JSON NOT NULL,
 nonce_hex CHAR(48) CHARACTER SET ascii COLLATE ascii_bin NULL,
 encrypted_change MEDIUMTEXT CHARACTER SET ascii COLLATE ascii_bin NULL,
 change_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 outcome ENUM('UNKNOWN','APPLIED','CONFLICT') NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 finished_at TIMESTAMP NULL,
 PRIMARY KEY (audit_kind,request_key),
 INDEX student_edit_history (enrollment_id,created_at,request_key),
 INDEX student_edit_unresolved (enrollment_id,outcome,created_at,request_key),
 CHECK ((audit_kind='PAYMENT_NOTE_V1' AND scope='payment' AND change_digest IS NOT NULL AND nonce_hex IS NULL AND encrypted_change IS NULL)
     OR (audit_kind<>'PAYMENT_NOTE_V1' AND change_digest IS NULL AND nonce_hex IS NOT NULL AND encrypted_change IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS intra_dev.intra_course_terms (
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 digest CHAR(64) CHARACTER SET ascii NOT NULL,
 actor VARCHAR(255) NOT NULL, enrollment_id BIGINT NOT NULL, idpag BIGINT NOT NULL,
 command_json JSON NOT NULL, result_json JSON NOT NULL,
 mail_digest CHAR(64) CHARACTER SET ascii NULL UNIQUE,
 mail_state ENUM('NONE','PENDING','REVIEW','SENT') NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX terms_history (enrollment_id,idpag,created_at,request_key),
 INDEX pending_mail (mail_state,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
