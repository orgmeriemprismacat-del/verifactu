-- Read-only. Run on web_dev after 15 and any native payment/academic actions.
-- Share only the generated manifest of actual IDs with the SIF diagnostic;
-- no cross-DB joins, no PII, no bank reference and no guessed scope.
USE web_dev;
SET @tag='DEV-FAC044-MATRIU-20261227';
SELECT DATABASE() AS selected_database;
SELECT SUBSTRING_INDEX(i.OBSERVACIONS,':',-1) AS scenario,i.ID,i.IDPAG,i.DNI,
 i.`ANY`,i.MES,i.CURS,i.A_PAGAR,i.PAGAMENT,i.DATA_BAIXA,i.FACTURA_RELACIONADA,
 CASE WHEN i.DATA_BAIXA IS NOT NULL THEN 'BAIXA_WEB'
      WHEN i.PAGAMENT>0 THEN 'COBRAMENT_PROJECTAT_NO_ACREDITA_BANC'
      WHEN i.FACTURA_RELACIONADA IS NOT NULL THEN 'VINCLE_FISCAL_WEB'
      ELSE 'MATRICULA_IMPAGADA' END AS web_status
FROM inscripcions i WHERE DATABASE()='web_dev' AND i.OBSERVACIONS LIKE CONCAT(@tag,':%')
ORDER BY scenario;
-- Before cancelling an entire edition, only C01..C06 may be present there.
SELECT DISTINCT c.ID_CURS,c.`ANY`,c.MES,c.CURS,c.ESTAT,
 (SELECT COUNT(*) FROM inscripcions i WHERE i.`ANY`=c.`ANY` AND i.MES=c.MES AND i.CURS=c.CURS
  AND COALESCE(i.OBSERVACIONS,'') NOT LIKE CONCAT(@tag,':C%')) AS unrelated_enrollments,
 (SELECT COUNT(*) FROM inscripcions i WHERE i.`ANY`=c.`ANY` AND i.MES=c.MES AND i.CURS=c.CURS
  AND i.OBSERVACIONS LIKE CONCAT(@tag,':C%')) AS matrix_enrollments
FROM curs c JOIN inscripcions i ON i.`ANY`=c.`ANY` AND i.MES=c.MES AND i.CURS=c.CURS
WHERE DATABASE()='web_dev' AND i.OBSERVACIONS LIKE CONCAT(@tag,':C%');
-- Copy the exact JSON value as @manifest in 17. Revalidate each ID in the
-- authorized application. An empty array or duplicates do not authorize a case.
SELECT COALESCE(JSON_ARRAYAGG(JSON_OBJECT('scenario',SUBSTRING_INDEX(OBSERVACIONS,':',-1),'id_insc',ID,'idpag',IDPAG)),JSON_ARRAY()) AS sif_manifest
FROM inscripcions WHERE DATABASE()='web_dev' AND OBSERVACIONS LIKE CONCAT(@tag,':%');
