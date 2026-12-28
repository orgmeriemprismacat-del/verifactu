-- MANUAL one-time copy, never a deployment runner. Source tables are optional.
-- Stop existing writers/workers first. Create the target from the INTRA migration.
-- Inspect target schema and confirm both databases are on the same instance.
-- Run only the numbered INSERT for which the source physically exists.
-- If any INSERT errors/duplicates: ROLLBACK and compare rows; never use IGNORE,
-- REPLACE, delete or blindly retry. Keep each source until reconciliation.
SELECT TABLE_SCHEMA,TABLE_NAME,ENGINE FROM information_schema.TABLES
 WHERE TABLE_SCHEMA IN ('web_dev','intra_dev') AND TABLE_NAME IN
 ('intra_student_edit_audit','intra_consulta_info_edit_audit','intra_payment_note_audit','intra_course_terms');

-- 1) General (existing ciphertext / AAD / request / outcome untouched).
-- START TRANSACTION;
-- INSERT INTO intra_dev.intra_student_edit_audit
-- (audit_kind,request_key,actor,enrollment_id,scope,fields_json,nonce_hex,encrypted_change,outcome,created_at,finished_at)
-- SELECT 'GENERAL_V1',request_key,actor,enrollment_id,scope,fields_json,nonce_hex,encrypted_change,outcome,created_at,finished_at
-- FROM web_dev.intra_student_edit_audit;
-- SELECT COUNT(*) AS source_count FROM web_dev.intra_student_edit_audit;
-- SELECT COUNT(*) AS target_count FROM intra_dev.intra_student_edit_audit WHERE audit_kind='GENERAL_V1';
-- SELECT COUNT(*) AS mismatches FROM web_dev.intra_student_edit_audit s LEFT JOIN intra_dev.intra_student_edit_audit d
-- ON d.audit_kind='GENERAL_V1' AND d.request_key=s.request_key
-- WHERE d.request_key IS NULL OR NOT (BINARY d.actor <=> BINARY s.actor AND BINARY d.enrollment_id <=> BINARY s.enrollment_id AND BINARY d.fields_json <=> BINARY s.fields_json AND BINARY d.outcome <=> BINARY s.outcome AND BINARY d.created_at <=> BINARY s.created_at AND BINARY d.finished_at <=> BINARY s.finished_at AND BINARY d.scope <=> BINARY s.scope AND BINARY d.nonce_hex <=> BINARY s.nonce_hex AND BINARY d.encrypted_change <=> BINARY s.encrypted_change);
-- COMMIT; -- only after identical counts and values

-- 2) Modal (separate envelope key context preserved).
-- START TRANSACTION;
-- INSERT INTO intra_dev.intra_student_edit_audit
-- (audit_kind,request_key,actor,enrollment_id,scope,fields_json,nonce_hex,encrypted_change,outcome,created_at,finished_at)
-- SELECT 'MODAL_V1',request_key,actor,enrollment_id,scope,fields_json,nonce_hex,encrypted_change,outcome,created_at,finished_at
-- FROM web_dev.intra_consulta_info_edit_audit;
-- SELECT COUNT(*) AS source_count FROM web_dev.intra_consulta_info_edit_audit;
-- SELECT COUNT(*) AS target_count FROM intra_dev.intra_student_edit_audit WHERE audit_kind='MODAL_V1';
-- SELECT COUNT(*) AS mismatches FROM web_dev.intra_consulta_info_edit_audit s LEFT JOIN intra_dev.intra_student_edit_audit d
-- ON d.audit_kind='MODAL_V1' AND d.request_key=s.request_key
-- WHERE d.request_key IS NULL OR NOT (BINARY d.actor <=> BINARY s.actor AND BINARY d.enrollment_id <=> BINARY s.enrollment_id AND BINARY d.fields_json <=> BINARY s.fields_json AND BINARY d.outcome <=> BINARY s.outcome AND BINARY d.created_at <=> BINARY s.created_at AND BINARY d.finished_at <=> BINARY s.finished_at AND BINARY d.scope <=> BINARY s.scope AND BINARY d.nonce_hex <=> BINARY s.nonce_hex AND BINARY d.encrypted_change <=> BINARY s.encrypted_change);
-- COMMIT; -- only after identical counts and values

-- 3) Payment observations (original HMAC digest retained, no reconstruction).
-- START TRANSACTION;
-- INSERT INTO intra_dev.intra_student_edit_audit
-- (audit_kind,request_key,actor,enrollment_id,scope,fields_json,change_digest,outcome,created_at,finished_at)
-- SELECT 'PAYMENT_NOTE_V1',request_key,actor,enrollment_id,'payment',fields_json,change_digest,outcome,created_at,finished_at
-- FROM web_dev.intra_payment_note_audit;
-- SELECT COUNT(*) AS source_count FROM web_dev.intra_payment_note_audit;
-- SELECT COUNT(*) AS target_count FROM intra_dev.intra_student_edit_audit WHERE audit_kind='PAYMENT_NOTE_V1';
-- SELECT COUNT(*) AS mismatches FROM web_dev.intra_payment_note_audit s LEFT JOIN intra_dev.intra_student_edit_audit d
-- ON d.audit_kind='PAYMENT_NOTE_V1' AND d.request_key=s.request_key
-- WHERE d.request_key IS NULL OR NOT (BINARY d.actor <=> BINARY s.actor AND BINARY d.enrollment_id <=> BINARY s.enrollment_id AND BINARY d.fields_json <=> BINARY s.fields_json AND BINARY d.outcome <=> BINARY s.outcome AND BINARY d.created_at <=> BINARY s.created_at AND BINARY d.finished_at <=> BINARY s.finished_at AND BINARY d.change_digest <=> BINARY s.change_digest);
-- COMMIT; -- only after identical counts and values

-- 4) Terms and mail (preserve PENDING, REVIEW, SENT, NONE and both dedup keys).
-- START TRANSACTION;
-- INSERT INTO intra_dev.intra_course_terms
-- (request_key,digest,actor,enrollment_id,idpag,command_json,result_json,mail_digest,mail_state,created_at)
-- SELECT request_key,digest,actor,enrollment_id,idpag,command_json,result_json,mail_digest,mail_state,created_at
-- FROM web_dev.intra_course_terms;
-- SELECT mail_state,COUNT(*) FROM web_dev.intra_course_terms GROUP BY mail_state;
-- SELECT mail_state,COUNT(*) FROM intra_dev.intra_course_terms GROUP BY mail_state;
-- SELECT COUNT(*) AS mismatches FROM web_dev.intra_course_terms s LEFT JOIN intra_dev.intra_course_terms d
-- ON d.request_key=s.request_key
-- WHERE d.request_key IS NULL OR NOT (BINARY d.digest <=> BINARY s.digest AND BINARY d.actor <=> BINARY s.actor AND BINARY d.enrollment_id <=> BINARY s.enrollment_id AND BINARY d.idpag <=> BINARY s.idpag AND BINARY d.command_json <=> BINARY s.command_json AND BINARY d.result_json <=> BINARY s.result_json AND BINARY d.mail_digest <=> BINARY s.mail_digest AND BINARY d.mail_state <=> BINARY s.mail_state AND BINARY d.created_at <=> BINARY s.created_at);
-- COMMIT; -- only after identical counts and values
