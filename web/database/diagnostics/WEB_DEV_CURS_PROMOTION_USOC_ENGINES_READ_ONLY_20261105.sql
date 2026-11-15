-- WEB-DEV · CURS 2026-11-05: diagnostics NO MUTABLES de promocions i USOC.
-- Seleccionar la BD web_dev a phpMyAdmin. No executar sobre PROD.
-- Les consultes NO fan INSERT/UPDATE/DELETE/ALTER ni alliberen UC107.
-- La resposta de MYSQL #2014 és un problema del PHP; no s'arregla amb DDL.
SELECT DATABASE() AS database_checked,
       @@version AS mysql_version,
       @@session.transaction_isolation AS transaction_isolation;

-- La comprovació de codi exigeix InnoDB per TOTES les taules de cada flux.
-- Un valor MISSING té el mateix efecte que un motor no-InnoDB.
SELECT required.flow, required.table_name,
       COALESCE(t.ENGINE, 'MISSING') AS actual_engine,
       CASE WHEN UPPER(COALESCE(t.ENGINE,'')) = 'INNODB' THEN 'OK'
            ELSE 'BLOCKED' END AS requirement
FROM (
    SELECT 'PROMO_UNIQUE' AS flow, 'inscripcions' AS table_name
    UNION ALL SELECT 'PROMO_UNIQUE', 'promocions'
    UNION ALL SELECT 'PROMO_UNIQUE', 'course_enrollment_pricing_snapshot'
    UNION ALL SELECT 'PROMO_UNIQUE', 'preu'
    UNION ALL SELECT 'PROMO_MEETING', 'inscripcions'
    UNION ALL SELECT 'PROMO_MEETING', 'trobades'
    UNION ALL SELECT 'PROMO_MEETING', 'course_enrollment_pricing_snapshot'
    UNION ALL SELECT 'PROMO_MEETING', 'preu'
    UNION ALL SELECT 'USOC_AFFILIATE', 'inscripcions'
    UNION ALL SELECT 'USOC_AFFILIATE', 'curs'
    UNION ALL SELECT 'USOC_AFFILIATE', 'preu'
    UNION ALL SELECT 'USOC_AFFILIATE', 'descomptes'
    UNION ALL SELECT 'USOC_AFFILIATE', 'usoc_affiliate_enrollment_price_snapshot'
) required
LEFT JOIN information_schema.TABLES t
    ON t.TABLE_SCHEMA = DATABASE() AND t.TABLE_NAME = required.table_name
ORDER BY required.flow, required.table_name;

-- Read-only: camps exigits per a l'INSERT immutable del descompte USOC.
-- Si una fila és MISSING, revisar primer la migració preparada UC019.
SELECT expected.column_name,
       CASE WHEN c.COLUMN_NAME IS NULL THEN 'MISSING' ELSE 'OK' END AS schema_status
FROM (
    SELECT 'ID_INSC' AS column_name UNION ALL SELECT 'IDPAG'
    UNION ALL SELECT 'ID_PREU' UNION ALL SELECT 'COURSE_YEAR'
    UNION ALL SELECT 'COURSE_MONTH' UNION ALL SELECT 'COURSE_CODE'
    UNION ALL SELECT 'COURSE_HOURS' UNION ALL SELECT 'DISCOUNT_REF_ID'
    UNION ALL SELECT 'BASE_AMOUNT' UNION ALL SELECT 'DISCOUNT_AMOUNT'
    UNION ALL SELECT 'NET_AMOUNT'
) expected
LEFT JOIN information_schema.COLUMNS c
    ON c.TABLE_SCHEMA = DATABASE()
    AND c.TABLE_NAME = 'usoc_affiliate_enrollment_price_snapshot'
    AND c.COLUMN_NAME = expected.column_name
ORDER BY expected.column_name;

-- El snapshot USOC immutable requereix aquests triggers (si el DDL s'ha aprovat).
SELECT TRIGGER_NAME, EVENT_MANIPULATION, ACTION_TIMING
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
  AND EVENT_OBJECT_TABLE = 'usoc_affiliate_enrollment_price_snapshot'
ORDER BY TRIGGER_NAME;

-- No desbloquejar intents ID_RESERVED / REVIEW_REQUIRED automàticament.
-- Consultar UC107_CURR_PENDING_AGGREGATE_READ_ONLY_20261105.sql i reconciliar
-- la matrícula contra el rebut i el journal, sense repetir el POST.
