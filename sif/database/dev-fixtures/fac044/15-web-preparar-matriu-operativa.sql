-- FAC-044 · DEV only. Creates ONLY unpaid individual WEB enrollments for native QA.
-- Run 10-web-preflight-operatiu.sql first. No payments, fiscal records, cases,
-- grants, evidence, ACK, catalogue changes, Moodle, email or flags are created.
-- Use a dedicated fresh connection; do not run inside another transaction.
-- Set exact edition(s) and confirm AFTER reviewing DEV mail/TPV/AEAT separation,
-- InnoDB schema, triggers and pausing competing legacy IDPAG writers.
USE web_dev;
-- Les columnes WEB són utf8mb4_unicode_ci; MySQL 8 pot aplicar 0900 a les variables.
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
-- Mode estricte només per aquesta connexió; no modifica el servidor global.
SET @fac044_previous_sql_mode=@@SESSION.sql_mode;
SET SESSION sql_mode=IF(FIND_IN_SET('STRICT_TRANS_TABLES',@@SESSION.sql_mode)>0
 OR FIND_IN_SET('STRICT_ALL_TABLES',@@SESSION.sql_mode)>0,
 @@SESSION.sql_mode,CONCAT_WS(',',NULLIF(@@SESSION.sql_mode,''),'STRICT_TRANS_TABLES'));
-- Diagnòstic de metadades amb schema explícit: no depèn de DATABASE()
-- dins de les consultes a information_schema.
SELECT DATABASE() AS selected_database,@@SESSION.sql_mode AS effective_sql_mode,
 (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='web_dev'
  AND TABLE_NAME IN ('curs','cursos','preu','inscripcions','respGrups','idpag_sequence')
  AND ENGINE='InnoDB') AS innodb_tables;
SET @confirm_preflight=0; -- Canviar a 1 només després de confirmar els prerequisits DEV i la pausa dels escriptors legacy.
-- ORDINARY / CANCELLATION / ALL; can prepare ordinary without a safe cancellation edition.
SET @segment='ALL';
SET @edition=_utf8mb4'' COLLATE utf8mb4_unicode_ci;         -- actual active, eligible ID_CURS for individual tests
SET @edition_cancel=_utf8mb4'' COLLATE utf8mb4_unicode_ci;  -- DIFFERENT active edition with ZERO unrelated enrollments
SET @tag=_utf8mb4'DEV-FAC044-MATRIU-20261227' COLLATE utf8mb4_unicode_ci;
SET @ready=0,@commit_ok=0,@inserted=0,@allocated=0,@base_idpag=NULL;
SET @ordinary=IF(@segment IN ('ORDINARY','ALL'),1,0),
    @cancel=IF(@segment IN ('CANCELLATION','ALL'),1,0);
SET @qty=18*@ordinary+6*@cancel;
-- Fresh consistent reads after the sequence lock also fence concurrent reruns.
SET TRANSACTION ISOLATION LEVEL READ COMMITTED;
START TRANSACTION;
SET @ready=IF(DATABASE()='web_dev' AND @confirm_preflight=1 AND @qty>0
 AND (@ordinary=0 OR @edition<>'') AND (@cancel=0 OR @edition_cancel<>'')
 AND (@ordinary=0 OR @cancel=0 OR @edition<>@edition_cancel)
 AND (FIND_IN_SET('STRICT_TRANS_TABLES',@@SESSION.sql_mode)>0
      OR FIND_IN_SET('STRICT_ALL_TABLES',@@SESSION.sql_mode)>0)
 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='web_dev'
      AND TABLE_NAME IN ('curs','cursos','preu','inscripcions','respGrups','idpag_sequence')
      AND ENGINE='InnoDB')=6
 AND EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='web_dev'
      AND TABLE_NAME='inscripcions' AND COLUMN_NAME='ID' AND EXTRA LIKE '%auto_increment%')
 AND (SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA='web_dev'
      AND TABLE_NAME='inscripcions') BETWEEN 1 AND 2000000000-@qty,1,0);
