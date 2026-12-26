-- Read-only. Run on sif_dev for each actual WEB test enrollment after
-- issuing/collecting/rectifying/registering through normal DEV owners.
USE sif_dev;
SET @id_insc=0; -- replace with actual ID from 12
SET @idpag=0; -- replace with actual IDPAG from 12
-- Verify original invoice links and actual payment assignments.
SELECT r.SOURCE_ID,r.IDPAG,r.RELATION_TYPE,f.UUID_FACTURA,f.NUM_VISIBLE,
 f.TIPUS_FACTURA,f.TOTAL,f.ESTAT_FACTURA,f.ESTAT_AEAT,f.ESTAT_COBRAMENT
FROM fact_rels r JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA
WHERE @id_insc>0 AND @idpag>0 AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=@id_insc;
SELECT p.UUID_PAYMENT,p.TIPUS_MOVIMENT,p.METODE,p.IMPORT,p.ESTAT,p.REFERENCIA_BANCARIA,
 a.UUID_FACTURA,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO
FROM payment_transaction p LEFT JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT
WHERE @idpag>0 AND p.IDPAG=@idpag;
SELECT m.UUID_MOVEMENT,m.UUID_PAYMENT,m.UUID_FACTURA,m.MOVEMENT_TYPE,m.IMPORT,
 m.ID_INSC_ORIGEN,m.ID_INSC_DESTI
FROM enrollment_fund_movement m
WHERE @id_insc>0 AND (m.ID_INSC_ORIGEN=@id_insc OR m.ID_INSC_DESTI=@id_insc);
-- Rectificative and PDF relation: existing immutable documents only.
SELECT DISTINCT orig.NUM_VISIBLE original,rect.NUM_VISIBLE rectificativa,
 rect.UUID_FACTURA,rect.TOTAL,x.MOTIU,x.MODE_RECTIFICACIO,d.TIPUS,d.ESTAT
FROM fact_rels r JOIN factura orig ON orig.UUID_FACTURA=r.UUID_FACTURA
JOIN factura_rectificacio x ON x.UUID_FACTURA_RECTIFICADA=orig.UUID_FACTURA
JOIN factura rect ON rect.UUID_FACTURA=x.UUID_FACTURA_RECTIFICATIVA
LEFT JOIN factura_documents d ON d.UUID_FACTURA=rect.UUID_FACTURA
WHERE @id_insc>0 AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=@id_insc;
-- Real FAC044 case/event/settlement. The previous visual lot uses OTHER IDs.
SELECT c.case_id,c.state,c.requested_cents,c.authorized_cents,c.confirmed_cents,c.reserved_cents,
 e.version,e.action_name,s.registration_id,s.uuid_payment,s.cents
FROM pending_refund_case c
LEFT JOIN pending_refund_event e ON e.case_id=c.case_id
LEFT JOIN pending_refund_settlement s ON s.case_id=e.case_id AND s.version=e.version
WHERE @id_insc>0 AND JSON_CONTAINS(c.display_json,CAST(@id_insc AS JSON),'$.enrollment_ids')
ORDER BY c.case_id,e.version;
-- Canonical registration journal metadata, never insert or fake acknowledgements.
SELECT a.RESOURCE_TYPE,a.RESOURCE_ID,a.ACTION,a.RESULT
FROM sif_audit_event a JOIN pending_refund_settlement s ON a.RESOURCE_ID=s.registration_id
JOIN pending_refund_case c ON c.case_id=s.case_id
WHERE @id_insc>0 AND a.RESOURCE_TYPE='REFUND_REGISTRATION_CASE'
 AND JSON_CONTAINS(c.display_json,CAST(@id_insc AS JSON),'$.enrollment_ids');
