USE sif_dev;
SET @actor='meriem_developer';
SELECT c.case_id,c.state,JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.reference')) reference,
 c.requested_cents,c.authorized_cents,c.confirmed_cents,c.reserved_cents,
 (SELECT SUM(l.reserved_cents) FROM pending_refund_lot l WHERE l.case_id=c.case_id) lot_reserved,
 (SELECT COUNT(*) FROM pending_refund_lot l JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=l.lot_uuid
 JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT WHERE l.case_id=c.case_id) roots,
 (SELECT COUNT(*) FROM pending_refund_event e WHERE e.case_id=c.case_id) events,
 (SELECT COUNT(*) FROM pending_refund_settlement s WHERE s.case_id=c.case_id) settlements,
 a.can_manage,a.can_decide
FROM pending_refund_case c JOIN pending_refund_access a ON a.case_id=c.case_id AND a.actor_id=@actor
WHERE c.case_id BETWEEN 'fac04400-2026-4dec-8000-000000000001' AND 'fac04400-2026-4dec-8000-000000000011'
 AND c.origin_key=UNHEX(SHA2(CONCAT('DEV-FAC044-20261225:',CAST(RIGHT(c.case_id,12) AS UNSIGNED)),256))
ORDER BY c.case_id;