-- Resolve actual unique course and tariff (read/lock only).
-- Avoid SELECT ... INTO at top level (phpMyAdmin rewrote it with LIMIT).
-- No LIMIT 1: duplicates MUST fail closed, never choose an arbitrary edition.
SET @year=NULL,@month=NULL,@course=NULL,@price=NULL,@price_id=NULL,@ordinary_info=NULL;
SET @year_cancel=NULL,@month_cancel=NULL,@course_cancel=NULL,@price_cancel=NULL,@price_id_cancel=NULL,@cancel_info=NULL;
SET @ordinary_match_count=(SELECT COUNT(*) FROM web_dev.curs c JOIN web_dev.preu p ON p.ID=c.ID_PREU WHERE @ready=1 AND @ordinary=1 AND c.ID_CURS=(CONVERT(@edition USING utf8mb4) COLLATE utf8mb4_unicode_ci) AND c.ESTAT='1' AND p.IMPORT>0 AND c.`ANY` IS NOT NULL AND c.MES IS NOT NULL AND c.CURS IS NOT NULL AND (p.DATAI IS NULL OR p.DATAI<=NOW()) AND (p.DATAF IS NULL OR p.DATAF>=NOW()));
SET @ordinary_info=(SELECT JSON_OBJECT('edition',c.ID_CURS,'y',c.`ANY`,'m',c.MES,'c',c.CURS,'price',p.IMPORT,'price_id',p.ID) FROM web_dev.curs c JOIN web_dev.preu p ON p.ID=c.ID_PREU WHERE @ready=1 AND @ordinary=1 AND c.ID_CURS=(CONVERT(@edition USING utf8mb4) COLLATE utf8mb4_unicode_ci) AND c.ESTAT='1' AND p.IMPORT>0 AND c.`ANY` IS NOT NULL AND c.MES IS NOT NULL AND c.CURS IS NOT NULL AND (p.DATAI IS NULL OR p.DATAI<=NOW()) AND (p.DATAF IS NULL OR p.DATAF>=NOW()) AND @ordinary_match_count=1 FOR UPDATE);
SET @matched_edition=CONVERT(JSON_UNQUOTE(JSON_EXTRACT(@ordinary_info,'$.edition')) USING utf8mb4) COLLATE utf8mb4_unicode_ci,
 @year=CAST(JSON_UNQUOTE(JSON_EXTRACT(@ordinary_info,'$.y')) AS UNSIGNED),
 @month=CONVERT(JSON_UNQUOTE(JSON_EXTRACT(@ordinary_info,'$.m')) USING utf8mb4) COLLATE utf8mb4_unicode_ci,
 @course=CONVERT(JSON_UNQUOTE(JSON_EXTRACT(@ordinary_info,'$.c')) USING utf8mb4) COLLATE utf8mb4_unicode_ci,
 @price=CAST(JSON_UNQUOTE(JSON_EXTRACT(@ordinary_info,'$.price')) AS DECIMAL(20,6)),
 @price_id=CAST(JSON_UNQUOTE(JSON_EXTRACT(@ordinary_info,'$.price_id')) AS UNSIGNED);
