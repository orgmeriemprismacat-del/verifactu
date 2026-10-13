-- ONLY READ sif_dev. Inspect before enabling the inbox projection.
-- No DDL, no UPDATE, no secrets, no DETAILS/fiscal evidence.
SELECT DATABASE() AS connected_database;
SELECT COUNT(*) AS total_incidents,
       SUM(UUID_INCIDENT IS NULL OR UUID_INCIDENT = '') AS legacy_without_uuid,
       SUM(ESTAT IN ('OPEN','IN_PROGRESS')) AS active_incidents
FROM sif_dev.errors_verifactu;
SELECT ESTAT, SEVERITY, COUNT(*) AS total
FROM sif_dev.errors_verifactu
GROUP BY ESTAT, SEVERITY
ORDER BY ESTAT, SEVERITY;
SELECT COUNT(*) AS incident_actions
FROM sif_dev.sif_incident_action;
SELECT COLUMN_NAME, COLUMN_TYPE, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA='sif_dev'
  AND TABLE_NAME='errors_verifactu'
  AND COLUMN_NAME IN ('ID','UUID_INCIDENT','CREATED_AT','UPDATED_AT');
-- IMPORTANT:
--  - legacy_without_uuid > 0 blocks safe bridge projection.
--  - UPDATED_AT is currently second-resolution TIMESTAMP unless separately migrated:
--    two different states inside the same second can conflict in the inbox projection.
