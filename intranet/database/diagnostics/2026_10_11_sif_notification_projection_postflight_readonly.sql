-- PrisMa SIF -> INTRANET notifications, DEV postflight (READ ONLY).
-- No schema migration and no personal data is returned.
-- Run against intra_dev with a read-only database account.
-- This checks local integrity only; source SIF matches require authenticated
-- API sync reconciliation, not a cross-server FK.

SELECT 'TOTAL_NOTIFICATIONS' AS CHECK_CODE, COUNT(*) AS TOTAL
FROM intra_dev.notificacions
UNION ALL
SELECT 'SIF_NOTIFICATIONS', COUNT(*)
FROM intra_dev.notificacions
WHERE ORIGEN_SISTEMA = 'SIF'
UNION ALL
SELECT 'SIF_NOTIFICATIONS_WITHOUT_UUID', COUNT(*)
FROM intra_dev.notificacions
WHERE ORIGEN_SISTEMA = 'SIF' AND UUID_INCIDENCIA_SIF IS NULL
UNION ALL
SELECT 'NOTIFICATIONS_WITHOUT_ANY_RECIPIENT', COUNT(*)
FROM intra_dev.notificacions n
LEFT JOIN intra_dev.notificacions_usuaris nu ON nu.NOTIFICACIO_ID = n.ID
WHERE nu.NOTIFICACIO_ID IS NULL
UNION ALL
SELECT 'RECIPIENTS_WITHOUT_ACTIVE_ROLE', COUNT(*)
FROM intra_dev.notificacions_usuaris nu
LEFT JOIN intra_dev.intra_user_role ur ON ur.USUARI_ID = nu.USUARI_ID
WHERE ur.USUARI_ID IS NULL;

-- Source deduplication (enforced by UNIQUE but useful after legacy migrations).
SELECT 'DUPLICATE_SOURCE_EVENT' AS CHECK_CODE,COUNT(*) AS TOTAL
FROM (
    SELECT ORIGEN_SISTEMA,ID_EVENT_ORIGEN
    FROM intra_dev.notificacions
    GROUP BY ORIGEN_SISTEMA,ID_EVENT_ORIGEN
    HAVING COUNT(*) > 1
) d;

SELECT ORIGEN_SISTEMA,ESTAT_ORIGEN,SEVERITAT,COUNT(*) AS TOTAL
FROM intra_dev.notificacions
GROUP BY ORIGEN_SISTEMA,ESTAT_ORIGEN,SEVERITAT
ORDER BY ORIGEN_SISTEMA,ESTAT_ORIGEN,SEVERITAT;

-- No user id or recipient data in output, only aggregates.
SELECT
    SUM(CASE WHEN nu.LLEGIDA_AT IS NOT NULL THEN 1 ELSE 0 END) AS LLEGIDES,
    SUM(CASE WHEN nu.LLEGIDA_AT IS NULL THEN 1 ELSE 0 END) AS NO_LLEGIDES,
    SUM(CASE WHEN nu.DESCARTADA_AT IS NOT NULL THEN 1 ELSE 0 END) AS DESCARTADES,
    SUM(CASE WHEN nu.CONFIRMADA_AT IS NOT NULL THEN 1 ELSE 0 END) AS CONFIRMADES
FROM intra_dev.notificacions_usuaris nu;

-- Confirmed structural protections in the physical DEV snapshot.
SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE
FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA='intra_dev'
  AND TABLE_NAME IN ('notificacions','notificacions_usuaris','intra_user_role')
ORDER BY TABLE_NAME,CONSTRAINT_TYPE,CONSTRAINT_NAME;
