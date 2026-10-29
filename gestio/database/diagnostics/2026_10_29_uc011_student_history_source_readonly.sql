-- UC-011 read-only original GESTIO export for economic history.
-- Export CSV UTF-8 with column headers. This contains DNI and MUST remain PRIVATE.
-- Only execute on an authorized frozen source snapshot. No writes or joins that
-- infer payment evidence from inscripcions.PAGAMENT or DATA PAG.
SELECT ID, DNI, DATA_INSC, CURS, ANY, MES, TIPUS_INSC,
       A_PAGAR, PAGAMENT, `DATA PAG` AS DATA_PAG, FRACCIONAT,
       FRACCIO, IDPAG, FACTURA_RELACIONADA, DATA_BAIXA
FROM inscripcions
ORDER BY UPPER(TRIM(DNI)), ID;
