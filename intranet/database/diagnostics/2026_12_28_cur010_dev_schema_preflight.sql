-- CUR-010: run in phpMyAdmin DEV. Read-only metadata; no DDL, flag, lock or business write.
-- If an object is not visible to this account, do not assume it is absent.
-- This inventories both DEV schemas; use the corresponding DEV account for each.
SELECT DATABASE() AS selected_schema, VERSION() AS mysql_version;

WITH expected AS (
    SELECT 'web_dev' AS schema_name, 'curs' AS object_name, 'BASE' AS step_name
    UNION ALL SELECT 'web_dev','cursos','BASE'
    UNION ALL SELECT 'web_dev','intra_cur010_edition_admission','ADMISSIO'
    UNION ALL SELECT 'web_dev','aula','BASE'
    UNION ALL SELECT 'web_dev','inscripcions','BASE'
    UNION ALL SELECT 'web_dev','regal','REGAL'
    UNION ALL SELECT 'web_dev','respGrups','GRUP'
    UNION ALL SELECT 'web_dev','intra_course_cancellation_2008','UC006'
    UNION ALL SELECT 'web_dev','intra_course_change_2007','UC071'
    UNION ALL SELECT 'web_dev','intra_cur010_specialist_academic','ESPECIALISTES'
    UNION ALL SELECT 'sif_dev','edition_lifecycle_event','SIF ROOT'
    UNION ALL SELECT 'sif_dev','cur010_specialist_approval','ESPECIALISTES'
    UNION ALL SELECT 'sif_dev','enrollment_cancellation_case','UC006'
    UNION ALL SELECT 'sif_dev','payment_link_source_block','UC006'
)
SELECT e.schema_name,e.step_name,e.object_name,
       CASE WHEN t.TABLE_NAME IS NULL THEN 'ABSENT O NO VISIBLE'
            WHEN t.ENGINE='InnoDB' THEN 'InnoDB' ELSE CONCAT('REVISAR: ',COALESCE(t.ENGINE,'VIEW')) END AS resultat
FROM expected e LEFT JOIN information_schema.TABLES t
  ON t.TABLE_SCHEMA=e.schema_name AND t.TABLE_NAME=e.object_name
ORDER BY e.schema_name,e.step_name,e.object_name;

-- All named fields used by the base or specialist guard, including the earlier USOC migration.
WITH expected AS (
    SELECT 'intra_cur010_edition_admission' AS table_name, 'REQUEST_ID' AS column_name
    UNION ALL SELECT 'intra_cur010_edition_admission','CREATED_AT'
    UNION ALL SELECT 'intra_cur010_edition_admission','ANY' UNION ALL SELECT 'intra_cur010_edition_admission','MES' UNION ALL SELECT 'intra_cur010_edition_admission','CURS'
    UNION ALL SELECT 'curs','ANY' UNION ALL SELECT 'curs','MES' UNION ALL SELECT 'curs','CURS'
    UNION ALL SELECT 'curs','ESTAT' UNION ALL SELECT 'curs','ID_AULA'
    UNION ALL SELECT 'curs','DATAI' UNION ALL SELECT 'curs','DATAF' UNION ALL SELECT 'curs','HORES' UNION ALL SELECT 'curs','NOM_CURS'
    UNION ALL SELECT 'inscripcions','ANY' UNION ALL SELECT 'inscripcions','MES' UNION ALL SELECT 'inscripcions','CURS'
    UNION ALL SELECT 'inscripcions','ID' UNION ALL SELECT 'inscripcions','IDPAG' UNION ALL SELECT 'inscripcions','TIPUS_INSC'
    UNION ALL SELECT 'inscripcions','OBSERVACIONS' UNION ALL SELECT 'inscripcions','DNI' UNION ALL SELECT 'inscripcions','CORREU' UNION ALL SELECT 'inscripcions','NOM'
    UNION ALL SELECT 'inscripcions','COGNOMS' UNION ALL SELECT 'inscripcions','usuari' UNION ALL SELECT 'inscripcions','ENTITAT'
    UNION ALL SELECT 'inscripcions','TIPUS_DESC' UNION ALL SELECT 'inscripcions','VALID_DESC' UNION ALL SELECT 'inscripcions','USOC_PAYMENT_MODEL'
    UNION ALL SELECT 'inscripcions','A_PAGAR' UNION ALL SELECT 'inscripcions','PAGAMENT' UNION ALL SELECT 'inscripcions','FRACCIO'
    UNION ALL SELECT 'inscripcions','FRACCIONAT' UNION ALL SELECT 'inscripcions','FACTURA_RELACIONADA'
    UNION ALL SELECT 'inscripcions','pag_observacions' UNION ALL SELECT 'inscripcions','DATA PAG'
    UNION ALL SELECT 'inscripcions','GENERAT' UNION ALL SELECT 'inscripcions','Grup'
    UNION ALL SELECT 'inscripcions','INSC CURS' UNION ALL SELECT 'inscripcions','PERENNE'
    UNION ALL SELECT 'inscripcions','DATA_BAIXA' UNION ALL SELECT 'inscripcions','QUI_BAIXA' UNION ALL SELECT 'inscripcions','MOTIU_BAIXA'
    UNION ALL SELECT 'regal','USAT' UNION ALL SELECT 'respGrups','IDPAG'
)
SELECT e.table_name,e.column_name,
       CASE WHEN c.COLUMN_NAME IS NULL THEN 'ABSENT O NO VISIBLE'
            WHEN e.table_name='intra_cur010_edition_admission' AND e.column_name='REQUEST_ID' AND
                 NOT (c.COLUMN_TYPE='char(32)' AND c.COLLATION_NAME='ascii_bin'
                      AND c.IS_NULLABLE='NO') THEN 'REVISAR DEFINICIO'
            ELSE 'PRESENT' END AS resultat
