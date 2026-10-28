-- 28/10/2026 · WEB-DEV data reconciliation, SELECT-ONLY.
-- Run AFTER schema inventory confirms every referenced table is present.
-- Results contain technical identifiers; store privately, NEVER in Git.
-- Run this unchanged again after approved DDL/backfills for postflight.
-- The empty ENTITAT field is NORMAL; do not drop any enrollment for it.
SELECT DATABASE() AS selected_schema,
       CASE WHEN DATABASE()='web_dev' THEN 'EXPECTED_DEV'
            ELSE 'STOP_WRONG_DATABASE' END AS environment_gate;

SELECT COUNT(*) AS enrollment_rows,
       COUNT(DISTINCT ID) AS distinct_enrollment_ids,
       COUNT(DISTINCT CASE WHEN IDPAG>0 THEN IDPAG END) AS positive_idpag_count,
       SUM(CASE WHEN IDPAG<=0 THEN 1 ELSE 0 END) AS nonpositive_idpag_rows,
       SUM(CASE WHEN ENTITAT IS NULL OR TRIM(ENTITAT)='' THEN 1 ELSE 0 END)
         AS blank_entity_rows_normal_not_excluded,
       SUM(CASE WHEN FACTURA_RELACIONADA IS NOT NULL
                     AND FACTURA_RELACIONADA<=0 THEN 1 ELSE 0 END)
         AS nonpositive_group_rows
FROM inscripcions;
SELECT TIPUS_INSC,TIPUS_DESC,VALID_DESC,FRACCIONAT,
       COUNT(*) AS enrollment_rows,
       COALESCE(SUM(A_PAGAR),0) AS approved_legacy_amount,
       COALESCE(SUM(PAGAMENT),0) AS legacy_paid_field_not_bank_proof
FROM inscripcions
GROUP BY TIPUS_INSC,TIPUS_DESC,VALID_DESC,FRACCIONAT;
-- A_PAGAR/PAGAMENT/forma_pagament are historical fields only.
-- NEVER derive SIF CHARGE/REFUND, pending credit or settlement from them.

SELECT IDPAG,COUNT(*) AS enrollment_count,
       COUNT(DISTINCT FACTURA_RELACIONADA) AS group_keys
FROM inscripcions
WHERE IDPAG>0
GROUP BY IDPAG
HAVING COUNT(*)>1 OR COUNT(DISTINCT FACTURA_RELACIONADA)>1;
-- Shared IDPAG is legitimate in PACK/GRUP: categorize, never renumber.
SELECT COUNT(*) AS group_responsible_rows,
       COUNT(DISTINCT IDPAG) AS distinct_responsible_idpags
FROM respGrups;
SELECT s.ID,s.LAST_IDPAG,
       (SELECT COALESCE(MAX(IDPAG),0) FROM inscripcions) AS enrollment_max,
       (SELECT COALESCE(MAX(IDPAG),0) FROM respGrups) AS group_responsible_max,
       CASE WHEN s.LAST_IDPAG >= GREATEST(
            (SELECT COALESCE(MAX(IDPAG),0) FROM inscripcions),
            (SELECT COALESCE(MAX(IDPAG),0) FROM respGrups)
         ) THEN 'OK_BY_TWO_KNOWN_SOURCES'
         ELSE 'BEHIND_KNOWN_SOURCES' END AS status
FROM idpag_sequence AS s WHERE s.ID=1;

-- WEB bridge is a GROUP-DOCUMENT projection, not an invoice line,
-- personal authorization, fiscal registry or a proof of payment.
SELECT SYNC_STATE,TIPUS_DOCUMENT,COUNT(*) AS link_rows
FROM fact_rels GROUP BY SYNC_STATE,TIPUS_DOCUMENT
ORDER BY SYNC_STATE,TIPUS_DOCUMENT;
SELECT FACTURA_RELACIONADA,LOWER(SIF_UUID_FACTURA) AS normalized_uuid,
       COUNT(*) AS duplicate_rows,
       COUNT(DISTINCT IDEMPOTENCY_KEY) AS distinct_claims
FROM fact_rels
GROUP BY FACTURA_RELACIONADA,LOWER(SIF_UUID_FACTURA)
HAVING COUNT(*)>1;
SELECT COUNT(*) AS invalid_group_or_uuid
FROM fact_rels
WHERE FACTURA_RELACIONADA<=0
   OR SIF_UUID_FACTURA NOT REGEXP
      '^[[:xdigit:]]{8}-[[:xdigit:]]{4}-[[:xdigit:]]{4}-[[:xdigit:]]{4}-[[:xdigit:]]{12}$';
SELECT COUNT(*) AS existing_web_links_without_enrollment_group
FROM fact_rels AS fr
WHERE NOT EXISTS (
 SELECT 1 FROM inscripcions AS i
 WHERE i.FACTURA_RELACIONADA=fr.FACTURA_RELACIONADA
);
SELECT COUNT(*) AS conflicting_document_type_per_uuid
FROM (SELECT SIF_UUID_FACTURA FROM fact_rels
      GROUP BY SIF_UUID_FACTURA
      HAVING COUNT(DISTINCT TIPUS_DOCUMENT)>1) AS conflicts;

-- Price evidence: only snapshots explicitly committed by approved enrollment
-- flows are trustworthy. Do not fabricate historic snapshots from today's
-- course price or retroactively fill unapproved discounts.
SELECT COUNT(*) AS pricing_snapshot_rows,
       COALESCE(SUM(BASE_AMOUNT),0) AS total_original,
       COALESCE(SUM(DISCOUNT_AMOUNT),0) AS total_discount,
       COALESCE(SUM(NET_AMOUNT),0) AS total_approved
FROM course_enrollment_pricing_snapshot;
SELECT COUNT(*) AS pricing_snapshots_without_enrollment
FROM course_enrollment_pricing_snapshot AS p
WHERE NOT EXISTS (SELECT 1 FROM inscripcions AS i WHERE i.ID=p.ID_INSC);
SELECT COUNT(*) AS stacked_coupon_snapshots_without_enrollment
FROM course_enrollment_stacked_coupon_snapshot AS p
WHERE NOT EXISTS (SELECT 1 FROM inscripcions AS i WHERE i.ID=p.ID_INSC);
SELECT COUNT(*) AS group_quote_rows,
       COUNT(DISTINCT IDPAG) AS quoted_group_idpags
FROM uc091_group_quote_snapshot;
SELECT COUNT(*) AS group_quote_without_responsible_or_enrollment
FROM uc091_group_quote_snapshot AS q
WHERE NOT EXISTS (SELECT 1 FROM respGrups AS r WHERE r.IDPAG=q.IDPAG)
  AND NOT EXISTS (SELECT 1 FROM inscripcions AS i WHERE i.IDPAG=q.IDPAG);
-- PENDING links remain PENDING until a verified writer individually
-- revalidates SIF origin, WEB membership, document and idempotency.
