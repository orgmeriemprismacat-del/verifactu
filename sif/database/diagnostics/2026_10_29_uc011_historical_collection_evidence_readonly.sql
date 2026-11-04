-- UC-011 / REVIEW ONLY. Economic status of historical invoices is not
-- independently proved by the fact that a SIF payment has SOURCE_CHANNEL=MIGRACIO.
-- No raw customer data, NIF, names, individual IDs or amounts are exported.
-- Run on one consistent SIF snapshot *after* canonical schema/ledger checks.
-- A reported CONFIRMED payment is a SIF state, not a bank statement.
SELECT
    f.ESTAT_COBRAMENT,
    COUNT(*) AS historical_invoice_count,
    SUM(CASE WHEN COALESCE(x.confirmed_charge_rows, 0) = 0 THEN 1 ELSE 0 END)
        AS invoices_without_confirmed_sif_charge,
    SUM(CASE WHEN COALESCE(x.confirmed_charge_rows, 0) > 0
             AND COALESCE(x.confirmed_non_migration_charge_rows, 0) = 0
             THEN 1 ELSE 0 END)
        AS invoices_with_only_migration_channel_charges,
    SUM(CASE WHEN COALESCE(x.confirmed_non_migration_charge_rows, 0) > 0 THEN 1 ELSE 0 END)
        AS invoices_with_other_channel_charges_review_only
FROM factura AS f
LEFT JOIN (
    SELECT pa.UUID_FACTURA,
        SUM(CASE WHEN pt.ESTAT = 'CONFIRMED'
                       AND pt.TIPUS_MOVIMENT = 'CHARGE'
                 THEN 1 ELSE 0 END) AS confirmed_charge_rows,
        SUM(CASE WHEN pt.ESTAT = 'CONFIRMED'
                       AND pt.TIPUS_MOVIMENT = 'CHARGE'
                       AND pt.SOURCE_CHANNEL <> 'MIGRACIO'
                 THEN 1 ELSE 0 END) AS confirmed_non_migration_charge_rows
    FROM payment_allocation AS pa
    INNER JOIN payment_transaction AS pt
        ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
    GROUP BY pa.UUID_FACTURA
) AS x ON x.UUID_FACTURA = f.UUID_FACTURA
WHERE f.ESTAT_FACTURA = 'HISTORICAL'
  AND f.SOURCE_CHANNEL = 'MIGRACIO'
GROUP BY f.ESTAT_COBRAMENT
ORDER BY f.ESTAT_COBRAMENT;
