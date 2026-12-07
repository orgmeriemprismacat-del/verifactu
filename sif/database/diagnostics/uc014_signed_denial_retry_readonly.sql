-- UC-014: diagnose why a bank-signed declined CURS intent did not retire.
-- Read only; run against sif_dev. Replace REPLACE_DS_ORDER with an order.
-- Never use UPDATE/DELETE or clear UUID_INTENT manually. No raw payload,
-- sensitive payer identity, signatures, bank secrets, or billing JSON returned.
-- 9915 is "cancelled at payer request": final and already eligible in main.
SELECT
    DATABASE() AS schema_selected,
    i.DS_ORDER,
    i.SOURCE_TYPE,
    i.SOURCE_ID AS ID_INSC,
    i.IDPAG,
    i.STATUS AS intent_status,
    n.STATUS AS callback_status,
    n.RESPONSE_CODE AS response_code,
    n.SIGNATURE_VALID AS signature_valid,
    o.STATUS AS operation_status,
    (o.UUID_OPERATION = JSON_UNQUOTE(JSON_EXTRACT(i.SNAPSHOT_JSON, '$.operation.uuid')))
      AS operation_matches_snapshot,
    (JSON_UNQUOTE(JSON_EXTRACT(i.SNAPSHOT_JSON, '$.inscription.ID')) = i.SOURCE_ID)
      AS enrollment_matches_snapshot,
    (JSON_UNQUOTE(JSON_EXTRACT(i.SNAPSHOT_JSON, '$.payment.idpag')) = i.IDPAG)
      AS idpag_matches_snapshot,
    (o.UUID_FACTURA IS NULL AND o.UUID_PAYMENT IS NULL) AS operation_has_no_money,
    (SELECT COUNT(*) FROM enrollment_payment_flow_lock l
      WHERE l.SOURCE_TYPE = 'INSCRIPCIO' AND l.SOURCE_ID = i.SOURCE_ID)
      AS enrollment_coordination_rows,
    (SELECT COUNT(*) FROM redsys_signed_callback_evidence e
      WHERE BINARY e.DS_ORDER = BINARY i.DS_ORDER)
      AS journal_rows,
    (SELECT COUNT(*) FROM redsys_signed_callback_evidence e
      WHERE BINARY e.DS_ORDER = BINARY i.DS_ORDER
        AND e.STATUS = 'CAPTURED'
        AND e.PAYLOAD_HASH = n.PAYLOAD_HASH
        AND e.RESPONSE_CODE = n.RESPONSE_CODE
        AND e.IMPORT = i.EXPECTED_AMOUNT)
      AS journal_exact_matches,
    (i.EXPECTED_AMOUNT = n.IMPORT
      AND i.TERMINAL = n.TERMINAL
      AND i.CURRENCY = 'EUR' AND n.CURRENCY_CODE = '978')
      AS bank_terms_match,
    (SELECT COUNT(*) FROM payment_transaction p
      WHERE BINARY p.DS_ORDER = BINARY i.DS_ORDER) AS payment_rows,
    (SELECT COUNT(*) FROM payment_external_receipt_claim c
      WHERE c.RECEIPT_KEY = CONCAT('DS_ORDER|', i.DS_ORDER)) AS claim_rows,
    (SELECT COUNT(*) FROM redsys_callback_queue q
      WHERE q.UUID_INTENT = i.UUID_INTENT) AS callback_queue_rows,
    (SELECT COUNT(*) FROM course_payment_fiscal_link f
      WHERE BINARY f.DS_ORDER = BINARY i.DS_ORDER) AS fiscal_link_rows,
    (SELECT COUNT(*) FROM redsys_payment_intent i2
      LEFT JOIN redsys_notifications n2
        ON BINARY n2.DS_ORDER = BINARY i2.DS_ORDER
      LEFT JOIN payment_transaction p2
        ON BINARY p2.DS_ORDER = BINARY i2.DS_ORDER
      WHERE i2.SOURCE_ID = i.SOURCE_ID
        AND i2.SOURCE_TYPE IN ('CURS', 'USOC_ALUMNE')
        AND i2.UUID_INTENT <> i.UUID_INTENT
        AND (
          i2.STATUS = 'REVIEW'
          OR (i2.STATUS = 'PENDING' AND n2.ID IS NULL)
          OR n2.STATUS = 'REVIEW'
          OR (n2.STATUS = 'VALIDATED'
              AND (p2.UUID_PAYMENT IS NULL OR p2.ESTAT <> 'CONFIRMED'))
          OR (n2.STATUS = 'ERROR' AND i2.STATUS = 'PENDING')
        )) AS rival_unresolved_rows
FROM redsys_payment_intent i
LEFT JOIN redsys_notifications n
  ON BINARY n.DS_ORDER = BINARY i.DS_ORDER
LEFT JOIN commercial_operation o
  ON o.UUID_INTENT = i.UUID_INTENT
WHERE BINARY i.DS_ORDER = BINARY 'REPLACE_DS_ORDER';
