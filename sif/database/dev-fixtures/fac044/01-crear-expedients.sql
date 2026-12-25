-- FAC-044 · DEV exclusivament. No s'executa en desplegaments.
-- Llegiu README i feu el preflight WEB abans de canviar el 0 a 1.
-- No crea factures, devolucions, assentaments d'ACK, cues, notificacions ni flags.
USE sif_dev;
SET NAMES utf8mb4;
SET @actor = 'meriem_developer'; -- usuari exacte de sessió; només lectura
SET @web_ids_lliures = 0; -- CANVIEU A 1 només després de 00-preflight-web.sql
DROP TEMPORARY TABLE IF EXISTS fac044_seed;
CREATE TEMPORARY TABLE fac044_seed (
 n INT PRIMARY KEY, case_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
 lot_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
 payment_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
 enrollment_id BIGINT, state VARCHAR(24), requested BIGINT, authorized BIGINT,
 confirmed BIGINT, reserved BIGINT, version INT, origin VARCHAR(40), label VARCHAR(130)
);
INSERT INTO fac044_seed VALUES
(1,'fac04400-2026-4dec-8000-000000000001','fac04401-2026-4dec-8000-000000000001','fac04402-2026-4dec-8000-000000000001',2147006001,'AUTHORIZED',10000,10000,0,10000,1,'Baixa','Retorn total autoritzat'),
(2,'fac04400-2026-4dec-8000-000000000002','fac04401-2026-4dec-8000-000000000002','fac04402-2026-4dec-8000-000000000002',2147006002,'IN_PROGRESS',8500,8500,0,8500,2,'Baixa','En tramitació'),
(3,'fac04400-2026-4dec-8000-000000000003','fac04401-2026-4dec-8000-000000000003','fac04402-2026-4dec-8000-000000000003',2147006003,'DECISION_REQUIRED',12000,0,0,12000,1,'Anul·lació de curs','Anul·lació pendent de decidir'),
(4,'fac04400-2026-4dec-8000-000000000004','fac04401-2026-4dec-8000-000000000004','fac04402-2026-4dec-8000-000000000004',2147006004,'REVIEW',6500,6500,0,6500,2,'Baixa','Incidència oberta'),
(5,'fac04400-2026-4dec-8000-000000000005','fac04401-2026-4dec-8000-000000000005','fac04402-2026-4dec-8000-000000000005',2147006005,'CANCELLED',7500,0,0,0,2,'Baixa','Decisió resolta sense retorn'),
(6,'fac04400-2026-4dec-8000-000000000006','fac04401-2026-4dec-8000-000000000006','fac04402-2026-4dec-8000-000000000006',2147006006,'AUTHORIZED',9000,9000,0,9000,1,'Baixa','Segon retorn autoritzat'),
(7,'fac04400-2026-4dec-8000-000000000007','fac04401-2026-4dec-8000-000000000007','fac04402-2026-4dec-8000-000000000007',2147006007,'REQUESTED',4500,0,0,0,1,'Baixa','Pendent d’autorització'),
(8,'fac04400-2026-4dec-8000-000000000008','fac04401-2026-4dec-8000-000000000008','fac04402-2026-4dec-8000-000000000008',2147006008,'ENTITLEMENT_REVIEW',0,0,0,0,1,'Anul·lació de curs','REGAL pendent de decidir'),
(9,'fac04400-2026-4dec-8000-000000000009','fac04401-2026-4dec-8000-000000000009','fac04402-2026-4dec-8000-000000000009',2147006009,'PARTIAL',10000,10000,4000,6000,2,'Baixa','NEGATIU: parcial sense prova de conciliació'),
(10,'fac04400-2026-4dec-8000-000000000010','fac04401-2026-4dec-8000-000000000010','fac04402-2026-4dec-8000-000000000010',2147006010,'COMPLETED',5000,5000,5000,0,2,'Baixa','NEGATIU: complet sense prova de conciliació'),
(11,'fac04400-2026-4dec-8000-000000000011','fac04401-2026-4dec-8000-000000000011','fac04402-2026-4dec-8000-000000000011',2147006011,'FISCAL_REVIEW',0,0,0,0,1,'Anul·lació de curs','NEGATIU: revisió fiscal sense factura');
START TRANSACTION;
-- No sobreescriptura ni reutilització de matrícules o identitats. Si hi ha col·lisió, zero files.
SET @ready = (DATABASE()='sif_dev' AND @web_ids_lliures=1 AND LENGTH(TRIM(@actor)) BETWEEN 1 AND 480);
SET @ready = (@ready AND NOT EXISTS (SELECT 1 FROM pending_refund_case c JOIN fac044_seed s ON c.case_id=s.case_id
    OR c.origin_key=UNHEX(SHA2(CONCAT('DEV-FAC044-20261225:',s.n),256))
    OR JSON_CONTAINS(c.display_json,CAST(s.enrollment_id AS JSON),'$.enrollment_ids')));
