-- #2005 / #2031 / PR #2206. Execute only on an isolated synthetic/anonymized DEV dataset.
-- SELECT-only aggregate, never return UUID, IDPAG or personal records.
-- A flag for reconciliation is not a payment allocation or a student match.
SELECT
  COUNT(*) AS confirmed_positive_receipts,
  COALESCE(SUM(COALESCE(p.IDPAG,0)<=0 AND NOT EXISTS (
    SELECT 1 FROM payment_allocation a WHERE a.UUID_PAYMENT=p.UUID_PAYMENT
      AND a.IMPORT_ASSIGNAT>0
  ) AND NOT EXISTS (
    SELECT 1 FROM enrollment_fund_movement m WHERE m.UUID_PAYMENT=p.UUID_PAYMENT
      AND m.ID_INSC_DESTI>0
  )),0) AS no_idpag_allocation_or_destination_clue,
  COALESCE(SUM(p.IDPAG>0 AND NOT EXISTS (
    SELECT 1 FROM payment_allocation a WHERE a.UUID_PAYMENT=p.UUID_PAYMENT
      AND a.IMPORT_ASSIGNAT>0
  )),0) AS commercial_group_without_allocation,
  COALESCE(SUM(p.IDPAG>0 AND EXISTS (
    SELECT 1 FROM payment_allocation a
    WHERE a.UUID_PAYMENT=p.UUID_PAYMENT AND a.IMPORT_ASSIGNAT>0
    AND NOT EXISTS (
      SELECT 1 FROM enrollment_fund_movement m
      WHERE m.UUID_PAYMENT=p.UUID_PAYMENT AND m.UUID_FACTURA=a.UUID_FACTURA
        AND m.ID_INSC_DESTI>0 AND m.IMPORT>0 AND COALESCE(m.ID_INSC_ORIGEN,0)=0
        AND ((p.TIPUS_MOVIMENT='CHARGE' AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION')
          OR (p.TIPUS_MOVIMENT='COMPENSATION' AND m.MOVEMENT_TYPE='COMPENSATION_ALLOCATION'))
    )
  )),0) AS allocation_without_destination_evidence
FROM payment_transaction p
WHERE p.ESTAT='CONFIRMED' AND p.IMPORT>0
  AND ((p.TIPUS_MOVIMENT='CHARGE' AND p.METODE<>'COMPENSACIO')
    OR (p.TIPUS_MOVIMENT='COMPENSATION' AND p.METODE='COMPENSACIO'));
