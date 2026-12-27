-- Read-only: one actually produced specialist FAC044 case, including cases
-- without enrollment scope (USOC entity, unallocated/custody). Never use a
-- fictitious DEV-QA-LINKED case as a producer. Copy the real UUID from the
-- authorized inbox or the producer's response.
USE sif_dev;
SET @actor='meriem_developer';
SET @case_id='';
SET @valid=IF(DATABASE()='sif_dev' AND @case_id REGEXP '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$',1,0);
SELECT c.case_id,c.state,c.version,c.requested_cents,c.authorized_cents,c.confirmed_cents,c.reserved_cents,
 JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.origin')) AS origin,
 JSON_EXTRACT(c.display_json,'$.enrollment_ids') AS enrollment_ids,
 JSON_EXTRACT(c.display_json,'$.unallocated_receipt') AS unallocated_receipt,
 JSON_EXTRACT(c.display_json,'$.usoc_entity_account') AS usoc_entity_account,
 a.can_manage,a.can_decide
FROM pending_refund_case c LEFT JOIN pending_refund_access a ON a.case_id=c.case_id AND a.actor_id=@actor
WHERE @valid=1 AND c.case_id=@case_id;
SELECT l.enrollment_id,l.lot_uuid,l.reserved_cents,m.MOVEMENT_TYPE,m.UUID_PAYMENT,m.UUID_FACTURA,m.IMPORT
FROM pending_refund_lot l LEFT JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=l.lot_uuid
WHERE @valid=1 AND l.case_id=@case_id ORDER BY l.enrollment_id,l.lot_uuid;
SELECT e.version,e.action_name,s.registration_id,s.uuid_payment,s.cents,p.TIPUS_MOVIMENT,p.METODE,p.ESTAT
FROM pending_refund_event e LEFT JOIN pending_refund_settlement s ON s.case_id=e.case_id AND s.version=e.version
LEFT JOIN payment_transaction p ON p.UUID_PAYMENT=s.uuid_payment
WHERE @valid=1 AND e.case_id=@case_id ORDER BY e.version;
-- Native projection and custody/ownership checks remain in the authenticated
-- application, not derivable from case or settlement row presence.
