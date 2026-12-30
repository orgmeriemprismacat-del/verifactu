-- Read-only PAY/SIF DEV companion. Set the VERIFIED reserved IDPAG locally.
-- Never use a receipt hash, token or approximate date instead of the IDPAG.
-- No row means the input or selected schema is invalid; NOT evidence of absence.
SET @reserved=NULL;
SELECT @reserved AS IDPAG,
       (SELECT COUNT(*) FROM sif_dev.redsys_payment_intent WHERE IDPAG=@reserved) AS REDSYS_INTENTS,
       (SELECT COUNT(*) FROM sif_dev.redsys_notifications WHERE IDPAG=@reserved) AS REDSYS_NOTIFICATIONS,
       (SELECT COUNT(*) FROM sif_dev.redsys_callback_queue q JOIN sif_dev.redsys_payment_intent i
        ON q.UUID_INTENT=i.UUID_INTENT WHERE i.IDPAG=@reserved) AS CALLBACK_JOBS,
       (SELECT COUNT(*) FROM sif_dev.payment_transaction WHERE IDPAG=@reserved) AS PAYMENT_TRANSACTIONS,
       (SELECT COUNT(*) FROM sif_dev.fact_rels WHERE IDPAG=@reserved) AS INVOICE_RELATIONS,
       (SELECT COUNT(*) FROM sif_dev.course_payment_fiscal_link WHERE IDPAG=@reserved) AS COURSE_FISCAL_LINKS,
       (SELECT COUNT(*) FROM sif_dev.redsys_course_balance_lock WHERE IDPAG=@reserved) AS BALANCE_LOCKS,
       (SELECT COUNT(*) FROM sif_dev.payment_link_source_block WHERE IDPAG=@reserved) AS LINK_BLOCKS
WHERE DATABASE()='sif_dev' AND CAST(@reserved AS CHAR) REGEXP '^[1-9][0-9]{0,9}$';
-- Any nonzero count, unknown table/column, unresolved callback evidence, bank
-- receipt, or unverified legacy activity means stop: do not retire the WEB receipt.
-- An all-zero row supports the operator review but is not by itself proof of
-- absence of bank/legacy or unmatched signed callback evidence.
