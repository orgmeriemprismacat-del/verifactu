-- SIF DEV: inventory only, no schema/data/flag changes.
-- Select sif_dev in phpMyAdmin first. STOP if TARGET is not DEV_ONLY.
-- Run the whole file in one session (MySQL 8 / InnoDB).
SELECT CASE WHEN DATABASE() = 'sif_dev' THEN 'DEV_ONLY'
            ELSE 'STOP_WRONG_SCHEMA' END AS TARGET;
SET TRANSACTION ISOLATION LEVEL REPEATABLE READ;
START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY;

-- 1. Capture the original anchor before any recovery. Keep hashes private.
SELECT c.LAST_FISCAL_ORDER, c.LAST_HASH,
       r.FISCAL_ORDER AS FOUND_ORDER,
       COALESCE(BINARY r.HASH_FACT = BINARY c.LAST_HASH, 0) AS HEAD_HASH_MATCH,
       CASE WHEN JSON_VALID(r.PAYLOAD_JSON) = 1
            THEN JSON_CONTAINS_PATH(r.PAYLOAD_JSON, 'one', '$.aeat') END AS HEAD_HAS_AEAT,
       (SELECT MAX(FISCAL_ORDER) FROM sif_dev.factura_registres) AS MAX_ORDER,
       (SELECT COUNT(*) FROM sif_dev.factura_registres) AS RECORD_COUNT,
       (SELECT COUNT(DISTINCT FISCAL_ORDER) FROM sif_dev.factura_registres) AS DISTINCT_ORDERS
FROM (SELECT 1 AS ID) anchor
LEFT JOIN sif_dev.fiscal_chain_state c ON c.ID = anchor.ID
LEFT JOIN sif_dev.factura_registres r ON r.FISCAL_ORDER = c.LAST_FISCAL_ORDER
WHERE DATABASE() = 'sif_dev';

-- 2. Interior and tail gaps, including an entirely absent nonempty chain.
-- No recursive generation of potentially millions of missing order values.
WITH ordered AS (
    SELECT FISCAL_ORDER,
           LAG(FISCAL_ORDER, 1, 0) OVER (ORDER BY FISCAL_ORDER) AS PREVIOUS_ORDER
    FROM (SELECT DISTINCT FISCAL_ORDER FROM sif_dev.factura_registres
          WHERE FISCAL_ORDER > 0 AND DATABASE() = 'sif_dev') d
), last_order AS (
    SELECT COALESCE(MAX(FISCAL_ORDER), 0) AS MAX_ORDER FROM ordered
)
SELECT PREVIOUS_ORDER + 1 AS FIRST_MISSING, FISCAL_ORDER - 1 AS LAST_MISSING,
       'INTERIOR' AS GAP_KIND
FROM ordered
WHERE FISCAL_ORDER - PREVIOUS_ORDER > 1
UNION ALL
SELECT l.MAX_ORDER + 1, c.LAST_FISCAL_ORDER, 'TAIL'
FROM last_order l CROSS JOIN sif_dev.fiscal_chain_state c
WHERE c.ID = 1 AND c.LAST_FISCAL_ORDER > l.MAX_ORDER
  AND DATABASE() = 'sif_dev'
ORDER BY FIRST_MISSING;

-- 3. Surviving record metadata and adjacency; SQL comparisons do not
-- recalculate canonical PHP/AEAT hashes. Use UC035 for that verification.
SELECT r.FISCAL_ORDER, r.TIPUS_REGISTRE, r.ESTAT_AEAT,
       JSON_VALID(r.PAYLOAD_JSON) AS JSON_OK,
       CASE WHEN JSON_VALID(r.PAYLOAD_JSON) = 1
            THEN JSON_CONTAINS_PATH(r.PAYLOAD_JSON, 'one', '$.aeat') END AS HAS_AEAT,
       CASE WHEN r.FISCAL_ORDER = 1 THEN r.HASH_FACT_ANT IS NULL
            WHEN p.ID IS NULL THEN 0
            ELSE BINARY r.HASH_FACT_ANT = BINARY p.HASH_FACT END AS PREVIOUS_LINK_MATCH,
       (f.UUID_FACTURA IS NOT NULL) AS INVOICE_EXISTS
