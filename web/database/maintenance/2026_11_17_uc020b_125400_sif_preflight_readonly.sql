-- UC020b 125400 / PAY-DEV SIF-DEV / 17-11-2026
-- READ-ONLY. Run ONLY in PAY-DEV phpMyAdmin against sif_dev.
-- This file must return NO commercial operations and SIF_PARTIES=0.

-- PAY-DEV, execute with the sif_dev database account: a WEB-side orphan
-- is NOT proof that the SIF has no operation or document/case.
-- ANY returned row means STOP. Do not delete or quarantine its WEB receipt.
SELECT o.UUID_OPERATION, o.SOURCE_CHANNEL, o.SOURCE_TYPE, o.SOURCE_ID,
       o.STATUS, o.UUID_INTENT, o.UUID_PAYMENT, o.UUID_FACTURA
FROM sif_dev.commercial_operation o
WHERE o.SOURCE_ID='125400'
   OR EXISTS (
       SELECT 1 FROM sif_dev.commercial_operation_party p
       WHERE p.UUID_OPERATION=o.UUID_OPERATION
         AND p.PARTY_KEY='INSCRIPCIO:125400'
   )
ORDER BY o.CREATED_AT DESC;

-- Also verify that no independent beneficiary binding remains.
SELECT COUNT(*) AS SIF_PARTIES
FROM sif_dev.commercial_operation_party
WHERE PARTY_KEY='INSCRIPCIO:125400';

-- Only if these SIF checks return zero and the separate WEB checks
-- show an orphan with no dependencies, the operator may authorize the
-- separately gated quarantine script. Otherwise STOP.
