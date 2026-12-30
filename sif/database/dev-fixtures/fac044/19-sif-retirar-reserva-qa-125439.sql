-- Operació puntual DEV, NO migració, NO desplegament automàtic.
-- Meriem 30/12/2026: retirar només la reserva fictícia; conservar cobrament i factura.
-- Executar a PAY DEV, una sola sessió/execució. Primer @apply=0. Si eligible=1,
-- verificar el resum i repetir el bloc complet amb @apply=1, sense altres proves simultànies.
-- Qualsevol diferència, SQL error, o resultat diferent de COMMITTED => aturar, no reintentar a cegues.
USE sif_dev;
SET NAMES utf8mb4;
SET @apply=0;
SET @case='fac04403-2026-4dec-8000-000000125439', @id=125439,
    @payment='105da8fa-19ba-4c2a-88d4-3eab626fc2ba', @invoice='A2026/2947';
SET @mutex=CONCAT('SIF.CURS.',LEFT(SHA2(CAST(@id AS CHAR),256),40));
SET @got=IF(DATABASE()='sif_dev' AND IS_USED_LOCK(@mutex) IS NULL,GET_LOCK(@mutex,0),0);
START TRANSACTION;
-- Use the same enrollment coordination row as the PHP monetary owner.
-- Do not create any row if it is missing; a missing lock is a NO-GO.
SELECT SOURCE_ID FROM enrollment_payment_flow_lock
 WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=@id FOR UPDATE;
SELECT case_id,state,version,requested_cents,authorized_cents,confirmed_cents,reserved_cents
 FROM pending_refund_case WHERE case_id=@case FOR UPDATE;
SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot WHERE case_id=@case FOR UPDATE;
SELECT version,action_name,actor_name,reason FROM pending_refund_event WHERE case_id=@case FOR UPDATE;
SELECT can_manage,can_decide FROM pending_refund_access WHERE case_id=@case FOR UPDATE;
SELECT registration_id,cents FROM pending_refund_settlement WHERE case_id=@case FOR UPDATE;
-- Exact charge and invoice, independently of display_json. No monetary row is ever changed.
SELECT l.lot_uuid,p.UUID_PAYMENT,f.UUID_FACTURA,f.NUM_VISIBLE,p.ESTAT,p.IMPORT
 FROM pending_refund_lot l
 JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=l.lot_uuid AND m.ID_INSC_DESTI=@id
 JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT
 JOIN factura f ON f.UUID_FACTURA=m.UUID_FACTURA
 WHERE l.case_id=@case AND l.enrollment_id=@id FOR UPDATE;
SET @lot=NULL;
SELECT l.lot_uuid INTO @lot
 FROM pending_refund_lot l
 JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=l.lot_uuid AND m.ID_INSC_DESTI=@id
 JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT
 JOIN factura f ON f.UUID_FACTURA=m.UUID_FACTURA
 WHERE l.case_id=@case AND l.enrollment_id=@id AND l.reserved_cents=18000
 AND p.UUID_PAYMENT=@payment AND p.IDPAG=3000042 AND p.TIPUS_MOVIMENT='CHARGE'
 AND p.ESTAT='CONFIRMED' AND p.IMPORT=180.00 AND f.NUM_VISIBLE=@invoice;
