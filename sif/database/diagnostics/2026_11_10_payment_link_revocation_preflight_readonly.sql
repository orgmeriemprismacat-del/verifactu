-- UC-006/021 · AUDITORIA SIF-DEV (només lectura; phpMyAdmin / MySQL 8)
-- Una versió anterior consultava COLUMN/STATISTICS amb TABLE_SCHEMA=DATABASE().
-- Si el client phpMyAdmin no conserva la BD activa, pot sortir un conjunt buit.
-- A partir d'ara les consultes estan ancorades a sif_dev de manera explícita.
-- Executar de manera individual si phpMyAdmin no mostra tots els resultats.
-- CAP INSERT/UPDATE/DELETE/ALTER. Cap registre econòmic es modifica.

SELECT DATABASE() AS base_actual, @@version AS versio_mysql, CURRENT_USER() AS usuari_mysql;

SELECT expected.table_name,
       COALESCE(actual.ENGINE, 'MISSING') AS motor,
       IF(actual.TABLE_NAME IS NULL, 'MISSING', 'PRESENT') AS estat
FROM (
  SELECT 'payment_link_source_block' AS table_name
  UNION ALL SELECT 'redsys_payment_intent_revocation'
  UNION ALL SELECT 'redsys_payment_intent'
) expected
LEFT JOIN information_schema.TABLES actual
  ON actual.TABLE_SCHEMA = 'sif_dev'
 AND actual.TABLE_NAME = expected.table_name
ORDER BY expected.table_name;

-- Descartar un problema de context de BD abans de concloure que falta estructura.
SELECT
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='sif_dev'
   AND TABLE_NAME='payment_link_source_block') AS columnes_bloc,
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='sif_dev'
   AND TABLE_NAME='redsys_payment_intent_revocation') AS columnes_auditoria,
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='sif_dev'
   AND TABLE_NAME='redsys_payment_intent') AS columnes_intent,
  (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='sif_dev'
   AND TABLE_NAME='payment_link_source_block') AS indexos_bloc;

SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE,IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'sif_dev'
  AND (
    (TABLE_NAME='payment_link_source_block'
       AND COLUMN_NAME IN ('SOURCE_TYPE','SOURCE_ID','IDPAG','REASON_CODE','ACTOR_ID','BLOCKED_AT'))
    OR (TABLE_NAME='redsys_payment_intent_revocation'
       AND COLUMN_NAME IN ('UUID_INTENT','DS_ORDER','IDPAG','REASON_CODE','ACTOR_ID'))
    OR (TABLE_NAME='redsys_payment_intent'
       AND COLUMN_NAME IN ('UUID_INTENT','DS_ORDER','STATUS','SOURCE_TYPE','SOURCE_ID','IDPAG'))
  )
ORDER BY TABLE_NAME,COLUMN_NAME;

SELECT TABLE_NAME, INDEX_NAME,NON_UNIQUE,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS columnes
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = 'sif_dev'
  AND TABLE_NAME IN (
    'payment_link_source_block',
    'redsys_payment_intent_revocation',
    'redsys_payment_intent'
  )
GROUP BY TABLE_NAME,INDEX_NAME,NON_UNIQUE
ORDER BY TABLE_NAME,INDEX_NAME;

-- Comprovacions DIRECTES independents de la consulta anterior:
-- executar-les d'una en una en cas de zero files a INFORMATION_SCHEMA.
SHOW FULL COLUMNS FROM sif_dev.payment_link_source_block;
SHOW INDEX FROM sif_dev.payment_link_source_block;
SHOW FULL COLUMNS FROM sif_dev.redsys_payment_intent_revocation;
SHOW INDEX FROM sif_dev.redsys_payment_intent_revocation;
SHOW FULL COLUMNS FROM sif_dev.redsys_payment_intent;
SHOW INDEX FROM sif_dev.redsys_payment_intent;

-- Interpretació:
-- 3 taules PRESENT/InnoDB + columnes i índexs previstos = candidat verificat.
-- Taula PRESENT però metadades buides = no declarar PASS; revisar permisos/context.
-- No crear ni modificar cap índex sense comparar SHOW CREATE TABLE i la migració.