SET @ready = (@ready AND NOT EXISTS (SELECT 1 FROM pending_refund_lot l JOIN fac044_seed s ON l.lot_uuid=s.lot_id OR l.enrollment_id=s.enrollment_id));
SET @ready = (@ready AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement m JOIN fac044_seed s ON m.UUID_MOVEMENT=s.lot_id
    OR m.ID_INSC_ORIGEN=s.enrollment_id OR m.ID_INSC_DESTI=s.enrollment_id
    OR m.IDEMPOTENCY_KEY=CONCAT('DEV-FAC044-20261225:lot:',s.n)));
SET @ready = (@ready AND NOT EXISTS (SELECT 1 FROM payment_transaction p JOIN fac044_seed s ON p.UUID_PAYMENT=s.payment_id
    OR p.IDPAG=s.enrollment_id OR p.IDEMPOTENCY_KEY=CONCAT('DEV-FAC044-20261225:charge:',s.n)));
SET @ready = (@ready AND NOT EXISTS (SELECT 1 FROM fact_rels f JOIN fac044_seed s ON f.SOURCE_ID=s.enrollment_id OR f.IDPAG=s.enrollment_id));
SELECT @ready AS preflight_ok; -- ha de ser 1
-- Arrels econòmiques fictícies en les taules SIF reals, només per a les reserves obertes
-- sense imports confirmats. No equivalen a acreditació WEB ni a factura.
INSERT INTO payment_transaction
 (UUID_PAYMENT,IDEMPOTENCY_KEY,TIPUS_MOVIMENT,METODE,SOURCE_CHANNEL,IMPORT,DATA_MOVIMENT,
  IDPAG,REFERENCIA_BANCARIA,PAYLOAD_HASH,ESTAT,NOTES)
SELECT payment_id,CONCAT('DEV-FAC044-20261225:charge:',n),'CHARGE','TRANSFERENCIA','INTRANET',
 requested/100,NOW(),enrollment_id,CONCAT('DEV-FAC044-20261225-COB-',n),
 SHA2(CONCAT('DEV-FAC044-20261225:charge:',n),256),'CONFIRMED','DEV FICTICI: cap transferència bancària real'
FROM fac044_seed WHERE @ready=1 AND reserved>0 AND confirmed=0;
INSERT INTO enrollment_fund_movement
 (UUID_MOVEMENT,IDEMPOTENCY_KEY,MOVEMENT_TYPE,ORDRE,UUID_PAYMENT,ID_INSC_DESTI,IMPORT,CURRENCY,CORRELATION_ID,NOTES)
SELECT lot_id,CONCAT('DEV-FAC044-20261225:lot:',n),'EXTERNAL_ALLOCATION',1,payment_id,enrollment_id,
 requested/100,'EUR',CONCAT('DEV-FAC044-20261225:',n),'DEV FICTICI: arrel sense factura ni matrícula WEB'
FROM fac044_seed WHERE @ready=1 AND reserved>0 AND confirmed=0;
INSERT INTO pending_refund_case
 (case_id,origin_key,input_hash,display_json,state,requested_cents,authorized_cents,confirmed_cents,reserved_cents,version,created_at)