SET @cancel_match_count=(SELECT COUNT(*) FROM web_dev.curs c JOIN web_dev.preu p ON p.ID=c.ID_PREU WHERE @ready=1 AND @cancel=1 AND c.ID_CURS=(CONVERT(@edition_cancel USING utf8mb4) COLLATE utf8mb4_unicode_ci) AND c.ESTAT='1' AND p.IMPORT>0 AND c.`ANY` IS NOT NULL AND c.MES IS NOT NULL AND c.CURS IS NOT NULL AND (p.DATAI IS NULL OR p.DATAI<=NOW()) AND (p.DATAF IS NULL OR p.DATAF>=NOW()));
SET @cancel_info=(SELECT JSON_OBJECT('edition',c.ID_CURS,'y',c.`ANY`,'m',c.MES,'c',c.CURS,'price',p.IMPORT,'price_id',p.ID) FROM web_dev.curs c JOIN web_dev.preu p ON p.ID=c.ID_PREU WHERE @ready=1 AND @cancel=1 AND c.ID_CURS=(CONVERT(@edition_cancel USING utf8mb4) COLLATE utf8mb4_unicode_ci) AND c.ESTAT='1' AND p.IMPORT>0 AND c.`ANY` IS NOT NULL AND c.MES IS NOT NULL AND c.CURS IS NOT NULL AND (p.DATAI IS NULL OR p.DATAI<=NOW()) AND (p.DATAF IS NULL OR p.DATAF>=NOW()) AND @cancel_match_count=1 FOR UPDATE);
SET @matched_edition_cancel=CONVERT(JSON_UNQUOTE(JSON_EXTRACT(@cancel_info,'$.edition')) USING utf8mb4) COLLATE utf8mb4_unicode_ci,
 @year_cancel=CAST(JSON_UNQUOTE(JSON_EXTRACT(@cancel_info,'$.y')) AS UNSIGNED),
 @month_cancel=CONVERT(JSON_UNQUOTE(JSON_EXTRACT(@cancel_info,'$.m')) USING utf8mb4) COLLATE utf8mb4_unicode_ci,
 @course_cancel=CONVERT(JSON_UNQUOTE(JSON_EXTRACT(@cancel_info,'$.c')) USING utf8mb4) COLLATE utf8mb4_unicode_ci,
 @price_cancel=CAST(JSON_UNQUOTE(JSON_EXTRACT(@cancel_info,'$.price')) AS DECIMAL(20,6)),
 @price_id_cancel=CAST(JSON_UNQUOTE(JSON_EXTRACT(@cancel_info,'$.price_id')) AS UNSIGNED);
SET @ready=IF(@ready=1 AND
 (@ordinary=0 OR (@ordinary_match_count=1 AND @matched_edition=@edition AND @year IS NOT NULL AND @month IS NOT NULL AND @course IS NOT NULL AND @price>0
  AND (SELECT COUNT(*) FROM curs WHERE `ANY`=@year AND MES=@month AND CURS=@course)=1
  AND EXISTS(SELECT 1 FROM cursos WHERE `ANY`=@year AND MES=@month AND CURS=@course AND ID_PREU=@price_id)
  AND NOT EXISTS(SELECT 1 FROM inscripcions WHERE `ANY`=@year AND MES=@month AND CURS=@course
    AND OBSERVACIONS LIKE CONCAT(@tag,':C%'))))
 AND (@cancel=0 OR (@cancel_match_count=1 AND @matched_edition_cancel=@edition_cancel AND @year_cancel IS NOT NULL AND @month_cancel IS NOT NULL AND @course_cancel IS NOT NULL AND @price_cancel>0
  AND (SELECT COUNT(*) FROM curs WHERE `ANY`=@year_cancel AND MES=@month_cancel AND CURS=@course_cancel)=1
  AND EXISTS(SELECT 1 FROM cursos WHERE `ANY`=@year_cancel AND MES=@month_cancel AND CURS=@course_cancel AND ID_PREU=@price_id_cancel)
  AND NOT EXISTS(SELECT 1 FROM inscripcions WHERE `ANY`=@year_cancel AND MES=@month_cancel AND CURS=@course_cancel)))
 AND (@ordinary=0 OR @cancel=0 OR NOT (@year=@year_cancel AND @month=@month_cancel AND @course=@course_cancel)),1,0);
