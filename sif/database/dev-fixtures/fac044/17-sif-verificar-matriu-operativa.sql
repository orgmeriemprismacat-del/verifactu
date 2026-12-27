-- Read-only on PAY/SIF DEV. Paste the manifest copied from WEB 16, never
-- guess IDs. Can run repeatedly: no grant, event, case, evidence or write.
USE sif_dev;
SET @actor='meriem_developer'; -- exact current SIF actor, not a displayed name
SET @manifest='[]'; -- paste JSON_ARRAY returned by 16, including brackets
SET @safe=IF(JSON_VALID(@manifest),@manifest,'[]');
SET @safe=IF(JSON_TYPE(CAST(@safe AS JSON))='ARRAY' AND JSON_LENGTH(@safe) BETWEEN 1 AND 24,@safe,'[]');
SELECT COUNT(*),COUNT(DISTINCT j.scenario),COUNT(DISTINCT j.id_insc),COUNT(DISTINCT j.idpag),
 COALESCE(SUM(j.scenario REGEXP '^(O(0[1-9]|1[0-8])|C0[1-6])$'
 AND j.id_insc BETWEEN 1 AND 1999999999 AND j.idpag BETWEEN 1 AND 1999999999),0)
INTO @n,@codes,@ids,@payments,@valid
FROM JSON_TABLE(@safe,'$[*]' COLUMNS(scenario VARCHAR(32) PATH '$.scenario' NULL ON EMPTY NULL ON ERROR,
 id_insc BIGINT PATH '$.id_insc' NULL ON EMPTY NULL ON ERROR,idpag BIGINT PATH '$.idpag' NULL ON EMPTY NULL ON ERROR)) j;
SET @ready=IF(DATABASE()='sif_dev' AND @n BETWEEN 1 AND 24 AND @n=@codes AND @n=@ids AND @n=@payments AND @n=@valid,1,0);
SELECT @ready AS manifest_ok,@n AS manifest_rows;
-- Confirm actual scope, invoice relation, original charge, case and case ACL.
-- Metadata flags are diagnostic only. The native inbox/owner must revalidate
-- the fiscal and monetary graph, authorization, privacy, gates and WEB ACK.
SELECT j.scenario,j.id_insc,j.idpag,c.case_id,c.state,c.version,
 JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.origin')) AS origin,
 JSON_UNQUOTE(JSON_EXTRACT(c.display_json,'$.resolution')) AS stored_resolution,
 c.requested_cents,c.authorized_cents,c.confirmed_cents,c.reserved_cents,
 a.can_manage,a.can_decide,
 (SELECT COUNT(DISTINCT f.UUID_FACTURA) FROM fact_rels r JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA
  WHERE r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=j.id_insc) AS linked_invoices,
 (SELECT COUNT(DISTINCT p.UUID_PAYMENT) FROM payment_transaction p
  WHERE p.IDPAG=j.idpag AND p.TIPUS_MOVIMENT='CHARGE' AND p.ESTAT='CONFIRMED') AS direct_confirmed_charges,
 (SELECT COUNT(*) FROM enrollment_fund_movement m
  WHERE m.ID_INSC_ORIGEN=j.id_insc OR m.ID_INSC_DESTI=j.id_insc) AS ledger_rows,
 (SELECT COUNT(*) FROM pending_refund_lot l WHERE l.case_id=c.case_id AND l.enrollment_id=j.id_insc) AS reserved_lots,
 CASE WHEN c.case_id IS NULL THEN 'SENSE_EXPEDIENT_NATI'
      WHEN a.case_id IS NULL THEN 'SENSE_ACCES_ACTOR'
      WHEN a.can_manage=0 AND a.can_decide=0 THEN 'NOMES_CONSULTA'
      ELSE 'ACL_PRESENT_REVALIDAR_AL_MODAL' END AS qa_status,
 IF(c.case_id IS NULL,NULL,CONCAT('/gestio/devolucions/#cas/',c.case_id)) AS modal_route
FROM JSON_TABLE(@safe,'$[*]' COLUMNS(scenario VARCHAR(32) PATH '$.scenario',id_insc BIGINT PATH '$.id_insc',idpag BIGINT PATH '$.idpag')) j
LEFT JOIN pending_refund_case c ON (JSON_CONTAINS(c.display_json,CAST(j.id_insc AS JSON),'$.enrollment_ids')
 OR EXISTS(SELECT 1 FROM pending_refund_lot l WHERE l.case_id=c.case_id AND l.enrollment_id=j.id_insc))
LEFT JOIN pending_refund_access a ON a.case_id=c.case_id AND a.actor_id=@actor
WHERE @ready=1 ORDER BY j.scenario,c.case_id;
-- Native invoices and actual document metadata; no guessed UUIDs or direct PDF URLs.
SELECT DISTINCT j.scenario,f.UUID_FACTURA,f.NUM_VISIBLE,f.TIPUS_FACTURA,f.TOTAL,f.ESTAT_FACTURA,
 f.ESTAT_COBRAMENT,d.ID AS document_id,d.ESTAT AS pdf_status,
 x.UUID_FACTURA_RECTIFICADA
FROM JSON_TABLE(@safe,'$[*]' COLUMNS(scenario VARCHAR(32) PATH '$.scenario',id_insc BIGINT PATH '$.id_insc')) j
JOIN fact_rels r ON r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=j.id_insc
JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA
LEFT JOIN factura_documents d ON d.UUID_FACTURA=f.UUID_FACTURA AND d.TIPUS='PDF'
LEFT JOIN factura_rectificacio x ON x.UUID_FACTURA_RECTIFICATIVA=f.UUID_FACTURA
WHERE @ready=1 ORDER BY j.scenario,f.NUM_VISIBLE,d.ID;
-- Expose each native event and recorded refund, not a simulated ACK or inference
-- of banking success. The modal derives projection status from the canonical
-- owner journal; SQL presence alone never certifies it.
SELECT DISTINCT j.scenario,c.case_id,e.version,e.action_name,s.registration_id,s.uuid_payment,s.cents,
 p.TIPUS_MOVIMENT,p.METODE,p.ESTAT
FROM JSON_TABLE(@safe,'$[*]' COLUMNS(scenario VARCHAR(32) PATH '$.scenario',id_insc BIGINT PATH '$.id_insc')) j
JOIN pending_refund_case c ON (JSON_CONTAINS(c.display_json,CAST(j.id_insc AS JSON),'$.enrollment_ids')
 OR EXISTS(SELECT 1 FROM pending_refund_lot l WHERE l.case_id=c.case_id AND l.enrollment_id=j.id_insc))
JOIN pending_refund_event e ON e.case_id=c.case_id
LEFT JOIN pending_refund_settlement s ON s.case_id=e.case_id AND s.version=e.version
LEFT JOIN payment_transaction p ON p.UUID_PAYMENT=s.uuid_payment
WHERE @ready=1 ORDER BY j.scenario,c.case_id,e.version;
