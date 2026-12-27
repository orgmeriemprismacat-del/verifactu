-- FAC-044: només consulta; executar a sif_dev via phpMyAdmin.
-- No canvia cap grant, reserva, estat, factura, comprovant, flag ni journal.
USE sif_dev;
SET @actor='meriem_developer'; -- login exacte de la sessió actual (adaptar si cal)
SET @prefix='DEV-QA-LINKED-';
SELECT DATABASE() AS selected_database;
-- 1. Distingir el lot de consulta dels casos produïts nativament.
SELECT c.case_id,JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.reference')) AS expedient,
 JSON_EXTRACT(c.display_json,'$.enrollment_ids') AS matricules,
 JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.origin')) AS origen,
 JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.reason')) AS motiu,
 c.state,c.version,c.requested_cents,c.authorized_cents,c.confirmed_cents,c.reserved_cents,
 a.can_manage,a.can_decide,
 CASE WHEN a.case_id IS NULL THEN 'SENSE_ACCES_ACTOR'
      WHEN a.can_manage=0 AND a.can_decide=0 THEN 'NOMES_CONSULTA'
      WHEN a.can_manage=1 AND a.can_decide=0 THEN 'GESTIO_SENSE_DECISIO'
      WHEN a.can_manage=0 AND a.can_decide=1 THEN 'DECISIO_SENSE_GESTIO'
      ELSE 'PERMIS_CAS_PRESENT_REVALIDAR_PROPIETARI' END AS acces_cas
FROM pending_refund_case c
LEFT JOIN pending_refund_access a ON a.case_id=c.case_id AND a.actor_id=@actor
WHERE DATABASE()='sif_dev' AND LEFT(JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.reference')),CHAR_LENGTH(@prefix))=@prefix
ORDER BY expedient;
-- 2. Arrels i documents existents. Una fila no acredita per si sola el
-- titular del cobrament, la recepció bancària, una resolució o un ACK.
SELECT JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.reference')) AS expedient,
 l.enrollment_id,l.lot_uuid,l.reserved_cents,m.MOVEMENT_TYPE,m.IMPORT AS import_lot,
 p.UUID_PAYMENT,p.METODE,p.TIPUS_MOVIMENT,p.ESTAT,p.IMPORT AS import_cobrament,
 f.UUID_FACTURA,f.NUM_VISIBLE,f.TIPUS_FACTURA,f.ESTAT_FACTURA,
 EXISTS(SELECT 1 FROM factura_documents d WHERE d.UUID_FACTURA=f.UUID_FACTURA
        AND d.TIPUS='PDF' AND d.ESTAT='READY') AS pdf_metadata_ready
FROM pending_refund_case c
LEFT JOIN pending_refund_lot l ON l.case_id=c.case_id
LEFT JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=l.lot_uuid
LEFT JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT
LEFT JOIN factura f ON f.UUID_FACTURA=m.UUID_FACTURA
WHERE DATABASE()='sif_dev' AND LEFT(JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.reference')),CHAR_LENGTH(@prefix))=@prefix
ORDER BY expedient,l.enrollment_id,l.lot_uuid;
-- 3. Factures realment relacionades, independent del display_json del cas.
SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.reference')) AS expedient,
 r.SOURCE_ID AS matricula,f.NUM_VISIBLE,f.TIPUS_FACTURA,f.UUID_FACTURA,
 EXISTS(SELECT 1 FROM factura_documents d WHERE d.UUID_FACTURA=f.UUID_FACTURA
        AND d.TIPUS='PDF' AND d.ESTAT='READY') AS pdf_metadata_ready
FROM pending_refund_case c
JOIN fact_rels r ON r.SOURCE_TYPE='INSCRIPCIO'
 AND JSON_CONTAINS(c.display_json,CAST(r.SOURCE_ID AS JSON),'$.enrollment_ids')
JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA
WHERE DATABASE()='sif_dev' AND LEFT(JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.reference')),CHAR_LENGTH(@prefix))=@prefix
ORDER BY expedient,matricula,f.NUM_VISIBLE;
-- 4. Historial i conciliació de retorn existents. No crear cap settlement
-- ni rectificar un estat a mà a partir dels resultats.
SELECT JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.reference')) AS expedient,
 e.version,e.action_name,s.registration_id,s.uuid_payment AS retorn_registrat,s.cents
FROM pending_refund_case c LEFT JOIN pending_refund_event e ON e.case_id=c.case_id
LEFT JOIN pending_refund_settlement s ON s.case_id=e.case_id AND s.version=e.version
WHERE DATABASE()='sif_dev' AND LEFT(JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.reference')),CHAR_LENGTH(@prefix))=@prefix
ORDER BY expedient,e.version;
