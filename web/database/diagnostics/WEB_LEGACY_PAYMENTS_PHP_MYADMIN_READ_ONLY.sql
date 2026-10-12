-- PAY V1: diagnòstic només SELECT per phpMyAdmin sobre còpia BD legacy.
-- Seleccionar la base amb la taula 'inscripcions' (p.ex. gestio_dev).
-- NO executar en una WEB-DEV buida, ni assumir que aquests totals són SIF.
-- No s'exporten noms, DNI, IBAN, correus, adreces o claus.

SELECT
    COUNT(*) AS files_amb_idpag,
    COUNT(DISTINCT IDPAG) AS grups_legacy_distints,
    SUM(CASE WHEN PAGAMENT IS NULL THEN 1 ELSE 0 END) AS pagaments_nuls,
    SUM(CASE WHEN COALESCE(PAGAMENT,0) > A_PAGAR THEN 1 ELSE 0 END)
        AS cobrat_legacy_superior_contractat
FROM inscripcions
WHERE IDPAG > 0;

-- IDs operatius i imports orientatius; mai identificadors de titular validat.
SELECT
    IDPAG AS referencia_legacy_interna,
    COUNT(*) AS num_inscripcions,
    SUM(CASE WHEN TIPUS_INSC = 'P' THEN 1 ELSE 0 END) AS files_pack_grup,
    CAST(SUM(A_PAGAR) AS DECIMAL(18,2)) AS contractat_legacy,
    CAST(SUM(COALESCE(PAGAMENT, 0)) AS DECIMAL(18,2)) AS cobrat_legacy_orientatiu,
    MAX(DATA_INSC) AS darrera_inscripcio
FROM inscripcions
WHERE IDPAG > 0
GROUP BY IDPAG
ORDER BY IDPAG DESC
LIMIT 200;

-- Casos sense referència de cobrament històric (sense PII).
SELECT COUNT(*) AS inscripcions_sense_idpag
FROM inscripcions
WHERE IDPAG <= 0;

-- Important: confirmacio_antic token -> inscripcions.ID -> IDPAG.
--            pagament_antic token -> IDPAG directament.
-- La conciliació fiscal requerirà SIF/CHARGE i historial de callbacks.
