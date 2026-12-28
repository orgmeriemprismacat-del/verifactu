-- READ ONLY. Run once against DEV MySQL (both schema metadata must be visible).
-- Unknown names and misplaced/duplicate old journals require human review.
-- Historical archive tables are deliberately retained under archive_* names.
SELECT DATABASE() AS selected_schema, @@server_uuid AS mysql_server_uuid;
SELECT TABLE_SCHEMA,TABLE_NAME,ENGINE,
 CASE
  WHEN TABLE_NAME IN ('intra_course_change_2007','intra_course_change_request_2007',
       'intra_course_cancellation_2008','intra_cur010_edition_admission','intra_cur010_specialist_academic')
   THEN IF(TABLE_SCHEMA='web_dev','WEB_TRANSACTIONAL','REVIEW_WRONG_OWNER')
  WHEN TABLE_NAME IN ('intra_course_terms','intra_student_edit_audit','intra_course_change_notice_2007')
   THEN IF(TABLE_SCHEMA='intra_dev','INTRA_ADMIN','REVIEW_LEGACY_WEB_SOURCE')
  WHEN TABLE_NAME IN ('intra_consulta_info_edit_audit','intra_payment_note_audit')
   THEN 'REVIEW_SUPERSEDED_AUDIT'
  WHEN TABLE_NAME IN ('intra_user_role','intra_role_permission','intra_apartat_permission','intra_sif_action_journal',
        'intra_payer_directory_receipt','intra_manual_invoice_entity_contact','intra_manual_invoice_entity_audit',
        'intra_manual_invoice_entity_fiscal')
   THEN IF(TABLE_SCHEMA='intra_dev','INTRA_ADMIN','REVIEW_WRONG_OWNER')
  ELSE 'REVIEW_UNCLASSIFIED'
 END AS owner_status
FROM information_schema.TABLES
WHERE TABLE_SCHEMA IN ('web_dev','intra_dev')
  AND LEFT(TABLE_NAME,6)='intra_' AND TABLE_TYPE='BASE TABLE'
ORDER BY TABLE_NAME,TABLE_SCHEMA;
