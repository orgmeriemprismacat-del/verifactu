-- UC-018 · Inventari d'altes de bescanvi pendents (només lectura).
-- Seleccionar web_dev o web_pre autoritzat. No executar canvis DDL/DML.
SELECT DATABASE() AS selected_database;
SELECT required_table, COALESCE(t.ENGINE,'ABSENT') AS actual_engine,
       CASE WHEN UPPER(t.ENGINE)='INNODB' THEN 'OK' ELSE 'BLOCK' END AS verdict
FROM (SELECT 'regal' AS required_table UNION ALL SELECT 'inscripcions') expected
LEFT JOIN information_schema.TABLES t ON t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=expected.required_table;
SELECT COLUMN_NAME, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' AND COLUMN_NAME='INSC CURS';

-- Identificadors interns i classificació WEB; no dades personals ni CODI.
-- La relació WEB NO acredita per si sola el consum SIF.
SELECT i.ID AS enrollment_id, COUNT(r.ID) AS gift_matches,
       SUM(CASE WHEN r.USAT=i.ID THEN 1 ELSE 0 END) AS linked_matches,
       CASE
         WHEN COUNT(r.ID)<>1 THEN 'REVIEW_AMBIGUOUS_GIFT'
         WHEN i.OBSERVACIONS='REGAL SIF PENDENT' AND i.`INSC CURS` IS NOT NULL THEN 'REVIEW_INVALID_PENDING'
         WHEN i.OBSERVACIONS='REGAL SIF PENDENT' AND SUM(CASE WHEN r.USAT=i.ID THEN 1 ELSE 0 END)=1 THEN 'REVIEW_PENDING_LINKED'
         WHEN i.OBSERVACIONS='REGAL SIF PENDENT' AND MAX(COALESCE(r.USAT,0))=0 THEN 'PENDING_PROVISIONAL'
         WHEN i.OBSERVACIONS LIKE '%CURS REGAL%' AND SUM(CASE WHEN r.USAT=i.ID THEN 1 ELSE 0 END)=1 THEN 'WEB_LINKED_VERIFY_SIF'
         ELSE 'REVIEW_LEGACY_OR_OTHER_DESTINATION'
       END AS web_state
FROM inscripcions i LEFT JOIN regal r ON r.CODI=i.pag_observacions
WHERE i.OBSERVACIONS='REGAL SIF PENDENT' OR i.OBSERVACIONS LIKE '%CURS REGAL%'
GROUP BY i.ID, i.OBSERVACIONS, i.`INSC CURS` ORDER BY i.ID;

-- No reparar ni activar files a partir d'aquest inventari.
-- Consultar el recuperador SIF per ID_INSC i verificar el consum autoritatiu.
