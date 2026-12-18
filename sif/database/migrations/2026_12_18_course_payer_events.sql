-- Candidate sif_dev only. Immutable history under the existing CURS + contact locks.
CREATE TABLE course_payer_event (
 seq BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 enrollment_id BIGINT UNSIGNED NOT NULL,
 idpag BIGINT UNSIGNED NOT NULL,
 kind ENUM('DEBT','LINK') NOT NULL,
 operation ENUM('ASSIGN','REPLACE','RELEASE','ROTATE','REVOKE') NOT NULL,
 authorization_uuid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor VARCHAR(255) NOT NULL,
 reason VARCHAR(255) NOT NULL,
 pending_cents BIGINT UNSIGNED NOT NULL,
 entity_json JSON NULL,
 evidence_ref VARCHAR(160) NULL,
 created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY event_replay(request_key,kind),
 KEY payer_scope(enrollment_id,idpag,kind,seq),
 KEY link_scope(idpag,kind,seq)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
