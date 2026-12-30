-- CUR-011 · Native MySQL fixture test (WEB DEV only).
-- Execute as ONE statement in phpMyAdmin with web_dev selected.
-- CTEs inscripcions/informacio shadow the real table names for this statement.
-- No stored rows, no DDL, no DML, no configuration changes.
-- Reader blocks must match CourseDuplicateReader::sql(), except bound offsets.
WITH RECURSIVE
seq(n) AS (SELECT 0 UNION ALL SELECT n+1 FROM seq WHERE n<52),
inscripcions(ID,`ANY`,MES,CURS,DNI,CORREU,DATA_INSC,`INSC CURS`,A_PAGAR,PAGAMENT,GENERAT,COMENTARIS,usuari) AS (
    SELECT 1, 2026, 12, 'C1', 'A1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '0', 60, 0, 0, '', 'A1'
    UNION ALL
    SELECT 2, 2026, 12, 'C1', 'A1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, '', 'A1'
    UNION ALL
    SELECT 3, 2026, 12, 'C2', 'B1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, '', 'B1'
    UNION ALL
    SELECT 4, 2026, 12, 'C2', 'B1-old', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 120 DAY),'10:00:00'), '1', 60, 60, 1, '', 'B1-old'
    UNION ALL
    SELECT 5, 2026, 12, 'DERIVED', 'D1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, '', 'D1'
    UNION ALL
    SELECT 6, 2026, 12, 'BASE', 'D1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 120 DAY),'10:00:00'), '1', 60, 60, 1, '', 'D1'
    UNION ALL
    SELECT 21, 2026, 12, 'DERIVED', 'D1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 120 DAY),'10:00:00'), '1', 60, 60, 0, '', 'D1'
    UNION ALL
    SELECT 7, 2026, 12, 'C3', 'E1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, 'REVISAT DUPLICAT', 'E1'
    UNION ALL
    SELECT 8, 2026, 12, 'C3', 'E1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, '', 'E1'
    UNION ALL
    SELECT 9, 2026, 12, 'C4', 'F1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, NULL, 'F1'
    UNION ALL
    SELECT 10, 2026, 12, 'C4', 'F1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, '', 'F1'
    UNION ALL
    SELECT 11, 2026, 12, 'C5', '', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, '', ''
    UNION ALL
    SELECT 12, 2026, 12, 'C5', '', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 120 DAY),'10:00:00'), '1', 60, 60, 0, '', ''
    UNION ALL
    SELECT 13, 2026, 12, 'C6', 'G%', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, '', 'G%'
    UNION ALL
    SELECT 14, 2026, 12, 'C6', 'GXYZ', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, '', 'GXYZ'
    UNION ALL
    SELECT 15, 2026, 12, 'C7', 'H1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, NULL, 0, '', 'H1'
    UNION ALL
    SELECT 16, 2026, 12, 'C7', 'H1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 120 DAY),'10:00:00'), '1', 60, 60, 0, '', 'H1'
    UNION ALL
    SELECT 17, 2026, 12, 'INACTIVE', 'D1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, '', 'D1'
    UNION ALL
    SELECT 18, 2026, 12, 'C8', 'I1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), 'X', 60, 60, 0, '', 'I1'
    UNION ALL
    SELECT 19, 2026, 12, 'C8', 'I1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, '', 'I1'
    UNION ALL
    SELECT 20, 2026, 12, 'C9', 'J1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 30 DAY),'00:00:00'), '1', 60, 60, 0, '', 'J1'
    UNION ALL
    SELECT 22, 2026, 12, 'C9', 'J1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 31 DAY),'23:59:59'), '1', 60, 60, 0, '', 'J1'
    UNION ALL
    SELECT 23, 2026, 12, 'C2', 'B1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 120 DAY),'10:00:00'), '1', 60, 60, 0, '', 'B1'
    UNION ALL
    SELECT 24, 2026, 12, 'C10', 'K1-new', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, '', 'K1'
    UNION ALL
    SELECT 25, 2026, 12, 'C10', 'K1-old', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 120 DAY),'10:00:00'), '1', 60, 60, 1, '', 'K1-old'
    UNION ALL
    SELECT 26, 2026, 12, 'C11', 'U_1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, '', 'U_1'
    UNION ALL
    SELECT 27, 2026, 12, 'C11', 'UA1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, '', 'UA1'
    UNION ALL
    SELECT 28, 2026, 12, 'C12', 'V!1', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, '', 'V!1'
    UNION ALL
    SELECT 29, 2026, 12, 'C12', 'V!1-extra', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 120 DAY),'10:00:00'), '1', 60, 60, 0, '', 'V!1-extra'
    UNION ALL
    SELECT 30, 2026, 12, 'SOLO', 'Z-SOLO', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, '', 'Z-SOLO'
    UNION ALL
    SELECT 100+n, 2026, 12, 'CPAGE', 'ZZ-PAGE', 'fixture@example.invalid', TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 1 DAY),'10:00:00'), '1', 60, 60, 0, '', 'ZZ-PAGE' FROM seq
),
informacio(CODI_CURS, DERIVA, ESTAT) AS (
    SELECT 'DERIVED','BASE',1 UNION ALL SELECT 'INACTIVE','BASE',0
),
page1 AS (
/* CUR011_READER_PAGE1_BEGIN */
SELECT q.id,q.any_curs,q.mes,q.curs,q.dni,q.correu,q.data_insc,
       q.estat,q.a_pagar,q.pagament,q.pendent,q.motiu
FROM (
    SELECT i.ID AS id,i.`ANY` AS any_curs,i.MES AS mes,i.CURS AS curs,
           i.DNI AS dni,i.CORREU AS correu,i.DATA_INSC AS data_insc,
           i.`INSC CURS` AS estat,i.A_PAGAR AS a_pagar,i.PAGAMENT AS pagament,
           CASE WHEN i.A_PAGAR > COALESCE(i.PAGAMENT, 0) THEN 1 ELSE 0 END AS pendent,
           CASE
             WHEN COALESCE(i.usuari,'') <> '' AND EXISTS (
                 SELECT 1 FROM inscripcions p
                 WHERE p.ID <> i.ID AND p.CURS=i.CURS AND p.GENERAT=1
                   AND p.DNI LIKE CONCAT(REPLACE(REPLACE(REPLACE(i.usuari,'!','!!'),'%','!%'),'_','!_'),'%') ESCAPE '!'
             ) THEN 'REALITZAT'
             WHEN COALESCE(i.usuari,'') <> '' AND EXISTS (
                 SELECT 1 FROM inscripcions p
                 WHERE p.ID <> i.ID AND p.GENERAT=1
                   AND p.CURS=(SELECT d.DERIVA FROM informacio d
                               WHERE d.CODI_CURS=i.CURS AND d.ESTAT=1 LIMIT 1)
                   AND p.CURS <> ''
                   AND p.DNI LIKE CONCAT(REPLACE(REPLACE(REPLACE(i.usuari,'!','!!'),'%','!%'),'_','!_'),'%') ESCAPE '!'
             ) THEN 'DERIVAT'
             WHEN COALESCE(i.DNI,'') <> '' AND EXISTS (
                 SELECT 1 FROM inscripcions p
                 WHERE p.ID <> i.ID AND p.CURS=i.CURS
                   AND p.`INSC CURS` IN ('0','1')
                   AND p.COMENTARIS NOT LIKE '%REVISAT DUPLICAT%'
                   AND p.DNI LIKE CONCAT(REPLACE(REPLACE(REPLACE(i.DNI,'!','!!'),'%','!%'),'_','!_'),'%') ESCAPE '!'
             ) THEN 'DUPLICAT'
             ELSE NULL
           END AS motiu
    FROM inscripcions i
    WHERE i.DATA_INSC >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
      AND i.`INSC CURS` IN ('0','1')
      AND i.COMENTARIS NOT LIKE '%REVISAT DUPLICAT%'
) q
WHERE q.motiu IS NOT NULL
ORDER BY q.dni,q.curs,q.data_insc DESC,q.id DESC
LIMIT 51 OFFSET 0
/* CUR011_READER_PAGE1_END */
),
page2 AS (
/* CUR011_READER_PAGE2_BEGIN */
SELECT q.id,q.any_curs,q.mes,q.curs,q.dni,q.correu,q.data_insc,
       q.estat,q.a_pagar,q.pagament,q.pendent,q.motiu
FROM (
    SELECT i.ID AS id,i.`ANY` AS any_curs,i.MES AS mes,i.CURS AS curs,
           i.DNI AS dni,i.CORREU AS correu,i.DATA_INSC AS data_insc,
           i.`INSC CURS` AS estat,i.A_PAGAR AS a_pagar,i.PAGAMENT AS pagament,
           CASE WHEN i.A_PAGAR > COALESCE(i.PAGAMENT, 0) THEN 1 ELSE 0 END AS pendent,
           CASE
             WHEN COALESCE(i.usuari,'') <> '' AND EXISTS (
                 SELECT 1 FROM inscripcions p
                 WHERE p.ID <> i.ID AND p.CURS=i.CURS AND p.GENERAT=1
                   AND p.DNI LIKE CONCAT(REPLACE(REPLACE(REPLACE(i.usuari,'!','!!'),'%','!%'),'_','!_'),'%') ESCAPE '!'
             ) THEN 'REALITZAT'
             WHEN COALESCE(i.usuari,'') <> '' AND EXISTS (
                 SELECT 1 FROM inscripcions p
                 WHERE p.ID <> i.ID AND p.GENERAT=1
                   AND p.CURS=(SELECT d.DERIVA FROM informacio d
                               WHERE d.CODI_CURS=i.CURS AND d.ESTAT=1 LIMIT 1)
                   AND p.CURS <> ''
                   AND p.DNI LIKE CONCAT(REPLACE(REPLACE(REPLACE(i.usuari,'!','!!'),'%','!%'),'_','!_'),'%') ESCAPE '!'
             ) THEN 'DERIVAT'
             WHEN COALESCE(i.DNI,'') <> '' AND EXISTS (
                 SELECT 1 FROM inscripcions p
                 WHERE p.ID <> i.ID AND p.CURS=i.CURS
                   AND p.`INSC CURS` IN ('0','1')
                   AND p.COMENTARIS NOT LIKE '%REVISAT DUPLICAT%'
                   AND p.DNI LIKE CONCAT(REPLACE(REPLACE(REPLACE(i.DNI,'!','!!'),'%','!%'),'_','!_'),'%') ESCAPE '!'
             ) THEN 'DUPLICAT'
             ELSE NULL
           END AS motiu
    FROM inscripcions i
    WHERE i.DATA_INSC >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
      AND i.`INSC CURS` IN ('0','1')
      AND i.COMENTARIS NOT LIKE '%REVISAT DUPLICAT%'
) q
WHERE q.motiu IS NOT NULL
ORDER BY q.dni,q.curs,q.data_insc DESC,q.id DESC
LIMIT 51 OFFSET 50
/* CUR011_READER_PAGE2_END */
),
detected AS (SELECT * FROM page1 UNION DISTINCT SELECT * FROM page2),
checks AS (
    SELECT '01_DUPLICAT' AS prova, COALESCE((SELECT GROUP_CONCAT(id ORDER BY id SEPARATOR ',') FROM detected WHERE id < 100 AND motiu='DUPLICAT'),'') AS resultat, '1,2,15,20,28' AS esperat
    UNION ALL
    SELECT '02_REALITZAT_PRIORITARI' AS prova, COALESCE((SELECT GROUP_CONCAT(id ORDER BY id SEPARATOR ',') FROM detected WHERE id < 100 AND motiu='REALITZAT'),'') AS resultat, '3,24' AS esperat
    UNION ALL
    SELECT '03_DERIVAT_PRIORITARI' AS prova, COALESCE((SELECT GROUP_CONCAT(id ORDER BY id SEPARATOR ',') FROM detected WHERE id < 100 AND motiu='DERIVAT'),'') AS resultat, '5' AS esperat
    UNION ALL
    SELECT '04_MARCADOR_REVISAT' AS prova, CAST((SELECT COUNT(*) FROM detected WHERE id IN (7,8)) AS CHAR) AS resultat, '0' AS esperat
    UNION ALL
    SELECT '05_COMENTARIS_NULL' AS prova, CAST((SELECT COUNT(*) FROM detected WHERE id IN (9,10)) AS CHAR) AS resultat, '0' AS esperat
    UNION ALL
    SELECT '06_IDENTITAT_BUIDA_I_SOLO' AS prova, CAST((SELECT COUNT(*) FROM detected WHERE id IN (11,12,30)) AS CHAR) AS resultat, '0' AS esperat
    UNION ALL
    SELECT '07_LIKE_LITERAL' AS prova, COALESCE((SELECT GROUP_CONCAT(id ORDER BY id SEPARATOR ',') FROM detected WHERE id IN (13,14,26,27,28,29)),'') AS resultat, '28' AS esperat
    UNION ALL
    SELECT '08_DERIVA_INACTIU' AS prova, CAST((SELECT COUNT(*) FROM detected WHERE id=17) AS CHAR) AS resultat, '0' AS esperat
    UNION ALL
    SELECT '09_ESTATS_EXCLOSOS' AS prova, CAST((SELECT COUNT(*) FROM detected WHERE id IN (18,19)) AS CHAR) AS resultat, '0' AS esperat
    UNION ALL
    SELECT '10_LIMIT_30_DIES' AS prova, COALESCE((SELECT GROUP_CONCAT(id ORDER BY id SEPARATOR ',') FROM detected WHERE id IN (20,22)),'') AS resultat, '20' AS esperat
    UNION ALL
    SELECT '11_ANTIC_NO_ES_CANDIDAT' AS prova, CAST((SELECT COUNT(*) FROM detected WHERE id IN (4,6,16,21,23,25)) AS CHAR) AS resultat, '0' AS esperat
    UNION ALL
    SELECT '12_ESTATS_I_PAGAMENT' AS prova, COALESCE((SELECT GROUP_CONCAT(CONCAT(id,':',estat,':',pendent) ORDER BY id SEPARATOR ',') FROM detected WHERE id IN (1,2)),'') AS resultat, '1:0:1,2:1:0' AS esperat
    UNION ALL
    SELECT '13_IMPORTS_WEB' AS prova, COALESCE((SELECT GROUP_CONCAT(CONCAT(id,':',a_pagar,':',pagament) ORDER BY id SEPARATOR ',') FROM detected WHERE id IN (1,2)),'') AS resultat, '1:60:0,2:60:60' AS esperat
    UNION ALL
    SELECT '14_PAGINA_1_51' AS prova, CAST((SELECT COUNT(*) FROM page1) AS CHAR) AS resultat, '51' AS esperat
    UNION ALL
    SELECT '15_PAGINA_2_11' AS prova, CAST((SELECT COUNT(*) FROM page2) AS CHAR) AS resultat, '11' AS esperat
    UNION ALL
    SELECT '16_ORDRE_PAGINA_1' AS prova, (SELECT GROUP_CONCAT(id ORDER BY dni,curs,data_insc DESC,id DESC SEPARATOR ',') FROM page1) AS resultat, '2,1,3,5,15,20,24,28,152,151,150,149,148,147,146,145,144,143,142,141,140,139,138,137,136,135,134,133,132,131,130,129,128,127,126,125,124,123,122,121,120,119,118,117,116,115,114,113,112,111,110' AS esperat
    UNION ALL
    SELECT '17_ORDRE_PAGINA_2' AS prova, (SELECT GROUP_CONCAT(id ORDER BY dni,curs,data_insc DESC,id DESC SEPARATOR ',') FROM page2) AS resultat, '110,109,108,107,106,105,104,103,102,101,100' AS esperat
    UNION ALL
    SELECT '18_SOLAPAMENT_SENTINELLA' AS prova, COALESCE((SELECT GROUP_CONCAT(p1.id ORDER BY p1.id SEPARATOR ',') FROM page1 p1 JOIN page2 p2 ON p2.id=p1.id),'') AS resultat, '110' AS esperat
    UNION ALL
    SELECT '19_TOTAL_SENSE_DUPLICAR' AS prova, CAST((SELECT COUNT(*) FROM detected) AS CHAR) AS resultat, '61' AS esperat
    UNION ALL
    SELECT '20_EXACTITUD_VARIANTS' AS prova, COALESCE((SELECT GROUP_CONCAT(CONCAT(id,':',motiu) ORDER BY id SEPARATOR ',') FROM detected WHERE id < 100),'') AS resultat, '1:DUPLICAT,2:DUPLICAT,3:REALITZAT,5:DERIVAT,15:DUPLICAT,20:DUPLICAT,24:REALITZAT,28:DUPLICAT' AS esperat
    UNION ALL
    SELECT '21_NULL_PAGAMENT' AS prova, COALESCE((SELECT CONCAT('paid=',COALESCE(CAST(pagament AS CHAR),'NULL'),':pending=',pendent) FROM detected WHERE id=15),'') AS resultat, 'paid=NULL:pending=1' AS esperat
)
SELECT DATABASE() AS esquema, VERSION() AS motor, prova,
       CASE WHEN DATABASE() IS NULL OR DATABASE() <> 'web_dev' THEN 'WRONG_DATABASE'
            WHEN resultat = esperat THEN 'PASS' ELSE 'FAIL' END AS estat,
       resultat, esperat
FROM checks
ORDER BY prova;
