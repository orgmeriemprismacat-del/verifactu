-- UC-015. READ ONLY. Run in sif_dev / sif_test through phpMyAdmin.
-- This inventory NEVER authorizes a payment or fiscal emission.
-- Query is aggregate-only: never emit raw NIF, personal address, keys or tokens.
SELECT DATABASE() AS sif_database, CURRENT_TIMESTAMP AS inspected_at;

SELECT
    co.UUID_OPERATION,
    co.SOURCE_ID,
    co.STATUS AS operation_status,
    COUNT(DISTINCT l.UUID_LINE) AS commercial_lines,
    COUNT(DISTINCT CASE WHEN p.PARTY_ROLE = 'BILLING_RECIPIENT'
        THEN p.PARTY_KEY ELSE NULL END) AS distinct_billing_parties,
    COUNT(DISTINCT CASE WHEN p.PARTY_ROLE = 'BILLING_RECIPIENT'
        THEN NULLIF(TRIM(p.NIF_CIF), '') ELSE NULL END) AS distinct_recipient_documents,
    SUM(l.NET_AMOUNT) AS commercial_lines_total_eur,
    MIN(co.NET_AMOUNT) AS contract_total_eur,
    COUNT(DISTINCT CASE WHEN p.PARTY_ROLE <> 'BILLING_RECIPIENT'
        THEN l.UUID_LINE ELSE NULL END) AS unsupported_payer_only_lines
FROM commercial_operation co
JOIN commercial_operation_line l ON l.UUID_OPERATION = co.UUID_OPERATION
JOIN commercial_operation_party p
    ON p.UUID_OPERATION = l.UUID_OPERATION
   AND p.PARTY_KEY = l.PARTICIPANT_PARTY_KEY
WHERE co.SOURCE_TYPE = 'PACK_PAYMENT'
  AND co.CURRENCY = 'EUR'
GROUP BY co.UUID_OPERATION, co.SOURCE_ID, co.STATUS
ORDER BY distinct_recipient_documents DESC, co.SOURCE_ID
LIMIT 300;

-- This must show 0 rows for a candidate operation before any new F1:
-- a fiscal origin may exist although its commercial line materialization
-- or the historic primary UUID_FACTURA pointer is absent.
SELECT
    co.UUID_OPERATION,
    COUNT(DISTINCT fr.UUID_FACTURA) AS total_pack_origin_invoices,
    COUNT(DISTINCT fl.UUID_FACTURA) AS linked_commercial_invoices
FROM commercial_operation co
LEFT JOIN fact_rels fr
    ON fr.SOURCE_TYPE = 'PACK'
   AND fr.RELATION_TYPE = 'ORIGIN'
   AND fr.IDPAG = CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(co.SOURCE_ID, '|', 1), ':', -1) AS UNSIGNED)
LEFT JOIN commercial_operation_line col ON col.UUID_OPERATION = co.UUID_OPERATION
LEFT JOIN operation_line_invoice_link olil ON olil.UUID_LINE = col.UUID_LINE
LEFT JOIN factura_linia fl ON fl.ID = olil.FACTURA_LINE_ID
WHERE co.SOURCE_TYPE = 'PACK_PAYMENT'
  AND co.SOURCE_ID REGEXP '^IDPAG:[0-9]+[|]PACK:[0-9]+$'
GROUP BY co.UUID_OPERATION
HAVING COUNT(DISTINCT fr.UUID_FACTURA) > COUNT(DISTINCT fl.UUID_FACTURA)
ORDER BY total_pack_origin_invoices DESC
LIMIT 300;
