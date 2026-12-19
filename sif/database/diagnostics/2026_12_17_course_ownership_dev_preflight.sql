-- #2179 / #2182 · DEV read-only preflight, 17/12/2026.
-- Run block A first. Stop unless target is sif_dev on the authorized DEV
-- server and the required columns/engines are present. No USE, DDL, DML,
-- grants, row locks or activation. Only aggregate counts, no personal data.
-- This is an inventory, NOT proof of ownership, permission or journal integrity.
-- The queries have not been executed against the hosting database.

-- A. Check actual target and physical tables/column widths.
SELECT DATABASE() AS selected_database,
       CASE WHEN DATABASE() = 'sif_dev' THEN 'DEV_ONLY' ELSE 'STOP' END AS target;
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE DATABASE() = 'sif_dev' AND TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('shared_receipt_verified_owner', 'sif_audit_event',
                     'redsys_payment_intent', 'commercial_operation',
                     'payment_transaction', 'enrollment_payment_flow_lock',
                     'enrollment_fund_movement', 'fiscal_document_identity_binding')
ORDER BY TABLE_NAME;

SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, DATETIME_PRECISION
FROM information_schema.COLUMNS
WHERE DATABASE() = 'sif_dev' AND TABLE_SCHEMA = DATABASE()
  AND ((TABLE_NAME = 'shared_receipt_verified_owner'
        AND COLUMN_NAME IN ('DS_ORDER','ID_INSC','EVIDENCE_REF','VERIFIED_BY','VERIFIED_AT'))
    OR (TABLE_NAME = 'sif_audit_event'
        AND COLUMN_NAME IN ('UUID_EVENT','REQUEST_ID','CORRELATION_ID','CAUSATION_ID',
                            'ACTION','RESULT','RESOURCE_TYPE','RESOURCE_ID','ACTOR_ID',
                            'SOURCE_ENVIRONMENT','BEFORE_HASH','AFTER_HASH','CHANGESET_JSON','OCCURRED_AT')))
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- B. Count certificates by route, not by student/payer identity.
-- A registered row (managed or legacy) is NOT necessarily valid or current.
SELECT CASE WHEN r.DS_ORDER IS NULL THEN 'UNMATCHED_INTENT'
            WHEN r.SOURCE_TYPE = 'CURS' THEN 'CURS'
            ELSE 'OTHER_INTENT' END AS route_category,
       CASE WHEN LEFT(CAST(o.EVIDENCE_REF AS BINARY),16) =
                      CAST('course-owner-v1:' AS BINARY)
            THEN 'MANAGED_PREFIX' ELSE 'OTHER_REFERENCE' END AS reference_category,
       COUNT(*) AS certificate_rows
FROM shared_receipt_verified_owner o
LEFT JOIN redsys_payment_intent r
  ON CAST(r.DS_ORDER AS BINARY) = CAST(o.DS_ORDER AS BINARY)
WHERE DATABASE() = 'sif_dev'
GROUP BY route_category, reference_category
ORDER BY route_category, reference_category;

-- C. Inventory versions of candidate audit records. Any v1 ISSUE/REVOKE
-- is incompatible with the v2 candidate reader; do not rewrite or migrate it.
-- Report only recognized versions; never echo arbitrary JSON values.
SELECT CASE WHEN ACTION = 'COURSE_OWNER_ISSUE' THEN 'OWNER_ISSUE'
            WHEN ACTION = 'COURSE_OWNER_REVOKE' THEN 'OWNER_REVOKE'
            WHEN ACTION = 'COURSE_TRANSFER_CONSENT_CAPTURE' THEN 'CONSENT_CAPTURE'
            ELSE 'UNEXPECTED_ACTION' END AS event_category,
       CASE
         WHEN CHANGESET_JSON IS NULL OR JSON_VALID(CHANGESET_JSON) = 0 THEN 'INVALID_JSON'
         WHEN JSON_TYPE(JSON_EXTRACT(CHANGESET_JSON,'$.version')) = 'INTEGER'
          AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.version')) = '1' THEN 'V1'
         WHEN JSON_TYPE(JSON_EXTRACT(CHANGESET_JSON,'$.version')) = 'INTEGER'
          AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.version')) = '2' THEN 'V2'
         ELSE 'OTHER_OR_MISSING'
       END AS payload_version,
       COUNT(*) AS event_rows