-- Serialize both segments on existing canonical sequence. Check for duplicate
-- markers AFTER acquiring the sequence lock. Never re-use prior batches or IDs.
SET @base_idpag=(SELECT LAST_IDPAG FROM web_dev.idpag_sequence WHERE ID=1 AND @ready=1 FOR UPDATE);
SET @ready=IF(@ready=1 AND @base_idpag BETWEEN 0 AND 1999999999-@qty
 AND @base_idpag >= (SELECT COALESCE(MAX(IDPAG),0) FROM inscripcions)
 AND @base_idpag >= (SELECT COALESCE(MAX(IDPAG),0) FROM respGrups)
 AND NOT EXISTS(SELECT 1 FROM inscripcions
    WHERE (@ordinary=1 AND (DNI LIKE 'QA44MO%' OR CORREU LIKE 'qa44m-o%@example.invalid' OR OBSERVACIONS LIKE CONCAT(@tag,':O%')))
       OR (@cancel=1 AND (DNI LIKE 'QA44MC%' OR CORREU LIKE 'qa44m-c%@example.invalid' OR OBSERVACIONS LIKE CONCAT(@tag,':C%')))),1,0);
SELECT @ready AS preflight_ok,@qty AS target_rows,@base_idpag AS previous_idpag,
 @edition AS ordinary_edition,@ordinary_match_count AS ordinary_matches,@price AS ordinary_price,
 @edition_cancel AS cancellation_edition,@cancel_match_count AS cancellation_matches,@price_cancel AS cancellation_price;
-- Reserve monotonic IDPAG only if every precondition passed.
UPDATE idpag_sequence SET LAST_IDPAG=@base_idpag+@qty
WHERE ID=1 AND LAST_IDPAG=@base_idpag AND @ready=1;
SET @allocated=ROW_COUNT();
SET @ready=IF(@ready=1 AND @allocated=1,1,0);
-- QA locator is not a fiscal NIF. Provide an independently authorized DEV
-- fiscal identity to the normal payer/invoice flow; never invent fiscal data.
INSERT INTO inscripcions
 (`ANY`,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,TELEFON,
  A_PAGAR,PAGAMENT,IDPAG,`INSC CURS`,TIPUS_INSC,TIPUS_DESC,VALID_DESC,OBSERVACIONS,usuari)
SELECT IF(LEFT(x.code,1)='C',@year_cancel,@year),IF(LEFT(x.code,1)='C',@month_cancel,@month),
 IF(LEFT(x.code,1)='C',@course_cancel,@course),NOW(),'PROVA DEV',x.label,
 CONCAT('qa44m-',LOWER(x.code),'@example.invalid'),CONCAT('QA44M',x.code),
 'Adreca de prova DEV','08911','Badalona',0,
 IF(LEFT(x.code,1)='C',@price_cancel,@price),0,
 @base_idpag+CAST(SUBSTRING(x.code,2) AS UNSIGNED)+IF(LEFT(x.code,1)='C',18*@ordinary,0),
 '0','I',0,1,CONCAT(@tag,':',x.code),0
FROM (
SELECT 'O01' code, 'TPV total vincular' label
 UNION ALL SELECT 'O02','TPV total registrar'
 UNION ALL SELECT 'O03','TPV parcial i segon retorn'
 UNION ALL SELECT 'O04','Transferencia total vincular'
 UNION ALL SELECT 'O05','Transferencia total registrar'
 UNION ALL SELECT 'O06','Transferencia parcial i completada'
 UNION ALL SELECT 'O07','Marcar en tramitacio'
 UNION ALL SELECT 'O08','Incidencia i resolucio'
 UNION ALL SELECT 'O09','Cancelar retorn'
 UNION ALL SELECT 'O10','Afegir observacio'
 UNION ALL SELECT 'O11','Decisio autoritzar retorn'
 UNION ALL SELECT 'O12','Decisio autoritzar parcial'
 UNION ALL SELECT 'O13','Conservar diners'
 UNION ALL SELECT 'O14','Retorn i conservacio parcial'
 UNION ALL SELECT 'O15','Factura abans de pagar'
 UNION ALL SELECT 'O16','Diversos cobraments i arrels'
 UNION ALL SELECT 'O17','Rectificatives successives'
 UNION ALL SELECT 'O18','Petició pendent acreditada'
 UNION ALL SELECT 'C01','Canvi normal'
 UNION ALL SELECT 'C02','Canvi amb oferta 25'
 UNION ALL SELECT 'C03','Modificar opcio canvi'
 UNION ALL SELECT 'C04','Traspas amb romanent'
 UNION ALL SELECT 'C05','Traspas complet'
 UNION ALL SELECT 'C06','Anul lacio decidir retorn'
) x WHERE @ready=1 AND ((@ordinary=1 AND LEFT(x.code,1)='O') OR (@cancel=1 AND LEFT(x.code,1)='C'))
ORDER BY IF(LEFT(x.code,1)='O',0,1),x.code;
SET @inserted=ROW_COUNT();
-- Exact fresh rows and sequence, no paid amount or fiscal relation. The only
-- preparable terminal is COMMIT; on any failed precondition execute DO 0 and
-- the unconditional ROLLBACK below. No stored routine/DDL/extra grants.
SET @selected_rows=(SELECT COUNT(*) FROM inscripcions WHERE
   (@ordinary=1 AND OBSERVACIONS LIKE CONCAT(@tag,':O%')) OR
   (@cancel=1 AND OBSERVACIONS LIKE CONCAT(@tag,':C%')));