FROM expected e LEFT JOIN information_schema.COLUMNS c
  ON c.TABLE_SCHEMA='web_dev' AND c.TABLE_NAME=e.table_name AND c.COLUMN_NAME=e.column_name
WHERE c.COLUMN_NAME IS NULL OR e.table_name='intra_cur010_edition_admission'
ORDER BY e.table_name,e.column_name;

-- A previous column-based deployment requires reconciliation, not automatic DROP.
SELECT CASE WHEN COUNT(*)=0 THEN 'ABSENT (CORRECTE)' ELSE 'ATURAR: RECONCILIAR VERSIO ANTERIOR' END AS legacy_column
FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='web_dev' AND TABLE_NAME='curs'
AND COLUMN_NAME='CUR010_ADMISSION_REQUEST';

SELECT c.COLUMN_NAME,c.COLUMN_TYPE,a.COLUMN_TYPE AS auxiliary_type,c.COLLATION_NAME,a.COLLATION_NAME AS auxiliary_collation,
       CASE WHEN c.COLUMN_TYPE=a.COLUMN_TYPE AND (c.COLLATION_NAME <=> a.COLLATION_NAME)
         AND a.IS_NULLABLE='NO' THEN 'OK' ELSE 'REVISAR' END AS resultat
FROM information_schema.COLUMNS c LEFT JOIN information_schema.COLUMNS a
 ON a.TABLE_SCHEMA=c.TABLE_SCHEMA AND a.TABLE_NAME='intra_cur010_edition_admission' AND a.COLUMN_NAME=c.COLUMN_NAME
WHERE c.TABLE_SCHEMA='web_dev' AND c.TABLE_NAME='curs' AND c.COLUMN_NAME IN ('ANY','MES','CURS');

SELECT INDEX_NAME,SEQ_IN_INDEX,COLUMN_NAME,NON_UNIQUE,SUB_PART FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA='web_dev' AND TABLE_NAME='intra_cur010_edition_admission' ORDER BY INDEX_NAME,SEQ_IN_INDEX;

-- The edition key must be unique on exactly ANY/MES/CURS, without prefixes.
SELECT CASE WHEN EXISTS (
    SELECT INDEX_NAME FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA='web_dev' AND TABLE_NAME='curs' AND NON_UNIQUE=0
    GROUP BY INDEX_NAME
    HAVING COUNT(*)=3 AND SUM(COLUMN_NAME IN ('ANY','MES','CURS'))=3
       AND COUNT(DISTINCT COLUMN_NAME)=3 AND SUM(SUB_PART IS NOT NULL)=0
) THEN 'PRESENT' ELSE 'ABSENT O NO VISIBLE' END AS unique_edition_key,
CASE WHEN EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA='web_dev' AND TABLE_NAME='inscripcions' AND COLUMN_NAME='IDPAG' AND SEQ_IN_INDEX=1 AND SUB_PART IS NULL
) THEN 'PRESENT' ELSE 'ABSENT O NO VISIBLE' END AS idpag_index;