SELECT case_id,UNHEX(SHA2(CONCAT('DEV-FAC044-20261225:',n),256)),UNHEX(SHA2(CONCAT('DEV-FAC044-20261225:input:',n),256)),
 JSON_MERGE_PATCH(JSON_OBJECT('reference',CONCAT('DEV-FAC044-20261225-',LPAD(n,2,'0')),
 'student',CONCAT('PROVA DEV · ',label),'dni',CONCAT('DEVTEST',LPAD(n,2,'0')),
 'course','Curs fictici FAC-044','course_code',CONCAT('2026DEVFAC044',LPAD(12,2,'0')),
 'origin',origin,'reason',label,'enrollment_ids',JSON_ARRAY(enrollment_id),'invoices',JSON_ARRAY(),
 'charges',JSON_EXTRACT(IF(reserved>0 AND confirmed=0,JSON_ARRAY(JSON_OBJECT('reference',CONCAT('DEV-FAC044-20261225-COB-',n),
 'owner','PROVA DEV','method','TRANSFERENCIA','cents',requested,'date',DATE_FORMAT(NOW(),'%Y-%m-%d'))),JSON_ARRAY()),'$')),
 IF(origin='Anul·lació de curs',JSON_OBJECT('cancelled_edition','2026:12:DEVFAC044',
 'cancellation_date','2026-12-25','fiscal_status',IF(n=11,'PENDING_REVIEW',IF(n=8,'ENTITLEMENT_PENDING','NOT_REQUIRED')),
 'resolution','DECISION_PENDING'),JSON_OBJECT()),
 IF(n=8,JSON_OBJECT('specialist_role','REGAL'),JSON_OBJECT())),
 state,requested,authorized,confirmed,reserved,version,DATE_SUB(NOW(6),INTERVAL n DAY)
FROM fac044_seed WHERE @ready=1;
INSERT INTO pending_refund_access (case_id,actor_id,can_manage,can_decide)
SELECT case_id,@actor,0,0 FROM fac044_seed WHERE @ready=1;
INSERT INTO pending_refund_lot (case_id,enrollment_id,lot_uuid,reserved_cents)
SELECT case_id,enrollment_id,lot_id,reserved FROM fac044_seed WHERE @ready=1 AND reserved>0 AND confirmed=0;
-- Els dos casos negatius de settlement no inventen moviments ni lots acreditats.
-- Historial amb esdeveniments reals del model, sense emetre cap notificació.
INSERT INTO pending_refund_event (case_id,version,action_name,actor_id,actor_name,reason,created_at)
SELECT case_id,1,CASE WHEN n=8 THEN 'entitlement_review' WHEN n=11 THEN 'fiscal_review'
 WHEN n IN (3,5,7) THEN 'decision' ELSE 'authorized' END,
 @actor,'QA DEV (fictici)',label,DATE_SUB(NOW(6),INTERVAL n DAY)
FROM fac044_seed WHERE @ready=1;
INSERT INTO pending_refund_event (case_id,version,action_name,actor_id,actor_name,reason,created_at)
SELECT case_id,2,CASE n WHEN 2 THEN 'start' WHEN 4 THEN 'incident' WHEN 5 THEN 'retain'
 WHEN 9 THEN 'PARTIAL' WHEN 10 THEN 'COMPLETED' END,
 @actor,'QA DEV (fictici)',label,NOW(6)
FROM fac044_seed WHERE @ready=1 AND version=2;
-- Revisar recompte abans de COMMIT; si qualsevol sentència ha fallat, ROLLBACK.
SELECT c.state,COUNT(*) AS casos FROM pending_refund_case c JOIN fac044_seed s ON c.case_id=s.case_id
 WHERE @ready=1 GROUP BY c.state;
-- Execució deliberadament en dues fases. Executeu COMMIT a la mateixa sessió només si hi ha 11 casos.
-- Si useu phpMyAdmin, executeu tot el bloc inclòs COMMIT després d'haver revisat el preflight.
-- COMMIT;
-- ROLLBACK;