-- Restrict to the untouched initial QA row; no blanket exemption by prefix or by enrollment.
SET @eligible=(
 DATABASE()='sif_dev' AND @got=1 AND IS_USED_LOCK(@mutex)=CONNECTION_ID()
 AND @lot IS NOT NULL
 AND (SELECT COUNT(*) FROM enrollment_payment_flow_lock WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=@id)=1
 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
     AND TABLE_NAME IN ('pending_refund_case','pending_refund_lot','pending_refund_event','pending_refund_access',
         'pending_refund_settlement','enrollment_payment_flow_lock') AND ENGINE='InnoDB')=6
 AND (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
     AND EVENT_OBJECT_TABLE IN ('pending_refund_case','pending_refund_lot','pending_refund_event'))=0
 AND (SELECT COUNT(*) FROM pending_refund_case c WHERE c.case_id=@case
      AND c.state='AUTHORIZED' AND c.version=1 AND c.requested_cents=18000
      AND c.authorized_cents=18000 AND c.confirmed_cents=0 AND c.reserved_cents=18000
      AND BINARY JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.reference'))=BINARY 'DEV-QA-LINKED-125439'
      AND BINARY JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.origin'))=BINARY 'Prova DEV'
      AND BINARY JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.reason'))=BINARY 'Cas QA manual només consulta; no acredita cap devolució ni baixa'
      AND JSON_EXTRACT(c.display_json,'$.enrollment_ids')=CAST('[125439]' AS JSON)
      AND JSON_CONTAINS_PATH(c.display_json,'one','$.cancelled_edition','$.specialist_role','$.original_tpv_scope','$.transferred_cents')=0)=1
 AND (SELECT COUNT(*) FROM pending_refund_lot WHERE case_id=@case)=1
 AND (SELECT COUNT(*) FROM pending_refund_event WHERE case_id=@case)=1
 AND (SELECT COUNT(*) FROM pending_refund_event WHERE case_id=@case AND version=1
      AND action_name='authorized' AND BINARY actor_name=BINARY 'QA DEV (fictici)'
      AND BINARY reason=BINARY 'Prova de projecció; no autorització econòmica real')=1
 AND EXISTS(SELECT 1 FROM pending_refund_access WHERE case_id=@case)
 AND NOT EXISTS(SELECT 1 FROM pending_refund_access WHERE case_id=@case AND (can_manage<>0 OR can_decide<>0))
 AND NOT EXISTS(SELECT 1 FROM pending_refund_settlement WHERE case_id=@case)
 AND NOT EXISTS(SELECT 1 FROM notification_outbox WHERE CORRELATION_ID=@case
      OR LOCATE(@case,PAYLOAD_JSON)>0)
 AND NOT EXISTS(SELECT 1 FROM sif_audit_event WHERE RESOURCE_ID=@case OR LOCATE(@case,CHANGESET_JSON)>0)
 AND NOT EXISTS(SELECT 1 FROM edition_lifecycle_event WHERE LOCATE(@case,METADATA_JSON)>0)
 AND NOT EXISTS(SELECT 1 FROM enrollment_cancellation_case WHERE LOCATE(@case,SNAPSHOT_JSON)>0)
);
SELECT @eligible AS eligible,@apply AS requested_apply,@lot AS exact_reserved_lot,
 @got AS mutex_acquired,
 (SELECT COUNT(*) FROM pending_refund_settlement WHERE case_id=@case) AS settlements,
 (SELECT COUNT(*) FROM notification_outbox WHERE CORRELATION_ID=@case OR LOCATE(@case,PAYLOAD_JSON)>0) AS notifications,
 (SELECT COUNT(*) FROM sif_audit_event WHERE RESOURCE_ID=@case OR LOCATE(@case,CHANGESET_JSON)>0) AS dependent_audit,
 (SELECT COUNT(*) FROM edition_lifecycle_event WHERE LOCATE(@case,METADATA_JSON)>0) AS edition_receipts,
 (SELECT COUNT(*) FROM enrollment_cancellation_case WHERE LOCATE(@case,SNAPSHOT_JSON)>0) AS cancellation_snapshots;
-- Preserve original event, case, origin, input hash and read-only ACL.
-- Add a maintenance event with the exact retired reservation, not a financial decision.
INSERT INTO pending_refund_event(case_id,version,actor_id,actor_name,action_name,reason,allocation_json)
 SELECT @case,2,'meriem_developer','Developer DEV','qa_fixture_retired',
 'Retirada autoritzada de reserva fictícia DEV; sense devolució, baixa ni decisió econòmica.',
 JSON_OBJECT('schema','FAC044_DEV_QA_RETIREMENT_V1','enrollment_id',@id,'lot_uuid',@lot,
   'reserved_before_cents',18000,'reserved_after_cents',0,'payment_uuid',@payment,'invoice_number',@invoice,
   'initial_state','AUTHORIZED','initial_version',1)
 WHERE @apply=1 AND @eligible=1;
