-- UC-006/015/016/021: read-only inspection AFTER DEV/TEST migration 000015.
-- Never run on PRE/PROD or infer approval from an empty result.
-- Run on a COPY in phpMyAdmin. All statements below are SELECT-only
-- except the local @group_idpag variable assignment (not persisted).
SET @group_idpag = 0;

-- A. Durable transferred responsibility and its immutable decision identity.
SELECT UUID_OPERATION, IDPAG, SCHOOL_PARTY_REF, AUTHORIZATION_REF,
       AUTHORIZED_ACTOR, DECISION_VERSION, FISCAL_RECIPIENT_MODE,
       ASSUMED_OUTSTANDING, HISTORIC_CONFIRMED_CHARGES,
       ORIGINAL_SNAPSHOT_SHA256, ORIGINAL_FAMILY_SHA256, STATUS, COMMITTED_AT
FROM group_school_payer_assumption
WHERE IDPAG = @group_idpag;

-- B. Participant set (MySQL 8 JSON_TABLE); verify no duplicate enrollment,
-- exact unpaid cents, and the complete F1 family is represented.
SELECT x.IDPAG, x.ID_INSC, x.OUTSTANDING, x.HISTORIC_CHARGES,
       x.DUPLICATES,
       x.ASSUMED_OUTSTANDING,
       x.SUM_OUTSTANDING,
       x.ASSUMED_OUTSTANDING - x.SUM_OUTSTANDING AS DELTA
FROM (
    SELECT g.IDPAG, jt.ID_INSC, jt.OUTSTANDING, jt.HISTORIC_CHARGES,
           COUNT(*) OVER (PARTITION BY g.IDPAG, jt.ID_INSC) AS DUPLICATES,
           g.ASSUMED_OUTSTANDING,
           SUM(jt.OUTSTANDING) OVER (PARTITION BY g.IDPAG) AS SUM_OUTSTANDING
    FROM group_school_payer_assumption g,
         JSON_TABLE(g.PARTICIPANTS_JSON, '$[*]' COLUMNS (
             ID_INSC BIGINT PATH '$.id_insc',
             OUTSTANDING DECIMAL(12,2) PATH '$.outstanding',
             HISTORIC_CHARGES DECIMAL(12,2) PATH '$.historic_confirmed_charges'
         )) AS jt
    WHERE g.IDPAG = @group_idpag
) x ORDER BY x.ID_INSC;

-- C. Every original enrollment must have CURS AND USOC blocked.
SELECT p.ID_INSC, channels.SOURCE_TYPE AS CHANNEL, b.REASON_CODE,
       b.ACTOR_ID, b.BLOCKED_AT,
       CASE WHEN b.ID IS NULL THEN 'MISSING'
            WHEN b.REASON_CODE <> 'PAYER_TRANSFER' THEN 'CONFLICT'
            ELSE 'OK' END AS SOURCE_BLOCK_STATE
FROM group_school_payer_assumption g
CROSS JOIN JSON_TABLE(g.PARTICIPANTS_JSON, '$[*]' COLUMNS (
    ID_INSC BIGINT PATH '$.id_insc'
)) AS p
CROSS JOIN (SELECT 'CURS' AS SOURCE_TYPE UNION ALL SELECT 'USOC_ALUMNE') channels
LEFT JOIN payment_link_source_block b
  ON b.SOURCE_TYPE = channels.SOURCE_TYPE
 AND b.SOURCE_ID = CAST(p.ID_INSC AS CHAR)
 AND b.IDPAG = g.IDPAG
WHERE g.IDPAG = @group_idpag
ORDER BY p.ID_INSC, channels.SOURCE_TYPE;

-- D. No active generic bearer link can survive a committed takeover.
SELECT pl.UUID_PAYMENT_LINK, pl.STATUS, pl.REVOKED_AT, pl.REVOKED_BY,
       pl.REVOKE_REASON
FROM payment_link pl
JOIN group_school_payer_assumption g
  ON g.UUID_OPERATION = pl.UUID_OPERATION
WHERE g.IDPAG = @group_idpag
  AND pl.STATUS = 'ACTIVE';

-- E. PENDING/REVIEW original Redsys intents are anomalies after COMMITTED;
-- PROCESSED and CANCELLED are historic, but check revocation audits as well.
SELECT i.UUID_INTENT, i.DS_ORDER, i.SOURCE_TYPE, i.SOURCE_ID, i.STATUS,
       r.REASON_CODE AS REVOKE_REASON,
       n.ID AS CALLBACK_ID, pt.UUID_PAYMENT AS CHARGE_UUID
FROM redsys_payment_intent i
JOIN group_school_payer_assumption g ON g.IDPAG = i.IDPAG
LEFT JOIN redsys_payment_intent_revocation r ON r.UUID_INTENT = i.UUID_INTENT
LEFT JOIN redsys_notifications n ON n.DS_ORDER = i.DS_ORDER
LEFT JOIN payment_transaction pt ON pt.DS_ORDER = i.DS_ORDER
WHERE g.IDPAG = @group_idpag
ORDER BY i.SOURCE_TYPE, i.UUID_INTENT;

-- F. A new original-group CHARGE after takeover must not appear until the
-- separate, authorized SCHOOL checkout and payment lane is fully implemented.
SELECT pt.UUID_PAYMENT, pt.IDPAG, pt.IMPORT, pt.METODE, pt.ESTAT,
       pt.DS_ORDER, pt.CREATED_AT, g.COMMITTED_AT
FROM payment_transaction pt
JOIN group_school_payer_assumption g ON g.IDPAG = pt.IDPAG
WHERE g.IDPAG = @group_idpag
  AND pt.TIPUS_MOVIMENT = 'CHARGE'
  AND pt.CREATED_AT > g.COMMITTED_AT
ORDER BY pt.CREATED_AT;

-- G. Original confirmed CHARGE is immutable, and its GLOBAL allocation
-- must still reconcile (do not multiply allocation rows by fund rows).
SELECT pt.UUID_PAYMENT, pt.IMPORT AS RECEIPT_AMOUNT,
       COALESCE(SUM(pa.IMPORT_ASSIGNAT),0) AS ALLOCATED_TOTAL,
       pt.IMPORT - COALESCE(SUM(pa.IMPORT_ASSIGNAT),0) AS DELTA
FROM payment_transaction pt
JOIN group_school_payer_assumption g ON g.IDPAG = pt.IDPAG
LEFT JOIN payment_allocation pa ON pa.UUID_PAYMENT = pt.UUID_PAYMENT
WHERE g.IDPAG = @group_idpag AND pt.ESTAT = 'CONFIRMED'
GROUP BY pt.UUID_PAYMENT, pt.IMPORT
ORDER BY pt.UUID_PAYMENT;
