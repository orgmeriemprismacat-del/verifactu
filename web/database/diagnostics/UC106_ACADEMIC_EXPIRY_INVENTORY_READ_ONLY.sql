-- UC-106 · Inventari de possibles automatismes que afectarien la matrícula.
-- NOMÉS CONSULTA de metadades MySQL 8: no DML, DDL, CALL, canvi de schema ni dades personals.
-- Connexió obligatòriament de NOMÉS LECTURA a la BD WEB de l'entorn autoritzat.
-- NO executar fins que la responsable autoritzi explícitament una comprovació d'entorn.
-- DEC-UC106-2026-10-16-01: cap caducitat acadèmica automàtica per impagament.
-- Una llista buida NO acredita absència de crons externs, jobs PHP o altres servidors.
-- Els cossos de rutines/triggers poden no ser visibles segons els privilegis.
--
-- 1. Comprovar la BD seleccionada i el scheduler del servidor MySQL.
SELECT DATABASE() AS inspected_web_schema;
SELECT @@GLOBAL.event_scheduler AS mysql_event_scheduler;

-- 2. Inventari de TOTS els triggers visibles del schema WEB, no només els
-- associats directament a inscripcions (podrien cridar altres rutines).
SELECT
    TRIGGER_NAME AS object_name,
    EVENT_OBJECT_TABLE AS source_table,
    ACTION_TIMING AS trigger_timing,
    EVENT_MANIPULATION AS trigger_event,
    CASE
        WHEN ACTION_STATEMENT IS NULL THEN 'DEFINITION_NOT_VISIBLE'
        WHEN LOWER(ACTION_STATEMENT) LIKE '%inscripcions%'
          OR LOWER(ACTION_STATEMENT) LIKE '%idpag%' THEN 'DIRECT_TEXT_MATCH'
        ELSE 'REVIEW_INDIRECT_EFFECTS'
    END AS inspect_priority
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
ORDER BY TRIGGER_NAME;

-- 3. TOTS els esdeveniments MySQL visibles, també si no citen explícitament
-- inscripcions: un EVENT pot invocar rutines intermèdies.
SELECT
    EVENT_NAME AS object_name,
    STATUS AS event_status,
    LAST_EXECUTED AS last_executed,
    CASE
        WHEN EVENT_DEFINITION IS NULL THEN 'DEFINITION_NOT_VISIBLE'
        WHEN LOWER(EVENT_DEFINITION) LIKE '%inscripcions%'
          OR LOWER(EVENT_DEFINITION) LIKE '%idpag%' THEN 'DIRECT_TEXT_MATCH'
        ELSE 'REVIEW_INDIRECT_EFFECTS'
    END AS inspect_priority
FROM information_schema.EVENTS
WHERE EVENT_SCHEMA = DATABASE()
ORDER BY EVENT_NAME;

-- 4. Rutines visibles; no extreure ni exportar-ne els cossos.
SELECT
    ROUTINE_NAME AS object_name,
    ROUTINE_TYPE AS routine_type,
    CASE
        WHEN ROUTINE_DEFINITION IS NULL THEN 'DEFINITION_NOT_VISIBLE'
        WHEN LOWER(ROUTINE_DEFINITION) LIKE '%inscripcions%'
          OR LOWER(ROUTINE_DEFINITION) LIKE '%idpag%' THEN 'DIRECT_TEXT_MATCH'
        ELSE 'REVIEW_INDIRECT_EFFECTS'
    END AS inspect_priority
FROM information_schema.ROUTINES
WHERE ROUTINE_SCHEMA = DATABASE()
ORDER BY ROUTINE_NAME;

-- PENDENT DE QUALIFICACIÓ: revisar l'inventari de crons del hosting,
-- scripts PHP, processos d'altres hosts, permisos i logs de baixa.
-- NO interpretar cap sortida com una autorització per a caducar matrícules.
