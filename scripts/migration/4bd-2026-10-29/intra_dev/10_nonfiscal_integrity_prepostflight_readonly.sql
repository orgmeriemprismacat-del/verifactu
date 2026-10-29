-- INTRA_DEV administrative and course-change source checks; SELECT ONLY.
-- No cross-server JOIN to WEB_DEV and no guessed SIF UUID.
SELECT DATABASE() AS selected_schema;
SELECT 'motiu_canvi' AS table_name,COUNT(*) AS rows_count FROM motiu_canvi
UNION ALL SELECT 'usuaris',COUNT(*) FROM usuaris
UNION ALL SELECT 'rols',COUNT(*) FROM rols
UNION ALL SELECT 'apartats',COUNT(*) FROM apartats
UNION ALL SELECT 'funcionalitats',COUNT(*) FROM funcionalitats
UNION ALL SELECT 'entitats',COUNT(*) FROM entitats
UNION ALL SELECT 'entitats_resp',COUNT(*) FROM entitats_resp;
SELECT COUNT(*) AS invalid_course_change_source_enrollment_id
FROM motiu_canvi WHERE ID_INSC IS NULL OR ID_INSC<=0;
SELECT COUNT(*) AS historical_course_changes_without_sif_event
FROM motiu_canvi WHERE SIF_UUID_EVENT IS NULL;
-- A NULL UUID is historical unknown, NEVER permission to invent a fiscal event.
SELECT COUNT(*) AS users_without_password_hash
FROM usuaris WHERE PASSWORD='';
-- Imported users are intentionally inert; enabling login needs separate approval.
SELECT COUNT(*) AS existing_user_roles FROM intra_user_role;
SELECT COUNT(*) AS existing_function_grants FROM intra_role_permission;
SELECT COUNT(*) AS existing_menu_grants FROM intra_apartat_permission;
SELECT COUNT(*) AS existing_sif_action_events FROM intra_sif_action_journal;
SELECT COUNT(*) AS existing_notifications FROM notificacions;
SELECT COUNT(*) AS existing_notification_recipients FROM notificacions_usuaris;
-- Events, grants and notifications are never manufactured from legacy text.