-- Historical guard inventory for the manual retirement; NOT PHP readiness.
-- Absence is expected after retirement only when an authorized admin verifies visibility.
WITH expected AS (
    SELECT 'cur010_admission_insert' AS trigger_name,'inscripcions' AS table_name,'INSERT' AS event_name
    UNION ALL SELECT 'cur010_admission_update','inscripcions','UPDATE'
    UNION ALL SELECT 'cur010_admission_delete','inscripcions','DELETE'
    UNION ALL SELECT 'cur010_admission_edition_update','curs','UPDATE'
    UNION ALL SELECT 'cur010_admission_edition_delete','curs','DELETE'
    UNION ALL SELECT 'cur010_gift_admission_insert','regal','INSERT'
    UNION ALL SELECT 'cur010_gift_admission_update','regal','UPDATE'
    UNION ALL SELECT 'cur010_gift_admission_delete','regal','DELETE'
    UNION ALL SELECT 'cur010_group_payer_admission_insert','respGrups','INSERT'
    UNION ALL SELECT 'cur010_group_payer_admission_update','respGrups','UPDATE'
    UNION ALL SELECT 'cur010_group_payer_admission_delete','respGrups','DELETE'
)
SELECT e.trigger_name, e.table_name,
       CASE WHEN t.TRIGGER_NAME IS NULL THEN 'ABSENT O NO VISIBLE (inventari retirada)'
            WHEN t.EVENT_OBJECT_TABLE<>e.table_name OR t.EVENT_MANIPULATION<>e.event_name OR t.ACTION_TIMING<>'BEFORE' THEN 'REVISAR DEFINICIO'
            WHEN e.trigger_name IN ('cur010_admission_insert','cur010_admission_update','cur010_admission_delete','cur010_admission_edition_update','cur010_admission_edition_delete')
                 AND t.ACTION_STATEMENT NOT LIKE '%intra_cur010_edition_admission%' THEN 'VERSIO ANTERIOR'
            WHEN e.trigger_name='cur010_admission_update' AND
                 (t.ACTION_STATEMENT NOT LIKE '%intra_cur010_specialist_academic%'
                  OR t.ACTION_STATEMENT NOT LIKE '%intra-cancel-2008:%') THEN 'VERSIO BASE, FALTA ESPECIALISTA'
            ELSE 'PRESENT (revisar cos/definer)' END AS resultat
FROM expected e LEFT JOIN information_schema.TRIGGERS t
  ON t.TRIGGER_SCHEMA='web_dev' AND t.TRIGGER_NAME=e.trigger_name
ORDER BY e.trigger_name;

WITH expected AS (
    SELECT 'cur010_aux_admission_guard_ready' AS routine_name,'FUNCTION' AS routine_type
    UNION ALL SELECT 'cur010_aux_gift_admission_guard_ready','FUNCTION'
    UNION ALL SELECT 'cur010_aux_group_payer_admission_guard_ready','FUNCTION'
    UNION ALL SELECT 'cur010_specialist_academic_ready','FUNCTION'
    UNION ALL SELECT 'cur010_guard_gift_destination','PROCEDURE'
    UNION ALL SELECT 'cur010_guard_group_payer','PROCEDURE'
)
SELECT e.routine_name,e.routine_type,
       CASE WHEN r.ROUTINE_NAME IS NULL THEN 'ABSENT O NO VISIBLE (inventari retirada)'
            WHEN r.SECURITY_TYPE<>'DEFINER' THEN 'REVISAR SEGURETAT'
            WHEN e.routine_type='PROCEDURE' AND (r.ROUTINE_DEFINITION IS NULL OR r.ROUTINE_DEFINITION NOT LIKE '%intra_cur010_edition_admission%') THEN 'VERSIO ANTERIOR O NO VISIBLE'
            ELSE 'PRESENT (revisar cos/definer)' END AS resultat
FROM expected e LEFT JOIN information_schema.ROUTINES r
  ON r.ROUTINE_SCHEMA='web_dev' AND r.ROUTINE_NAME=e.routine_name AND r.ROUTINE_TYPE=e.routine_type
ORDER BY e.routine_name;

-- Existing triggers on affected tables: review order and compatibility before DDL.
SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE,ACTION_TIMING,EVENT_MANIPULATION,ACTION_ORDER
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA='web_dev' AND EVENT_OBJECT_TABLE IN ('curs','inscripcions','regal','respGrups')
ORDER BY EVENT_OBJECT_TABLE,ACTION_TIMING,EVENT_MANIPULATION,ACTION_ORDER;
