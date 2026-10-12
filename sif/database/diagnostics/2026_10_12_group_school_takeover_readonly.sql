-- UC-006 / #679 #702 #741 #747 #775: SCHOOL PAYER PREVIEW
-- READ ONLY SQL. Run only on an isolated TEST copy via phpMyAdmin.
-- The next two statements set CONNECTION VARIABLES, not persisted records.
-- Never take a nonzero diagnostic as permission to create a CHARGE/F1.
SET @school_group_uuid = '11111111-1111-4111-8111-111111111111';
SET @school_group_idpag = 0;

-- A. Original SIF commercial group; source ID must be IDPAG:<idpag>
SELECT UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, PRODUCT_TYPE,
       STATUS, CURRENCY, NET_AMOUNT, UUID_FACTURA
FROM commercial_operation
WHERE UUID_OPERATION = @school_group_uuid
  AND SOURCE_ID = CONCAT('IDPAG:', @school_group_idpag);

-- B. Per-enrollment materialized F1 coverage (not a lifecycle balance).
SELECT fl.SOURCE_ID AS ID_INSC, COUNT(DISTINCT fl.UUID_FACTURA) AS INVOICES,
       SUM(oil.LINKED_AMOUNT) AS MATERIALIZED_NET
FROM commercial_operation_line col
JOIN operation_line_invoice_link oil ON oil.UUID_LINE = col.UUID_LINE
JOIN factura_linia fl ON fl.ID = oil.FACTURA_LINE_ID
WHERE col.UUID_OPERATION = @school_group_uuid
  AND fl.SOURCE_TYPE = 'INSCRIPCIO'
GROUP BY fl.SOURCE_ID ORDER BY CAST(fl.SOURCE_ID AS UNSIGNED);

-- C. Payment integrity: global receipt total must equal ALL allocations,
-- including any allocation outside the selected family.
SELECT pt.UUID_PAYMENT, pt.IDPAG, pt.TIPUS_MOVIMENT, pt.ESTAT,
       pt.IMPORT AS RECEIPT_AMOUNT,
       COALESCE(SUM(pa.IMPORT_ASSIGNAT), 0) AS TOTAL_ALLOCATED,
       (pt.IMPORT - COALESCE(SUM(pa.IMPORT_ASSIGNAT), 0)) AS DIFFERENCE
FROM payment_transaction pt
LEFT JOIN payment_allocation pa ON pa.UUID_PAYMENT = pt.UUID_PAYMENT
WHERE pt.IDPAG = @school_group_idpag
GROUP BY pt.UUID_PAYMENT, pt.IDPAG, pt.TIPUS_MOVIMENT, pt.ESTAT, pt.IMPORT
ORDER BY pt.UUID_PAYMENT;

-- D. For every invoice, allocation and fund lots MUST match.
-- The GROUP BY is deliberately separate to avoid multiplying allocations.
SELECT a.UUID_FACTURA, a.ALLOCATED,
       COALESCE(f.FUNDS,0) AS FUNDS,
       a.ALLOCATED - COALESCE(f.FUNDS,0) AS DIFFERENCE
FROM (
    SELECT pa.UUID_FACTURA, SUM(pa.IMPORT_ASSIGNAT) AS ALLOCATED
    FROM payment_allocation pa
    JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
    WHERE pt.IDPAG = @school_group_idpag
    GROUP BY pa.UUID_FACTURA
) a
LEFT JOIN (
    SELECT UUID_FACTURA, SUM(IMPORT) AS FUNDS
    FROM enrollment_fund_movement
    WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
    GROUP BY UUID_FACTURA
) f ON f.UUID_FACTURA = a.UUID_FACTURA
ORDER BY a.UUID_FACTURA;

-- E. No REVIEW, PENDING-with-notification, or foreign source channel.
SELECT i.UUID_INTENT, i.SOURCE_TYPE, i.SOURCE_ID,
       i.STATUS, i.DS_ORDER,
       (n.ID IS NOT NULL) AS HAS_CALLBACK
FROM redsys_payment_intent i
LEFT JOIN redsys_notifications n ON n.DS_ORDER = i.DS_ORDER
WHERE i.IDPAG = @school_group_idpag
ORDER BY i.UUID_INTENT;

-- F. Rectifications of any group invoice require fiscal review.
SELECT f.UUID_FACTURA, fr.UUID_FACTURA_RECTIFICADA,
       fr.UUID_FACTURA_RECTIFICATIVA
FROM factura f
JOIN factura_rectificacio fr
  ON fr.UUID_FACTURA_RECTIFICADA = f.UUID_FACTURA
  OR fr.UUID_FACTURA_RECTIFICATIVA = f.UUID_FACTURA
WHERE EXISTS (
  SELECT 1 FROM factura_linia fl
  JOIN operation_line_invoice_link oil ON oil.FACTURA_LINE_ID = fl.ID
  JOIN commercial_operation_line col ON col.UUID_LINE = oil.UUID_LINE
  WHERE col.UUID_OPERATION = @school_group_uuid
    AND fl.UUID_FACTURA = f.UUID_FACTURA
);

-- G. Link blocks: WITHDRAWAL or COURSE_CHANGE require a separate lifecycle.
SELECT SOURCE_TYPE, SOURCE_ID, IDPAG, REASON_CODE, BLOCKED_AT
FROM payment_link_source_block
WHERE IDPAG = @school_group_idpag
ORDER BY SOURCE_ID, SOURCE_TYPE;

-- H. Direct GRUP payment links must be reconciled/revoked as well.
SELECT pl.UUID_PAYMENT_LINK, pl.STATUS, pl.EXPECTED_AMOUNT,
       pl.REVOKED_AT, pl.REVOKE_REASON
FROM payment_link pl
WHERE pl.UUID_OPERATION = @school_group_uuid
ORDER BY pl.CREATED_AT;

-- I. Withdrawn-course debt authorizations on this IDPAG: active links
-- and REDSYS_PENDING must not be ignored when changing group payer.
SELECT UUID_AUTH, ID_INSC, UUID_FACTURA, AMOUNT, STATE, DS_ORDER
FROM withdrawn_course_debt_authorization
WHERE IDPAG = @school_group_idpag
ORDER BY ID_INSC, CREATED_AT;

-- J. Lifecycle fund changes: NO automatic school transfer for these cases.
SELECT fm.ID_INSC_ORIGEN, fm.ID_INSC_DESTI, fm.MOVEMENT_TYPE,
       fm.UUID_FACTURA, fm.UUID_PAYMENT, fm.IMPORT
FROM enrollment_fund_movement fm
WHERE fm.ID_INSC_ORIGEN IN (
   SELECT CAST(fl.SOURCE_ID AS UNSIGNED) FROM factura_linia fl
   JOIN operation_line_invoice_link oil ON oil.FACTURA_LINE_ID = fl.ID
   JOIN commercial_operation_line col ON col.UUID_LINE = oil.UUID_LINE
   WHERE col.UUID_OPERATION = @school_group_uuid
     AND fl.SOURCE_TYPE = 'INSCRIPCIO'
) OR fm.ID_INSC_DESTI IN (
   SELECT CAST(fl.SOURCE_ID AS UNSIGNED) FROM factura_linia fl
   JOIN operation_line_invoice_link oil ON oil.FACTURA_LINE_ID = fl.ID
   JOIN commercial_operation_line col ON col.UUID_LINE = oil.UUID_LINE
   WHERE col.UUID_OPERATION = @school_group_uuid
     AND fl.SOURCE_TYPE = 'INSCRIPCIO'
)
ORDER BY fm.ID;
