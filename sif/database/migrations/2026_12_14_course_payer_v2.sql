-- Candidate DEV migration. No backfill and no replacement of UC1764.
CREATE TABLE course_payer_v2 (
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 authorization_uuid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 enrollment_id BIGINT NOT NULL, idpag BIGINT NOT NULL,
 actor VARCHAR(255) NOT NULL, digest CHAR(64) CHARACTER SET ascii NOT NULL,
 profile_json JSON NOT NULL, pending_cents BIGINT UNSIGNED NOT NULL,
 debt_cents BIGINT UNSIGNED NULL, mail_json JSON NULL,
 mail_state ENUM('NONE','PENDING','REVIEW','SENT') NOT NULL,
 directory_state ENUM('NONE','PENDING','REVIEW','DONE') NOT NULL,
 created_at TIMESTAMP(6) DEFAULT CURRENT_TIMESTAMP(6),
 INDEX payer_v2_enrollment(enrollment_id,idpag,created_at),
 INDEX payer_v2_delivery(mail_state,created_at),
 INDEX payer_v2_directory(directory_state,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
