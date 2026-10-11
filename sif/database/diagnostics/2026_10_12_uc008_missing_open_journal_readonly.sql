-- UC-008 / #615 (12/10/2026): cens històric d'incidències sense OPEN.
-- EXCLUSIVAMENT SELECT, sense DML/DDL ni connexions entre entorns.
-- Executar en una còpia o amb usuari de només lectura, mai amb TestDatabase::fresh().
-- No implica que totes les absències siguin reparables ni demostra l'estat de PROD.

SELECT DATABASE() AS sif_database;

-- I01: resum per origen i tipus. Distingir sense CAP journal i sense OPEN.
SELECT
    COALESCE(e.SOURCE_TYPE, '(LEGACY/NULL)') AS source_type,
    e.TIPUS_INCIDENCIA AS incident_type,
    e.ESTAT AS current_status,
    COUNT(*) AS total_incidents,
    SUM(CASE WHEN NOT EXISTS (
        SELECT 1 FROM sif_incident_action a WHERE a.INCIDENT_ID = e.ID
    ) THEN 1 ELSE 0 END) AS no_journal_actions,
    SUM(CASE WHEN NOT EXISTS (
        SELECT 1 FROM sif_incident_action a
        WHERE a.INCIDENT_ID = e.ID AND a.ACTION_TYPE = 'OPEN'
    ) THEN 1 ELSE 0 END) AS no_open_action
FROM errors_verifactu e
GROUP BY COALESCE(e.SOURCE_TYPE, '(LEGACY/NULL)'), e.TIPUS_INCIDENCIA, e.ESTAT
ORDER BY no_open_action DESC, source_type, incident_type, current_status;

-- I02: detall només dels buits, preservant els identificadors i dates originals.
-- action_count > 0 amb no OPEN = historial parcial, NO una incidència nova.
SELECT
    e.ID AS incident_id, e.UUID_INCIDENT, e.IDEMPOTENCY_KEY,
    e.TIPUS_INCIDENCIA, e.ESTAT, e.SEVERITY, e.REASON_CODE,
    e.SOURCE_TYPE, e.SOURCE_ID, e.RESOURCE_TYPE, e.RESOURCE_ID,
    e.CORRELATION_ID, e.CREATED_AT AS incident_created_at,
    (SELECT COUNT(*) FROM sif_incident_action a
       WHERE a.INCIDENT_ID = e.ID) AS action_count,
    (SELECT MIN(a.CREATED_AT) FROM sif_incident_action a
       WHERE a.INCIDENT_ID = e.ID) AS first_journal_at
FROM errors_verifactu e
WHERE NOT EXISTS (
    SELECT 1 FROM sif_incident_action a
    WHERE a.INCIDENT_ID = e.ID AND a.ACTION_TYPE = 'OPEN'
)
ORDER BY e.CREATED_AT, e.ID;

-- I03: OPEN duplicats: violació de la invariant, encara que el journal existeixi.
SELECT e.ID AS incident_id, e.UUID_INCIDENT, e.SOURCE_TYPE,
       e.TIPUS_INCIDENCIA, COUNT(*) AS open_count
FROM errors_verifactu e
JOIN sif_incident_action a ON a.INCIDENT_ID = e.ID AND a.ACTION_TYPE = 'OPEN'
GROUP BY e.ID, e.UUID_INCIDENT, e.SOURCE_TYPE, e.TIPUS_INCIDENCIA
HAVING COUNT(*) > 1
ORDER BY open_count DESC, incident_id;

-- I04: primer esdeveniment registrat diferent d'OPEN (historial parcial).
SELECT e.ID AS incident_id, e.TIPUS_INCIDENCIA, e.ESTAT,
       a.ID AS first_action_id, a.ACTION_TYPE AS first_action_type,
       a.CREATED_AT AS first_action_recorded_at
FROM errors_verifactu e
JOIN sif_incident_action a ON a.ID = (
    SELECT a2.ID FROM sif_incident_action a2
    WHERE a2.INCIDENT_ID = e.ID
    ORDER BY a2.CREATED_AT, a2.ID LIMIT 1
)
WHERE a.ACTION_TYPE <> 'OPEN'
ORDER BY e.ID;

-- Qualsevol reparació requereix una decisió documentada, evidència d'origen,
-- còpia de seguretat, pla de rollback i autorització separada. No inventar
-- dates/actors ni presentar un backfill actual com si fos una acció històrica.