FROM sif_audit_event
WHERE DATABASE() = 'sif_dev'
  AND RESOURCE_TYPE IN ('COURSE_OWNER_CERT','COURSE_TRANSFER_CONSENT')
GROUP BY event_category, payload_version
ORDER BY event_category, payload_version;

-- D. Structural certificate/journal gaps. Exact canonical prefix and
-- correlation are derived only for the existing alphanumeric DS_ORDER scope.
-- Counts are diagnostic: the PHP reader must still verify digests and evidence.
SELECT COUNT(*) AS malformed_managed_reference_count
FROM shared_receipt_verified_owner o
WHERE DATABASE() = 'sif_dev'
  AND LEFT(CAST(o.EVIDENCE_REF AS BINARY),16) = CAST('course-owner-v1:' AS BINARY)
  AND (NOT REGEXP_LIKE(o.DS_ORDER,'^[A-Za-z0-9]{1,40}$','c')
       OR o.ID_INSC <= 0
       OR CAST(o.EVIDENCE_REF AS BINARY) <>
          CAST(CONCAT('course-owner-v1:',
            SHA2(CONCAT('["',o.DS_ORDER,'",',o.ID_INSC,']'),256)) AS BINARY))
HAVING DATABASE() = 'sif_dev';

SELECT COUNT(*) AS managed_without_issue_event_count
FROM shared_receipt_verified_owner o
WHERE DATABASE() = 'sif_dev'
  AND LEFT(CAST(o.EVIDENCE_REF AS BINARY),16) = CAST('course-owner-v1:' AS BINARY)
  AND NOT EXISTS (
    SELECT 1 FROM sif_audit_event a
    WHERE a.RESOURCE_TYPE = 'COURSE_OWNER_CERT'
      AND a.ACTION = 'COURSE_OWNER_ISSUE'
      AND CAST(a.CORRELATION_ID AS BINARY) = CAST(SUBSTRING(o.EVIDENCE_REF,17) AS BINARY)
      AND a.RESOURCE_ID = CAST(o.ID_INSC AS CHAR)
  )
HAVING DATABASE() = 'sif_dev';

SELECT COUNT(*) AS issue_without_matching_managed_certificate_count
FROM sif_audit_event a
WHERE DATABASE() = 'sif_dev'
  AND a.RESOURCE_TYPE = 'COURSE_OWNER_CERT' AND a.ACTION = 'COURSE_OWNER_ISSUE'
  AND NOT EXISTS (
    SELECT 1 FROM shared_receipt_verified_owner o
    WHERE CAST(o.EVIDENCE_REF AS BINARY) =
          CAST(CONCAT('course-owner-v1:',a.CORRELATION_ID) AS BINARY)
      AND a.RESOURCE_ID = CAST(o.ID_INSC AS CHAR)
  )
HAVING DATABASE() = 'sif_dev';

-- Only counts of ambiguous audit groups; no correlation IDs are returned.
SELECT COUNT(*) AS duplicate_consent_scope_count
FROM (
    SELECT CORRELATION_ID
    FROM sif_audit_event
    WHERE DATABASE() = 'sif_dev' AND RESOURCE_TYPE = 'COURSE_TRANSFER_CONSENT'
    GROUP BY CORRELATION_ID
    HAVING COUNT(*) > 1
) anomalies
HAVING DATABASE() = 'sif_dev';

-- E. Confirmed payments by online receipt link (all sources; no bank-method
-- inference from DS_ORDER alone, no attribution or ownership inferred).
SELECT CASE WHEN DS_ORDER IS NULL OR DS_ORDER = '' THEN 'NO_DS_ORDER'
            ELSE 'HAS_DS_ORDER' END AS receipt_reference_category,
       COUNT(*) AS confirmed_charge_rows
FROM payment_transaction
WHERE DATABASE() = 'sif_dev' AND TIPUS_MOVIMENT = 'CHARGE' AND ESTAT = 'CONFIRMED'
GROUP BY receipt_reference_category;