SET @valid_rows=(SELECT COUNT(DISTINCT IDPAG) FROM inscripcions
 WHERE ((@ordinary=1 AND OBSERVACIONS LIKE CONCAT(@tag,':O%')) OR
        (@cancel=1 AND OBSERVACIONS LIKE CONCAT(@tag,':C%')))
 AND ID>0 AND ID<2000000000 AND IDPAG BETWEEN @base_idpag+1 AND @base_idpag+@qty
 AND PAGAMENT=0 AND FACTURA_RELACIONADA IS NULL AND DATA_BAIXA IS NULL AND A_PAGAR>0);
SET @commit_ok=IF(@ready=1 AND @qty>0 AND @allocated=1 AND @inserted=@qty
 AND @selected_rows=@qty AND @valid_rows=@qty
 AND (SELECT LAST_IDPAG FROM idpag_sequence WHERE ID=1)=@base_idpag+@qty,1,0);
SET @finish=IF(@commit_ok=1,'COMMIT','DO 0');
PREPARE fac044_finish FROM @finish;
EXECUTE fac044_finish;
DEALLOCATE PREPARE fac044_finish;
ROLLBACK;
-- Re-read after the transaction, so intended COMMIT alone is not reported as
-- success if an execution/connection error prevented persistence.
SET @persisted=(SELECT COUNT(*) FROM inscripcions
 WHERE ((@ordinary=1 AND OBSERVACIONS LIKE CONCAT(@tag,':O%')) OR
        (@cancel=1 AND OBSERVACIONS LIKE CONCAT(@tag,':C%')))
 AND ID>0 AND ID<2000000000 AND IDPAG BETWEEN @base_idpag+1 AND @base_idpag+@qty
 AND PAGAMENT=0 AND FACTURA_RELACIONADA IS NULL AND DATA_BAIXA IS NULL AND A_PAGAR>0);
SET @committed=IF(@commit_ok=1 AND @persisted=@qty,1,0);
SELECT @committed AS committed,@commit_ok AS commit_requested,@inserted AS inserted_rows,@persisted AS persisted_rows,@qty AS expected_rows,
 IF(@committed=1,'MATRICULES_IMPAGADES_PREPARADES','NO_CONFIRMACIO_REVISAR_PREFLIGHT') AS result;
SELECT SUBSTRING_INDEX(OBSERVACIONS,':',-1) AS scenario,ID,IDPAG,DNI,NOM,COGNOMS,`ANY`,MES,CURS,A_PAGAR,PAGAMENT,FACTURA_RELACIONADA
FROM inscripcions WHERE OBSERVACIONS LIKE CONCAT(@tag,':%') ORDER BY scenario;

-- Restaura el mode de la sessió original (no afecta cap altra connexió).
SET SESSION sql_mode=@fac044_previous_sql_mode;
