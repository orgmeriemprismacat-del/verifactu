-- PrisMa — PRE-FLIGHT per a intra_dev. EXCLUSIVAMENT LECTURA.
-- MySQL 8, phpMyAdmin. Si el primer USE falla, la BD no és accessible;
-- cal crear-la o concedir permisos via panell del proveïdor, NO usar gestio.
-- Atenció: el resultat READY exigeix també privilegi CREATE/ALTER, no comprovat.
USE `intra_dev`;
SELECT DATABASE() AS selected_database, @@version AS server_version,
       @@sql_mode AS session_sql_mode,
       @@character_set_database AS database_charset,
       @@collation_database AS database_collation;
SELECT 'intra_dev' AS expected_database,
       DATABASE() AS actual_database,
       (SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA='intra_dev') AS tables_or_views,
       (SELECT COUNT(*) FROM information_schema.TRIGGERS
        WHERE TRIGGER_SCHEMA='intra_dev') AS triggers_visible,
       (SELECT COUNT(*) FROM information_schema.ROUTINES
        WHERE ROUTINE_SCHEMA='intra_dev') AS routines_visible,
       CASE WHEN DATABASE()<>'intra_dev' THEN 'STOP_WRONG_DATABASE'
            WHEN (SELECT COUNT(*) FROM information_schema.TABLES
                  WHERE TABLE_SCHEMA='intra_dev')<>0 THEN 'STOP_SCHEMA_NOT_EMPTY'
            WHEN (SELECT COUNT(*) FROM information_schema.TRIGGERS
                  WHERE TRIGGER_SCHEMA='intra_dev')<>0 THEN 'STOP_TRIGGERS_PRESENT'
            WHEN (SELECT COUNT(*) FROM information_schema.ROUTINES
                  WHERE ROUTINE_SCHEMA='intra_dev')<>0 THEN 'STOP_ROUTINES_PRESENT'
            ELSE 'READY_IF_USER_HAS_DDL_PRIVILEGES' END AS result;
-- Si STOP, no executeu intra_dev_greenfield_2026-10-10.sql.
-- La versió recomanada de MySQL és 8.0.40+ amb suport de CHECK.
-- Després importareu 15 taules, totes InnoDB. No hi ha dades inicials.
