-- MANUAL, DEV only, stop ALL UC071 writers and mail workers in both channels.
-- Same MySQL instance required. Back up both schemas. Apply the INTRA DDL first.
-- If source absent: no INSERT or RENAME. Never reconstruct receipts.
-- If destination exists: verify schema, compare existing rows, stop on conflict.
SELECT TABLE_SCHEMA,TABLE_NAME,ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA IN ('web_dev','intra_dev')
  AND TABLE_NAME IN ('intra_course_change_notice_2007','intra_course_terms',
  'archive_20261228_intra_course_change_notice_2007','archive_20261228_intra_course_terms');
SELECT TABLE_SCHEMA,TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA IN ('web_dev','intra_dev') AND TABLE_NAME='intra_course_change_notice_2007'
ORDER BY TABLE_SCHEMA,ORDINAL_POSITION;

-- A: only if WEB source exists AND scope_sha256 exists. Run manually.
-- START TRANSACTION;
-- INSERT INTO intra_dev.intra_course_change_notice_2007
-- (event_id,scope_sha256,manifest,revision,progress,updated_at)
-- SELECT event_id,scope_sha256,manifest,revision,progress,updated_at
-- FROM web_dev.intra_course_change_notice_2007;
-- SELECT COUNT(*) AS original_count FROM web_dev.intra_course_change_notice_2007;
-- SELECT COUNT(*) AS copied_count FROM intra_dev.intra_course_change_notice_2007;
-- SELECT COUNT(*) AS differences FROM web_dev.intra_course_change_notice_2007 s
-- LEFT JOIN intra_dev.intra_course_change_notice_2007 d ON d.event_id=s.event_id
-- WHERE d.event_id IS NULL OR NOT (BINARY d.scope_sha256 <=> BINARY s.scope_sha256
-- AND BINARY d.manifest <=> BINARY s.manifest AND d.revision <=> s.revision
-- AND BINARY d.progress <=> BINARY s.progress AND d.updated_at <=> s.updated_at);
-- COMMIT; -- only exact counts and zero differences; otherwise ROLLBACK and review.

-- B: ONLY if the original table lacks scope_sha256. Older scope is UNKNOWN;
-- copying NULL preserves the absence, does not authorize or resent any notice.
-- START TRANSACTION;
-- INSERT INTO intra_dev.intra_course_change_notice_2007
-- (event_id,scope_sha256,manifest,revision,progress,updated_at)
-- SELECT event_id,NULL,manifest,revision,progress,updated_at
-- FROM web_dev.intra_course_change_notice_2007;
-- SELECT COUNT(*) AS original_count FROM web_dev.intra_course_change_notice_2007;
-- SELECT COUNT(*) AS copied_count FROM intra_dev.intra_course_change_notice_2007;
-- SELECT COUNT(*) AS differences FROM web_dev.intra_course_change_notice_2007 s
-- LEFT JOIN intra_dev.intra_course_change_notice_2007 d ON d.event_id=s.event_id
-- WHERE d.event_id IS NULL OR d.scope_sha256 IS NOT NULL OR NOT (
-- BINARY d.manifest <=> BINARY s.manifest AND d.revision <=> s.revision
-- AND BINARY d.progress <=> BINARY s.progress AND d.updated_at <=> s.updated_at);
-- COMMIT; -- only exact counts and zero differences; otherwise ROLLBACK and review.

-- C: after successful commit+reconciliation and coordinated stopped runtime,
-- with archive name absent, atomically rename the WEB source for retention.
-- Never DROP it. New owner refuses to run while the old live name exists.
-- RENAME TABLE web_dev.intra_course_change_notice_2007
-- TO web_dev.archive_20261228_intra_course_change_notice_2007;

-- D: only after equivalent copy/verification using the prior
-- 2026_12_28_student_admin_journals_copy_dev.sql (block 4).
-- Same quiescence and zero differences; do not archive an uncopied table.
-- RENAME TABLE web_dev.intra_course_terms TO web_dev.archive_20261228_intra_course_terms;
