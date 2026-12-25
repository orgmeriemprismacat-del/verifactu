-- FAC044: real WEB tables, synthetic independent operational batch.
-- Inspect 10-web-preflight-operatiu.sql first. Stop the WEB/INTRA IDPAG writers
-- while allocating (legacy writers might still use MAX+1).
-- DEV mail/TPV/AEAT/test transport must be independently verified; no flags changed.
USE web_dev;
SET NAMES utf8mb4;
SET @confirm_preflight=0; -- set to 1 only after reviewing all preconditions
SET @course='QAFA044';
SET @edition='2027QAFA04401';
SET @course_cancel='QAFA045';
SET @edition_cancel='2027QAFA04501';
SET @year=2027;
SET @month='01';
SET @price=120;
SET @date_start='2027-01-15';
SET @date_end='2027-02-15';
SET @tag='DEV-FAC044-OPERATIU-20261225';

START TRANSACTION;
SET @ready=(DATABASE()='web_dev' AND @confirm_preflight=1);
-- Fail closed if migrated InnoDB schema/normal-range identifiers are unavailable.
SET @ready=(@ready AND
 (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('curs','cursos','preu','inscripcions','respGrups','idpag_sequence') AND ENGINE='InnoDB')=6);
SET @ready=(@ready AND EXISTS(SELECT 1 FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' AND COLUMN_NAME='ID' AND EXTRA LIKE '%auto_increment%')
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='preu' AND COLUMN_NAME='ID' AND EXTRA LIKE '%auto_increment%')
 AND (SELECT AUTO_INCREMENT FROM information_schema.TABLES
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions') BETWEEN 1 AND 2000000000);
-- Do not create a second batch or reuse a real edition, price or student identity.
SET @ready=(@ready AND NOT EXISTS(SELECT 1 FROM curs WHERE ID_CURS IN (@edition,@edition_cancel) OR CURS IN (@course,@course_cancel))
 AND NOT EXISTS(SELECT 1 FROM cursos WHERE id_Curs IN (@edition,@edition_cancel) OR CURS IN (@course,@course_cancel))
 AND NOT EXISTS(SELECT 1 FROM inscripcions WHERE CURS IN (@course,@course_cancel) OR DNI LIKE 'QA44OP%' OR CORREU LIKE 'qa-fac044-op-%@example.invalid')
 AND NOT EXISTS(SELECT 1 FROM preu WHERE COMENTARIS=@tag));
SET @base_idpag=NULL;
SELECT LAST_IDPAG INTO @base_idpag FROM idpag_sequence WHERE ID=1 FOR UPDATE;
SET @ready=(@ready AND @base_idpag IS NOT NULL AND @base_idpag BETWEEN 0 AND 1999999992
 AND @base_idpag >= (SELECT COALESCE(MAX(IDPAG),0) FROM inscripcions)
 AND @base_idpag >= (SELECT COALESCE(MAX(IDPAG),0) FROM respGrups));
SELECT @ready AS preflight_ok, @base_idpag AS previous_idpag;
-- Existing idpag_sequence only: allocate monotonically; never reset.
UPDATE idpag_sequence SET LAST_IDPAG=@base_idpag+8
WHERE ID=1 AND LAST_IDPAG=@base_idpag AND @ready=1;
SET @ready=(@ready AND ROW_COUNT()=1);

-- Dedicated, non-public test course and tariff; no catalogue publication.
INSERT INTO preu (IMPORT,DATAI,DATAF,COMENTARIS)
SELECT @price,NOW(),NULL,@tag WHERE @ready=1;
SET @price_id=IF(ROW_COUNT()=1,LAST_INSERT_ID(),NULL);
SET @ready=(@ready AND @price_id IS NOT NULL);
INSERT INTO curs (ID_CURS,`ANY`,MES,CURS,NOM_CURS,DATAI,DATAF,HORES,ID_PREU,ESTAT,PUBLIC,OBSERVACIONS)
SELECT @edition,@year,@month,@course,'PROVA DEV FAC-044 operativa',@date_start,@date_end,30,@price_id,'1',0,@tag
WHERE @ready=1
UNION ALL SELECT @edition_cancel,@year,@month,@course_cancel,'PROVA DEV FAC-044 anul·lació',@date_start,@date_end,30,@price_id,'1',0,@tag
WHERE @ready=1;
SET @ready=(@ready AND ROW_COUNT()=2);
INSERT INTO cursos (id_Curs,`ANY`,MES,CURS,AULA,`NOM CURS`,`DATA INICI`,`DATA FIN`,HORES,PREU,ID_PREU,OBSERVACIONS)
SELECT @edition,@year,@month,@course,'A','PROVA DEV FAC-044 operativa',@date_start,@date_end,30,@price,@price_id,@tag
WHERE @ready=1
UNION ALL SELECT @edition_cancel,@year,@month,@course_cancel,'A','PROVA DEV FAC-044 anul·lació',@date_start,@date_end,30,@price,@price_id,@tag
WHERE @ready=1;
SET @ready=(@ready AND ROW_COUNT()=2);

-- Eight ordinary individual course enrollments; ID is AUTO_INCREMENT.
-- No amount has yet been collected; SIF must create actual DEV test charges.
-- DNI is a synthetic locator, NOT a valid fiscal NIF; fiscal buyer identity
-- must be provided through the existing authorized DEV invoice flow.
INSERT INTO inscripcions
 (`ANY`,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,TELEFON,
  A_PAGAR,PAGAMENT,IDPAG,`INSC CURS`,TIPUS_INSC,TIPUS_DESC,VALID_DESC,OBSERVACIONS,usuari)
SELECT @year,@month,IF(x.n=3,@course_cancel,@course),NOW(),'PROVA DEV',x.label,
 CONCAT('qa-fac044-op-',LPAD(x.n,2,'0'),'@example.invalid'),
 CONCAT('QA44OP',LPAD(x.n,2,'0')),'Adreça fictícia DEV','08911','Badalona','000000000',
 @price,0,@base_idpag+x.n,'0','I',0,1,CONCAT(@tag,':',LPAD(x.n,2,'0')),0
FROM (
 SELECT 1 n,'Retorn total' label UNION ALL SELECT 2,'En tramitació'
 UNION ALL SELECT 3,'Anul·lació pendent' UNION ALL SELECT 4,'Incidència'
 UNION ALL SELECT 5,'Conservar diners' UNION ALL SELECT 6,'Cancel·lar retorn'
 UNION ALL SELECT 7,'Retorn parcial' UNION ALL SELECT 8,'Retorn completat'
) x WHERE @ready=1 ORDER BY x.n;
SET @ready=(@ready AND ROW_COUNT()=8);
SELECT @ready AS eight_rows_ok;
SELECT ID,IDPAG,DNI,NOM,COGNOMS,A_PAGAR,PAGAMENT,OBSERVACIONS
FROM inscripcions WHERE CURS IN (@course,@course_cancel) AND OBSERVACIONS LIKE CONCAT(@tag,':%') ORDER BY IDPAG;
-- Review: eight distinct rows, PAGAMENT=0, unique real ID/IDPAG, ready=1.
-- COMMIT only in same session if every statement succeeded. Otherwise ROLLBACK.
-- COMMIT;
-- ROLLBACK;
