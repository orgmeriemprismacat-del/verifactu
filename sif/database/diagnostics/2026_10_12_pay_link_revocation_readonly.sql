-- SELECT ONLY; execute in isolated sif_dev/sif_test with phpMyAdmin.
-- Never publish payer refs or customer identifiers in evidence.
-- 1. There must not be any PENDING bank intent without a callback for a blocked source.
SELECT b.SOURCE_TYPE,
       COUNT(DISTINCT CONCAT(b.SOURCE_ID, '/', b.IDPAG)) AS BLOCKED_SCOPES,
       COUNT(DISTINCT i.UUID_INTENT) AS LINKED_INTENTS,
       COUNT(DISTINCT CASE WHEN i.STATUS = 'PENDING' AND n.ID IS NULL
                          THEN i.UUID_INTENT END) AS UNNOTIFIED_PENDING,
       COUNT(DISTINCT CASE WHEN i.STATUS = 'CANCELLED'
                          THEN i.UUID_INTENT END) AS CANCELLED_INTENTS
FROM payment_link_source_block b
LEFT JOIN redsys_payment_intent i
  ON i.SOURCE_TYPE IN ('CURS','USOC_ALUMNE')
 AND b.SOURCE_TYPE IN ('CURS','USOC_ALUMNE')
 AND i.SOURCE_ID = b.SOURCE_ID AND i.IDPAG = b.IDPAG
LEFT JOIN redsys_notifications n ON n.DS_ORDER = i.DS_ORDER
GROUP BY b.SOURCE_TYPE;

-- 2. Every CANCELLED intent must have a matching audit and source block.
-- A row returned is a discrepancy, NEVER auto-fix or backfill silently.
SELECT i.UUID_INTENT, i.DS_ORDER, i.STATUS,
       CASE WHEN a.UUID_INTENT IS NULL THEN 'MISSING_AUDIT'
            WHEN b.ID IS NULL THEN 'MISSING_SOURCE_BLOCK'
            ELSE 'OK' END AS FINDING
FROM redsys_payment_intent i
LEFT JOIN redsys_payment_intent_revocation a ON a.UUID_INTENT = i.UUID_INTENT
LEFT JOIN payment_link_source_block b
  ON b.SOURCE_TYPE IN ('CURS','USOC_ALUMNE')
 AND i.SOURCE_TYPE IN ('CURS','USOC_ALUMNE')
 AND b.SOURCE_ID = i.SOURCE_ID AND b.IDPAG = i.IDPAG
WHERE i.STATUS = 'CANCELLED'
  AND (a.UUID_INTENT IS NULL OR b.ID IS NULL);

-- 3. Never conceal a bank callback or confirmed charge on a cancelled intent.
SELECT COUNT(DISTINCT i.UUID_INTENT) AS CANCELLED_WITH_CALLBACK_OR_PAYMENT
FROM redsys_payment_intent i
LEFT JOIN redsys_notifications n ON n.DS_ORDER = i.DS_ORDER
LEFT JOIN payment_transaction p ON p.DS_ORDER = i.DS_ORDER
WHERE i.STATUS = 'CANCELLED'
  AND (n.ID IS NOT NULL OR p.UUID_PAYMENT IS NOT NULL);

-- 4. Pending intents belonging to blocked sources have to be investigated.
SELECT COUNT(DISTINCT i.UUID_INTENT) AS BLOCKED_WITH_PENDING_INTENT
FROM payment_link_source_block b
JOIN redsys_payment_intent i
  ON i.SOURCE_TYPE IN ('CURS','USOC_ALUMNE')
 AND b.SOURCE_TYPE IN ('CURS','USOC_ALUMNE')
 AND i.SOURCE_ID = b.SOURCE_ID AND i.IDPAG = b.IDPAG
WHERE i.STATUS = 'PENDING';
