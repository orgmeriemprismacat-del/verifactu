-- Diagnòstic SELECT-only per phpMyAdmin, després de crear les dues taules.
-- Seleccionar explícitament la còpia autoritzada; cap USE ni escriptura.
-- Coincideix amb els dos predicats del guard additiu. Una lectura fallida
-- no és un recompte zero. No repara files ni autoritza cap circuit de deute.

SELECT COUNT(*) AS debt_claim_case_invoice_orphans
FROM debt_claim_case AS child_row
WHERE child_row.UUID_FACTURA IS NOT NULL AND NOT EXISTS (
    SELECT 1 FROM factura AS parent_row
    WHERE parent_row.UUID_FACTURA = child_row.UUID_FACTURA
);

SELECT COUNT(*) AS debt_claim_event_case_orphans
FROM debt_claim_event AS child_row
WHERE NOT EXISTS (
    SELECT 1 FROM debt_claim_case AS parent_row
    WHERE parent_row.UUID_CASE = child_row.UUID_CASE
);
