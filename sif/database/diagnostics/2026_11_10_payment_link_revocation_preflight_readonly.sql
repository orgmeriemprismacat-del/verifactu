-- UC-006/021 · preflight SIF-DEV de NOMÉS LECTURA (phpMyAdmin)
-- No pressuposa que la migració existeixi; no inspecciona dades personals.
-- Executar a sif_dev i verificar que les 3 taules existents siguin InnoDB.
USE sif_dev;

SELECT DATABASE() AS base_dades_esperada, @@version AS mysql_version;

SELECT expected.table_name,
       IFNULL(actual.ENGINE, 'MISSING') AS engine,
       IF(actual.TABLE_NAME IS NULL,'MISSING','PRESENT') AS estat
FROM (
    SELECT 'payment_link_source_block' AS table_name
    UNION ALL SELECT 'redsys_payment_intent_revocation'
    UNION ALL SELECT 'redsys_payment_intent'
) AS expected
LEFT JOIN information_schema.TABLES actual
    ON actual.TABLE_SCHEMA=DATABASE()
   AND actual.TABLE_NAME=expected.table_name
ORDER BY expected.table_name;

-- El bloc necessita aquests camps. Si manca la taula, el resultat
-- serà buit i NO s'ha d'habilitar el checkout DEV amb el guard nou.
SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE,IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE()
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
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS columns_in_order
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN (
      'payment_link_source_block',
      'redsys_payment_intent_revocation',
      'redsys_payment_intent'
  )
GROUP BY TABLE_NAME,INDEX_NAME,NON_UNIQUE
ORDER BY TABLE_NAME,INDEX_NAME;

-- No executar INSERT/UPDATE/DELETE. Si manca alguna migració,
-- veure el runbook INTRA-DEV-BLOQUEJAR-ENLLAC-2026-11-10.md.
