-- DEC-INTRA-TABLE-OWNERSHIP-2026-12-28-01. DEV only, operator-reviewed DDL.
-- Supersedes WEB notice creation + scope ALTER (18/12, 19/12) for new installs.
-- Do not apply to a pre-existing, unverified table or run automatically.
CREATE TABLE IF NOT EXISTS intra_dev.intra_course_change_notice_2007 (
 event_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 scope_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 manifest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 revision INT UNSIGNED NOT NULL,
 progress JSON NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
