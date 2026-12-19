-- Candidate only, WEB DEV. Apply after the existing notice journal migration.
-- Older journals lack the original independently verified scope; do not backfill.
ALTER TABLE web_dev.intra_course_change_notice_2007
    ADD COLUMN scope_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL;
