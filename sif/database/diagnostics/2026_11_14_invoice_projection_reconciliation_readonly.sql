-- SIF-DEV / READ ONLY. NO UPDATE, NO DDL.
-- Compare persisted columns with original immutable ALTA and confirmed ledger.
-- An AEAT REJECTED row must still be preserved: do not resend or re-hash.
-- DATA_PAGAMENT denotes first confirmed fully cash-paid settlement, not
-- operation date, course start, callback arrival, compensation, or refund.
-- A null DATA_OPERACIO is NOT reconstructed from a payment date.

SELECT
    f.NUM_VISIBLE, f.UUID_FACTURA,
    f.SOURCE_CHANNEL, f.ESTAT_AEAT, f.ESTAT_COBRAMENT,
    f.TOTAL,
    f.DATA_OPERACIO, f.DATA_PAGAMENT,
    f.EMISSOR_NIF, f.EMISSOR_NOM,
    f.DESCRIPCIO_OPERACIO, f.SIF_CODE, f.SIF_VERSION,
    f.PRODUCTOR_NIF, f.GENERATED_TIMEZONE,
    fr.ID AS ORIGINAL_ALTA_ID, fr.HASH_FACT,
    fr.SIF_CODE AS ALTA_SIF_CODE,
    fr.SIF_VERSION AS ALTA_SIF_VERSION,
    fr.PRODUCTOR_NIF AS ALTA_PRODUCTOR_NIF,
    fr.GENERATED_TIMEZONE AS ALTA_GENERATED_TIMEZONE,
    JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.issuer.nif'))
        AS IMMUTABLE_ISSUER_NIF,
    JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.issuer.name'))
        AS IMMUTABLE_ISSUER_NAME,
    JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.aeat.record.DescripcionOperacion'))
        AS IMMUTABLE_DESCRIPTION,
    JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.system.id'))
        AS IMMUTABLE_SIF_ID,
    JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.system.version'))
        AS IMMUTABLE_VERSION,
    JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.system.producer_nif'))
        AS IMMUTABLE_PRODUCER_NIF,
    JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.aeat.record.FechaHoraHusoGenRegistro'))
        AS IMMUTABLE_GENERATION_TIMESTAMP,
    (
        SELECT MAX(pt.DATA_MOVIMENT)
        FROM payment_allocation pa
        JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
        WHERE pa.UUID_FACTURA = f.UUID_FACTURA
          AND pt.ESTAT = 'CONFIRMED'
          AND pt.TIPUS_MOVIMENT = 'CHARGE'
    ) AS LAST_CONFIRMED_CASH_CHARGE,
    (
        SELECT COALESCE(SUM(CASE
            WHEN pt.TIPUS_MOVIMENT = 'CHARGE' THEN pa.IMPORT_ASSIGNAT
            WHEN pt.TIPUS_MOVIMENT = 'REFUND' THEN -pa.IMPORT_ASSIGNAT
            ELSE 0 END), 0)
        FROM payment_allocation pa
        JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
        WHERE pa.UUID_FACTURA = f.UUID_FACTURA
          AND pt.ESTAT = 'CONFIRMED'
    ) AS NET_CONFIRMED_CASH
FROM factura f
LEFT JOIN factura_registres fr ON fr.ID = (
    SELECT fr2.ID FROM factura_registres fr2
    WHERE fr2.UUID_FACTURA = f.UUID_FACTURA
      AND fr2.TIPUS_REGISTRE = 'ALTA'
    ORDER BY fr2.FISCAL_ORDER ASC, fr2.ID ASC
    LIMIT 1
)
WHERE f.NUM_VISIBLE IN (
    'A2026/002925', 'A2026/002926', 'A2026/002927',
    'A2026/002928', 'A2026/002929', 'A2026/002930',
    'A2026/002931', 'A2026/002932', 'A2026/002933'
)
ORDER BY f.ID DESC;
