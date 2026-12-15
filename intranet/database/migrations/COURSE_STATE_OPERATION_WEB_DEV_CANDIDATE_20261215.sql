-- CANDIDATE ONLY. DO NOT APPLY without approval, preflight and backup.
-- WEB journal lives on the same connection/transaction as academic writes.
-- Verify DATABASE()='web_dev', InnoDB curs and unique edition identity first.
CREATE TABLE web_dev.intra_course_state_operation (
    seq BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    operation_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    edition_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    active_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    actor VARBINARY(190) NOT NULL,
    command_json MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    plan_json MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    generation VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    status ENUM('PREPARED','RUNNING','WAITING','REVIEW','DONE') NOT NULL,
    next_step SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    confirmed_at DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (seq),
    UNIQUE KEY uq_course_state_operation (operation_id),
    UNIQUE KEY uq_course_state_active (active_key),
    KEY ix_course_state_edition (edition_key,seq),
    CHECK (JSON_VALID(command_json)),
    CHECK (JSON_VALID(plan_json)),
    CHECK (next_step <= 32),
    CHECK ((status IN ('RUNNING','WAITING','REVIEW') AND active_key IS NOT NULL AND active_key=edition_key)
        OR (status IN ('PREPARED','DONE') AND active_key IS NULL))
) ENGINE=InnoDB;

CREATE TABLE web_dev.intra_course_state_step_log (
    seq BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    operation_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    step_name VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    step_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    result ENUM('DONE','WAITING','REVIEW') NOT NULL,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (seq),
    KEY ix_course_state_step (operation_id,seq),
    CONSTRAINT fk_course_state_step_operation FOREIGN KEY (operation_id)
        REFERENCES intra_course_state_operation(operation_id)
) ENGINE=InnoDB;
