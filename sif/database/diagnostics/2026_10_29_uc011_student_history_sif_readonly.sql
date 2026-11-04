-- UC-011 source-only SQL export contract. Execute SELECT statements separately
-- to five CSV files as documented. DO NOT use this to INSERT a new economic
-- ledger or to claim invoices are individually attributable by billing group.

-- invoices.csv
SELECT UUID_FACTURA, NUM_VISIBLE, TOTAL, ESTAT_FACTURA, ESTAT_AEAT,
       SOURCE_CHANNEL, DATA_EMISSIO
FROM factura ORDER BY UUID_FACTURA;

-- relations.csv (both INSCRIPCIO direct and HISTORIC group-only links)
SELECT UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, RELATION_TYPE, FACTURA_RELACIONADA
FROM fact_rels
WHERE SOURCE_TYPE IN ('INSCRIPCIO', 'HISTORIC_WEB_FACTURES')
ORDER BY UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, ID;

-- payments.csv: confirmed status is SIF state, not new external bank proof
SELECT UUID_PAYMENT, TIPUS_MOVIMENT, ESTAT, SOURCE_CHANNEL, IMPORT,
       DATA_MOVIMENT, IDPAG
FROM payment_transaction ORDER BY UUID_PAYMENT;

-- allocations.csv: canonical invoice allocations; one payment may serve N invoices
SELECT ID, UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
FROM payment_allocation ORDER BY ID;

-- Review relevant UC-071 / UC-072 lifecycle tables separately. Never turn
-- DATA_BAIXA into a REFUND or change-course text into a fund movement.
