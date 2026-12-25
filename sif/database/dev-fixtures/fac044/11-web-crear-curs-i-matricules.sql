-- FAC044: real WEB tables, synthetic independent operational batch.
-- Legacy filename kept for existing links: NO course or price INSERT/UPDATE.
-- Inspect 10-web-preflight-operatiu.sql first. Stop the WEB/INTRA IDPAG writers
-- while allocating (legacy writers might still use MAX+1).
-- DEV mail/TPV/AEAT/test transport must be independently verified; no flags changed.
USE web_dev;
SET NAMES utf8mb4;
SET @confirm_preflight=0; -- set to 1 only after reviewing all preconditions
-- Paste existing exact ID_CURS values returned by 10. Leave empty to abort.
SET @edition='';
SET @edition_cancel=''; -- separate active edition with zero existing enrollments
SET @tag='DEV-FAC044-OPERATIU-20261225';

START TRANSACTION;
SET @ready=(DATABASE()='web_dev' AND @confirm_preflight=1);
-- Fail closed if migrated InnoDB schema/normal-range identifiers are unavailable.
SET @ready=(@ready AND
 (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('curs','cursos','preu','inscripcions','respGrups','idpag_sequence') AND ENGINE='InnoDB')=6);
SET @ready=(@ready AND EXISTS(SELECT 1 FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' AND COLUMN_NAME='ID' AND EXTRA LIKE '%auto_increment%')
 AND (SELECT AUTO_INCREMENT FROM information_schema.TABLES
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions') BETWEEN 1 AND 2000000000);
-- Resolve course identity AND tariff from actual WEB, never write catalogue.
SET @year=NULL,@month=NULL,@course=NULL,@price=NULL,@price_id=NULL;
SET @year_cancel=NULL,@month_cancel=NULL,@course_cancel=NULL,@price_cancel=NULL,@price_id_cancel=NULL;
SELECT c.`ANY`,c.MES,c.CURS,p.IMPORT,p.ID
 INTO @year,@month,@course,@price,@price_id
FROM curs c JOIN preu p ON p.ID=c.ID_PREU
WHERE c.ID_CURS=@edition AND c.ESTAT='1' AND p.IMPORT>0
 AND (p.DATAI IS NULL OR p.DATAI<=NOW()) AND (p.DATAF IS NULL OR p.DATAF>=NOW())
 AND @ready=1 FOR UPDATE;
SELECT c.`ANY`,c.MES,c.CURS,p.IMPORT,p.ID
 INTO @year_cancel,@month_cancel,@course_cancel,@price_cancel,@price_id_cancel
FROM curs c JOIN preu p ON p.ID=c.ID_PREU
WHERE c.ID_CURS=@edition_cancel AND c.ESTAT='1' AND p.IMPORT>0
 AND (p.DATAI IS NULL OR p.DATAI<=NOW()) AND (p.DATAF IS NULL OR p.DATAF>=NOW())
 AND @ready=1 FOR UPDATE;
SET @ready=(@ready AND @edition<>'' AND @edition_cancel<>'' AND @edition<>@edition_cancel
 AND @year IS NOT NULL AND @month IS NOT NULL AND @course IS NOT NULL AND @price>0
 AND @year_cancel IS NOT NULL AND @month_cancel IS NOT NULL AND @course_cancel IS NOT NULL AND @price_cancel>0
 AND NOT (@year=@year_cancel AND @month=@month_cancel AND @course=@course_cancel)
 AND (SELECT COUNT(*) FROM curs WHERE `ANY`=@year AND MES=@month AND CURS=@course)=1
 AND (SELECT COUNT(*) FROM curs WHERE `ANY`=@year_cancel AND MES=@month_cancel AND CURS=@course_cancel)=1
 AND EXISTS(SELECT 1 FROM cursos WHERE `ANY`=@year AND MES=@month AND CURS=@course AND ID_PREU=@price_id)
 AND EXISTS(SELECT 1 FROM cursos WHERE `ANY`=@year_cancel AND MES=@month_cancel AND CURS=@course_cancel AND ID_PREU=@price_id_cancel)
 AND NOT EXISTS(SELECT 1 FROM inscripcions WHERE `ANY`=@year_cancel AND MES=@month_cancel AND CURS=@course_cancel)
 AND NOT EXISTS(SELECT 1 FROM inscripcions WHERE DNI LIKE 'QA44OP%' OR CORREU LIKE 'qa-fac044-op-%@example.invalid'
  OR OBSERVACIONS LIKE CONCAT(@tag,':%')));
SET @base_idpag=NULL;
SELECT LAST_IDPAG INTO @base_idpag FROM idpag_sequence WHERE ID=1 FOR UPDATE;
SET @ready=(@ready AND @base_idpag IS NOT NULL AND @base_idpag BETWEEN 0 AND 1999999992
 AND @base_idpag >= (SELECT COALESCE(MAX(IDPAG),0) FROM inscripcions)
 AND @base_idpag >= (SELECT COALESCE(MAX(IDPAG),0) FROM respGrups));
SELECT @ready AS preflight_ok,@base_idpag AS previous_idpag,@edition AS ordinary_edition,@price AS ordinary_price,
 @edition_cancel AS cancellation_edition,@price_cancel AS cancellation_price;
-- Existing idpag_sequence only: allocate monotonically; never reset.
UPDATE idpag_sequence SET LAST_IDPAG=@base_idpag+8
WHERE ID=1 AND LAST_IDPAG=@base_idpag AND @ready=1;
SET @ready=(@ready AND ROW_COUNT()=1);

-- Eight ordinary individual course enrollments; ID is AUTO_INCREMENT.
-- No amount has yet been collected; SIF must create actual DEV test charges.
-- DNI is a synthetic locator, NOT a valid fiscal NIF; fiscal buyer identity
-- must be provided through the existing authorized DEV invoice flow.
INSERT INTO inscripcions
 (`ANY`,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,TELEFON,
  A_PAGAR,PAGAMENT,IDPAG,`INSC CURS`,TIPUS_INSC,TIPUS_DESC,VALID_DESC,OBSERVACIONS,usuari)
SELECT IF(x.n=3,@year_cancel,@year),IF(x.n=3,@month_cancel,@month),IF(x.n=3,@course_cancel,@course),NOW(),'PROVA DEV',x.label,
 CONCAT('qa-fac044-op-',LPAD(x.n,2,'0'),'@example.invalid'),
 CONCAT('QA44OP',LPAD(x.n,2,'0')),'Adreça fictícia DEV','08911','Badalona','000000000',
 IF(x.n=3,@price_cancel,@price),0,@base_idpag+x.n,'0','I',0,1,CONCAT(@tag,':',LPAD(x.n,2,'0')),0
FROM (
 SELECT 1 n,'Retorn total' label UNION ALL SELECT 2,'En tramitació'
 UNION ALL SELECT 3,'Anul·lació pendent' UNION ALL SELECT 4,'Incidència'
 UNION ALL SELECT 5,'Conservar diners' UNION ALL SELECT 6,'Cancel·lar retorn'
 UNION ALL SELECT 7,'Retorn parcial' UNION ALL SELECT 8,'Retorn completat'
) x WHERE @ready=1 ORDER BY x.n;
SET @ready=(@ready AND ROW_COUNT()=8);
SELECT @ready AS eight_rows_ok;
SELECT ID,IDPAG,DNI,NOM,COGNOMS,`ANY`,MES,CURS,A_PAGAR,PAGAMENT,OBSERVACIONS
FROM inscripcions WHERE OBSERVACIONS LIKE CONCAT(@tag,':%') ORDER BY IDPAG;
-- Review: eight distinct rows, PAGAMENT=0, unique real ID/IDPAG, ready=1.
-- COMMIT only in same session if every statement succeeded. Otherwise ROLLBACK.
-- COMMIT;
-- ROLLBACK;
