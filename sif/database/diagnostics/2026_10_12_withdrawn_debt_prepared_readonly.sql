-- Read-only DEV/TEST checks after migration 000012. No PII in exported evidence.
-- Any row with inconsistent origin/invoice or any attempt to present an
-- authorization as payable is NO-GO for activation.
SELECT STATE, COUNT(*) AS AUTHORIZATIONS
FROM withdrawn_course_debt_authorization
GROUP BY STATE;

SELECT COUNT(*) AS PREPARED_WITHOUT_SINGLE_F1
FROM withdrawn_course_debt_authorization a
LEFT JOIN factura f ON f.UUID_FACTURA = a.UUID_FACTURA
WHERE a.STATE = 'PREPARED_NOT_PAYABLE'
  AND (f.UUID_FACTURA IS NULL
       OR f.TIPUS_SERIE <> 'A'
       OR f.TIPUS_FACTURA <> 'F1'
       OR f.ESTAT_FACTURA <> 'ISSUED'
       OR EXISTS(
           SELECT 1 FROM factura_rectificacio r
           WHERE r.UUID_FACTURA_RECTIFICADA = f.UUID_FACTURA
              OR r.UUID_FACTURA_RECTIFICATIVA = f.UUID_FACTURA
       ));

SELECT COUNT(*) AS PREPARED_WITHOUT_ORIGINAL_WITHDRAWAL_BLOCK
FROM withdrawn_course_debt_authorization a
WHERE a.STATE = 'PREPARED_NOT_PAYABLE'
 AND NOT EXISTS(
   SELECT 1 FROM payment_link_source_block b
   WHERE b.SOURCE_ID = CAST(a.ID_INSC AS CHAR)
     AND b.IDPAG = a.IDPAG
     AND b.SOURCE_TYPE IN ('CURS','USOC_ALUMNE')
     AND b.REASON_CODE = 'WITHDRAWAL'
 );

-- Recompute the debt fingerprint with the PHP eligibility service before
-- using any prepared row: these SELECTs do not prove financial equivalence.
