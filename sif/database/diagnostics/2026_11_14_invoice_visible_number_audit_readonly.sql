-- SIF: diagnòstic EXCLUSIVAMENT de lectura.
-- Objectiu: detectar el padding de NUM_VISIBLE, preservar el registre immutable
-- i anticipar possibles col·lisions. NO UPDATE, NO renumeració ni rehash.

-- 1. Relació entre el número persistent, la seqüència i l'ALTA congelada.
SELECT
    f.UUID_FACTURA,
    f.TIPUS_SERIE,
    f.ANY_FACT,
    f.NUM_SEQ,
    f.NUM_VISIBLE AS NUM_ACTUAL,
    CONCAT(f.TIPUS_SERIE, f.ANY_FACT, '/', f.NUM_SEQ) AS FORMAT_SENSE_ZEROS,
    f.DATA_EMISSIO,
    f.ESTAT_AEAT,
    fr.HASH_FACT AS HASH_ALTA,
    JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.fiscal_snapshot.invoice.number'))
        AS NUM_ALTA_IMMUTABLE,
    JSON_UNQUOTE(JSON_EXTRACT(fr.PAYLOAD_JSON, '$.aeat.record.IDFactura.NumSerieFactura'))
        AS NUM_AEAT_IMMUTABLE
FROM factura f
LEFT JOIN factura_registres fr ON fr.ID = (
    SELECT fr2.ID FROM factura_registres fr2
    WHERE fr2.UUID_FACTURA = f.UUID_FACTURA
      AND fr2.TIPUS_REGISTRE = 'ALTA'
    ORDER BY fr2.FISCAL_ORDER ASC, fr2.ID ASC
    LIMIT 1
)
WHERE f.ANY_FACT = 2026
  AND f.TIPUS_SERIE IN ('A', 'R')
  AND f.NUM_VISIBLE <> CONCAT(f.TIPUS_SERIE, f.ANY_FACT, '/', f.NUM_SEQ)
ORDER BY f.NUM_SEQ DESC
LIMIT 200;

-- 2. Projecció del pròxim identificador, només per inspecció.
-- El NEXT de la fila és hipotètic: un emissor concurrent pot avançar la seqüència.
SELECT
    s.TIPUS_SERIE,
    s.ANY_FACT,
    s.LAST_NUM,
    s.LAST_NUM + 1 AS NEXT_NUM_SEQ_ESTIMAT,
    CONCAT(s.TIPUS_SERIE, s.ANY_FACT, '/', s.LAST_NUM + 1) AS NEXT_VISIBLE_ESTIMAT,
    f.UUID_FACTURA AS CONFLICTE_UUID,
    f.NUM_VISIBLE AS CONFLICTE_VISIBLE
FROM fiscal_sequence s
LEFT JOIN factura f
    ON f.NUM_VISIBLE = CONCAT(s.TIPUS_SERIE, s.ANY_FACT, '/', s.LAST_NUM + 1)
WHERE s.ANY_FACT = 2026
  AND s.TIPUS_SERIE IN ('A', 'R');

-- 3. Dues factures històriques que toparien si es renumeressin retroactivament.
-- No indica que calgui fer-ho: identifica un risc que impedeix qualsevol canvi massiu.
SELECT
    a.UUID_FACTURA AS UUID_ORIGINAL,
    a.NUM_VISIBLE AS NUM_ORIGINAL,
    CONCAT(a.TIPUS_SERIE, a.ANY_FACT, '/', a.NUM_SEQ) AS NUM_NORMALITZAT,
    b.UUID_FACTURA AS UUID_EN_COLISIO,
    b.NUM_VISIBLE AS NUM_EN_COLISIO
FROM factura a
INNER JOIN factura b
    ON b.NUM_VISIBLE = CONCAT(a.TIPUS_SERIE, a.ANY_FACT, '/', a.NUM_SEQ)
   AND b.UUID_FACTURA <> a.UUID_FACTURA
WHERE a.ANY_FACT = 2026
  AND a.TIPUS_SERIE IN ('A', 'R')
ORDER BY a.NUM_SEQ DESC
LIMIT 200;