FROM sif_dev.factura_registres r
LEFT JOIN sif_dev.factura_registres p ON p.FISCAL_ORDER = r.FISCAL_ORDER - 1
LEFT JOIN sif_dev.factura f ON BINARY f.UUID_FACTURA = BINARY r.UUID_FACTURA
WHERE DATABASE() = 'sif_dev'
ORDER BY r.FISCAL_ORDER;

-- 4. Search the queue for surviving copies with no matching registration.
-- A copy alone is NOT authority to reconstruct a record. Output metadata only.
WITH queue_json AS (
    SELECT q.UUID_FACTURA, q.STATUS,
           CASE WHEN JSON_VALID(q.PAYLOAD_JSON) = 1
                THEN JSON_UNQUOTE(JSON_EXTRACT(q.PAYLOAD_JSON, '$.fiscal_order')) END AS ORDER_TEXT,
           CASE WHEN JSON_VALID(q.PAYLOAD_JSON) = 1
                THEN JSON_CONTAINS_PATH(q.PAYLOAD_JSON, 'one', '$.aeat') END AS HAS_AEAT
    FROM sif_dev.fiscal_queue q WHERE DATABASE() = 'sif_dev'
), queue_order AS (
    SELECT UUID_FACTURA, STATUS, HAS_AEAT,
           CASE WHEN ORDER_TEXT REGEXP '^[1-9][0-9]{0,18}$'
                THEN CAST(ORDER_TEXT AS UNSIGNED) END AS FISCAL_ORDER
    FROM queue_json
)
SELECT q.FISCAL_ORDER, q.STATUS, COUNT(*) AS CANDIDATE_COPIES,
       SUM(q.HAS_AEAT = 1) AS COPIES_WITH_AEAT,
       SUM(f.UUID_FACTURA IS NOT NULL) AS COPIES_WITH_INVOICE,
       SUM(r.ID IS NOT NULL) AS COPIES_WITH_DIFFERENT_RECORD_OWNER
FROM queue_order q
LEFT JOIN sif_dev.factura_registres r ON r.FISCAL_ORDER = q.FISCAL_ORDER
LEFT JOIN sif_dev.factura f ON BINARY f.UUID_FACTURA = BINARY q.UUID_FACTURA
WHERE q.FISCAL_ORDER IS NULL OR q.FISCAL_ORDER > 9223372036854775807
   OR r.ID IS NULL OR NOT (BINARY r.UUID_FACTURA = BINARY q.UUID_FACTURA)
GROUP BY q.FISCAL_ORDER, q.STATUS
ORDER BY q.FISCAL_ORDER, q.STATUS;

-- 5. Dependent evidence, counts only. Missing native registrations require
-- attribution; not every historical invoice necessarily has a native row.
SELECT
 (SELECT COUNT(*) FROM sif_dev.factura f WHERE NOT EXISTS (
   SELECT 1 FROM sif_dev.factura_registres r WHERE BINARY r.UUID_FACTURA = BINARY f.UUID_FACTURA
 )) AS INVOICES_WITHOUT_RECORD,
 (SELECT COUNT(*) FROM sif_dev.factura_documents d WHERE NOT EXISTS (
   SELECT 1 FROM sif_dev.factura_registres r WHERE BINARY r.UUID_FACTURA = BINARY d.UUID_FACTURA
 )) AS DOCUMENTS_WITHOUT_RECORD,
 (SELECT COUNT(*) FROM sif_dev.aeat_submission_attempt a WHERE NOT EXISTS (
   SELECT 1 FROM sif_dev.factura_registres r WHERE r.ID = a.FACTURA_REGISTRE_ID
 )) AS ATTEMPTS_WITHOUT_RECORD,
 (SELECT COUNT(*) FROM sif_dev.factura_registre_control a WHERE NOT EXISTS (
   SELECT 1 FROM sif_dev.factura_registres r WHERE r.ID = a.FACTURA_REGISTRE_ID
 ) OR (a.PREVIOUS_REGISTRE_ID IS NOT NULL AND NOT EXISTS (
   SELECT 1 FROM sif_dev.factura_registres r WHERE r.ID = a.PREVIOUS_REGISTRE_ID
 ))) AS CONTROLS_WITHOUT_RECORD
WHERE DATABASE() = 'sif_dev';

ROLLBACK;
