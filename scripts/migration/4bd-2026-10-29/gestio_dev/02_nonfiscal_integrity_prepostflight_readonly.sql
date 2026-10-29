-- GESTIO_DEV legacy administrative source checks, SELECT ONLY.
-- Historical economic tables are explicitly reserved to UC011.
SELECT DATABASE() AS selected_schema, VERSION() AS mysql_version;
SELECT 'aobservacions' AS table_name, COUNT(*) AS rows_count FROM aobservacions
UNION ALL SELECT 'calendaris',COUNT(*) FROM calendaris
UNION ALL SELECT 'estat',COUNT(*) FROM estat
UNION ALL SELECT 'intranet',COUNT(*) FROM intranet
UNION ALL SELECT 'informe_tutor',COUNT(*) FROM informe_tutor
UNION ALL SELECT 'mailing_centres',COUNT(*) FROM mailing_centres
UNION ALL SELECT 'mailing_trobades',COUNT(*) FROM mailing_trobades
UNION ALL SELECT 'mesos',COUNT(*) FROM mesos
UNION ALL SELECT 'revisio_tutor',COUNT(*) FROM revisio_tutor
UNION ALL SELECT 'suspesos',COUNT(*) FROM suspesos;
SELECT TABLE_NAME,ENGINE,TABLE_COLLATION
FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME IN ('estat','informe_tutor','calendaris')
ORDER BY TABLE_NAME;
-- informe_tutor already has PRIMARY KEY(id) in the pinned original and target.
-- Preserve it and review existing-key divergence; never assign new identities.
-- UC011 handles factures, cobraments, dates_cobraments and bestretes.
