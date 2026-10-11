-- Candidatura de factures històriques / UC-011 — només lectura, NO-GO.
-- PR #558 / issue #561. Execució NO REALITZADA.
-- Executar només en una còpia autoritzada de la BD llegat amb
-- `factures` i `facts_rels` (no a gestio_dev buida).
--
-- "PRELIMINARY_CANDIDATE" = preparar revisió documental; NO autoritza importació.
-- Una relació "verifactu" s'ha de conciliar abans de decidir el règim;
-- "no_generada" no es pot importar com factura ja emesa.
-- E_FACT no indica si la factura es va emetre abans de cobrar:
-- cap valor EMESA_ABANS_COBRAMENT es dedueix automàticament aquí.
--
-- MySQL 8; no crea taules, no canvia dades, no fa connexions amb SIF.

WITH
relation_summary AS (
  SELECT
    fr.`TIPUS`, fr.`ANY`, fr.`ORDRE`, fr.`ENTITAT`,
    COUNT(*) AS relation_rows,
    SUM(CASE WHEN fr.`ESTAT` = 'generada' THEN 1 ELSE 0 END) AS generated_rows,
    SUM(CASE WHEN fr.`ESTAT` = 'no_generada' THEN 1 ELSE 0 END) AS not_generated_rows,
    SUM(CASE WHEN fr.`ESTAT` = 'verifactu' THEN 1 ELSE 0 END) AS verifactu_rows,
    SUM(CASE WHEN fr.`ESTAT` NOT IN ('generada','no_generada','verifactu')
             THEN 1 ELSE 0 END) AS unexpected_rows,
    COUNT(DISTINCT fr.`FACTURA_RELACIONADA`) AS distinct_groups,
    MIN(fr.`FACTURA_RELACIONADA`) AS min_group,
    MAX(fr.`FACTURA_RELACIONADA`) AS max_group
  FROM `facts_rels` fr
  GROUP BY fr.`TIPUS`, fr.`ANY`, fr.`ORDRE`, fr.`ENTITAT`
),
invoice_number_summary AS (
  SELECT
    f.`num`,
    COUNT(*) AS invoice_count,
    COUNT(DISTINCT f.`entitat`) AS distinct_issuers
  FROM `factures` f
  WHERE f.`num` IS NOT NULL AND TRIM(f.`num`) <> ''
  GROUP BY f.`num`
),
invoice_identity_summary AS (
  SELECT
    f.`tipus`, f.`any`, f.`ordre`, f.`entitat`,
    COUNT(*) AS document_identity_rows
  FROM `factures` f
  GROUP BY f.`tipus`, f.`any`, f.`ordre`, f.`entitat`
)
SELECT
  f.`id` AS legacy_invoice_id,
  f.`num` AS legacy_visible_number,
  f.`tipus` AS legacy_series,
  f.`any` AS legacy_year,
  f.`ordre` AS legacy_order,
  f.`entitat` AS legacy_issuer_code,
  f.`factura_relacionada` AS invoice_business_group,
  f.`E_FACT` AS electronic_document_flag,
  COALESCE(rs.relation_rows, 0) AS relation_rows,
  COALESCE(rs.generated_rows, 0) AS generated_rows,
  COALESCE(rs.not_generated_rows, 0) AS not_generated_rows,
  COALESCE(rs.verifactu_rows, 0) AS verifactu_rows,
  COALESCE(rs.unexpected_rows, 0) AS unexpected_rows,
  COALESCE(rs.distinct_groups, 0) AS distinct_groups,
  COALESCE(ns.distinct_issuers, 0) AS issuers_sharing_visible_number,
  CASE
    WHEN f.`ordre` IS NULL OR f.`num` IS NULL OR TRIM(f.`num`) = ''
      OR f.`data` IS NULL OR f.`import` IS NULL
      THEN 'REVIEW_INCOMPLETE_INVOICE'
    WHEN COALESCE(ids.document_identity_rows, 0) > 1
      THEN 'REVIEW_DUPLICATE_DOCUMENT_IDENTITY'
    WHEN COALESCE(ns.invoice_count, 0) > 1
      THEN 'REVIEW_DUPLICATE_VISIBLE_NUMBER'
    WHEN COALESCE(rs.relation_rows, 0) = 0
      THEN 'REVIEW_NO_LEGACY_RELATION'
    WHEN COALESCE(rs.verifactu_rows, 0) > 0
      THEN 'REVIEW_POSSIBLE_VERIFACTU'
    WHEN COALESCE(rs.not_generated_rows, 0) > 0
      THEN 'REVIEW_NOT_GENERATED'
    WHEN COALESCE(rs.unexpected_rows, 0) > 0
      THEN 'REVIEW_UNKNOWN_LINK_STATUS'
    WHEN COALESCE(rs.generated_rows, 0) <> COALESCE(rs.relation_rows, 0)
      THEN 'REVIEW_MIXED_LINK_STATUS'
    WHEN rs.distinct_groups <> 1
      THEN 'REVIEW_AMBIGUOUS_LINK_GROUP'
    WHEN NOT (f.`factura_relacionada` <=> rs.min_group)
      THEN 'REVIEW_GROUP_MISMATCH'
    WHEN f.`E_FACT` = 1
      THEN 'REVIEW_ELECTRONIC_TIMING_EVIDENCE'
    ELSE 'PRELIMINARY_CANDIDATE_MANUAL_REVIEW'
  END AS eligibility_class
FROM `factures` f
LEFT JOIN relation_summary rs
  ON rs.`TIPUS` = f.`tipus`
 AND rs.`ANY` = f.`any`
 AND rs.`ORDRE` = f.`ordre`
 AND rs.`ENTITAT` = f.`entitat`
LEFT JOIN invoice_number_summary ns ON ns.`num` = f.`num`
LEFT JOIN invoice_identity_summary ids
  ON ids.`tipus` = f.`tipus`
 AND ids.`any` = f.`any`
 AND ids.`ordre` = f.`ordre`
 AND ids.`entitat` = f.`entitat`
ORDER BY f.`any`, f.`entitat`, f.`tipus`, f.`ordre`, f.`id`;

-- Llista preparada per a verificació humana; no és un ETL, no inclou ni
-- destinataris ni imports de moviment i no autoritza cap emissió al SIF.