SET @event_rows=ROW_COUNT();
-- The reservation is an association, NOT the enrollment_fund_movement.
-- Detach it only after the history records its exact original UUID and cents.
DELETE FROM pending_refund_lot WHERE @apply=1 AND @eligible=1 AND @event_rows=1
 AND case_id=@case AND enrollment_id=@id AND lot_uuid=@lot AND reserved_cents=18000;
SET @lot_rows=ROW_COUNT();
UPDATE pending_refund_case SET state='CANCELLED',authorized_cents=0,reserved_cents=0,version=2,
 display_json=JSON_SET(display_json,'$.resolution','QA_FIXTURE_RETIRED')
 WHERE @apply=1 AND @eligible=1 AND @event_rows=1 AND @lot_rows=1
 AND case_id=@case AND version=1 AND state='AUTHORIZED' AND reserved_cents=18000 AND confirmed_cents=0;
SET @case_rows=ROW_COUNT();
SET @commit_ok=(@apply=1 AND @eligible=1 AND @event_rows=1 AND @lot_rows=1 AND @case_rows=1
 AND IS_USED_LOCK(@mutex)=CONNECTION_ID()
 AND EXISTS(SELECT 1 FROM pending_refund_case WHERE case_id=@case AND state='CANCELLED' AND version=2
    AND requested_cents=18000 AND authorized_cents=0 AND confirmed_cents=0 AND reserved_cents=0)
 AND EXISTS(SELECT 1 FROM pending_refund_event WHERE case_id=@case AND version=2 AND action_name='qa_fixture_retired')
 AND NOT EXISTS(SELECT 1 FROM pending_refund_lot WHERE case_id=@case)
 AND EXISTS(SELECT 1 FROM payment_transaction WHERE UUID_PAYMENT=@payment AND ESTAT='CONFIRMED' AND IMPORT=180.00)
 AND EXISTS(SELECT 1 FROM factura f JOIN enrollment_fund_movement m ON m.UUID_FACTURA=f.UUID_FACTURA
    WHERE m.UUID_MOVEMENT=@lot AND m.UUID_PAYMENT=@payment AND f.NUM_VISIBLE=@invoice));
-- Conditional terminal transaction; no procedure or trigger created.
SET @terminal=IF(@commit_ok=1,'COMMIT','ROLLBACK');
PREPARE qa_terminal FROM @terminal;
EXECUTE qa_terminal;
DEALLOCATE PREPARE qa_terminal;
SELECT IF(@commit_ok=1,'COMMITTED',IF(@apply=0 AND @eligible=1,'DRY_RUN_ELIGIBLE','NO_CHANGE')) AS result,
 @event_rows AS event_rows,@lot_rows AS lot_rows,@case_rows AS case_rows;
SELECT case_id,state,version,requested_cents,authorized_cents,confirmed_cents,reserved_cents
 FROM pending_refund_case WHERE case_id=@case;
SELECT UUID_PAYMENT,ESTAT,IMPORT FROM payment_transaction WHERE UUID_PAYMENT=@payment;
SELECT f.UUID_FACTURA,f.NUM_VISIBLE,f.ESTAT_FACTURA,f.TOTAL
 FROM factura f JOIN enrollment_fund_movement m ON m.UUID_FACTURA=f.UUID_FACTURA
 WHERE m.UUID_MOVEMENT=@lot AND m.UUID_PAYMENT=@payment AND f.NUM_VISIBLE=@invoice;
SELECT IF(@got=1 AND IS_USED_LOCK(@mutex)=CONNECTION_ID(),RELEASE_LOCK(@mutex),NULL) AS lock_released;
