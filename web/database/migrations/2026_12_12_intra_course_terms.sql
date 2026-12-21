CREATE TABLE intra_course_terms (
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

CREATE TABLE intra_payment_note_audit (
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 actor VARCHAR(255) NOT NULL,
 enrollment_id BIGINT NOT NULL,
 fields_json JSON NOT NULL,
 change_digest CHAR(64) CHARACTER SET ascii NOT NULL,
 outcome ENUM('UNKNOWN','APPLIED','CONFLICT') NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 finished_at TIMESTAMP NULL,
 INDEX unresolved (outcome,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
