-- GESTIO_DEV · historical evidence, SELECT-ONLY; run only AFTER schema
-- preflight confirms gestio_dev.factures and legacy_facts_rels_snapshot exist.
-- Source facts_rels is NOT WEB fact_rels/SIF fact_rels. No payment invention.
SELECT DATABASE() AS selected_schema;
SELECT COUNT(*) AS legacy_invoice_rows,COUNT(DISTINCT id) AS unique_origin_ids,
       COALESCE(SUM(`import`),0) AS legacy_invoice_total,
       SUM(CASE WHEN `import` IS NULL THEN 1 ELSE 0 END) AS null_amounts
FROM factures;
SELECT `tipus`,`any`,E_FACT,COUNT(*) AS invoice_count,
       COALESCE(SUM(`import`),0) AS total_amount
FROM factures GROUP BY `tipus`,`any`,E_FACT;
SELECT COUNT(*) AS legacy_fact_relation_rows,
       COUNT(DISTINCT ID) AS unique_legacy_relation_ids,
       COUNT(DISTINCT FACTURA_RELACIONADA) AS distinct_business_groups
FROM legacy_facts_rels_snapshot;
SELECT TIPUS,`ANY`,ENTITAT,ESTAT,E_FACT,
       COUNT(*) AS relation_rows
FROM legacy_facts_rels_snapshot
GROUP BY TIPUS,`ANY`,ENTITAT,ESTAT,E_FACT
ORDER BY `ANY`,TIPUS,ESTAT;
-- Staging's business document key may be an indicator, NOT a guaranteed
-- single fiscal invoice identity. Compare to gestio.factures by reviewed
-- original invoice IDs and documents; do not infer joins by group alone.
SELECT ENTITAT,TIPUS,`ANY`,ORDRE,
       COUNT(*) AS repeated_document_candidates
FROM legacy_facts_rels_snapshot
GROUP BY ENTITAT,TIPUS,`ANY`,ORDRE
HAVING COUNT(*)>1;
SELECT `forma_pagament`,COUNT(*) AS declared_method_count
FROM factures GROUP BY `forma_pagament`;
-- These categories describe declared methods, NOT actual bank settlements.
SELECT FORMA_PAGAMENT,COUNT(*) AS staged_declared_method_count
FROM legacy_facts_rels_snapshot GROUP BY FORMA_PAGAMENT;
SELECT COUNT(*) AS factures_without_known_group
FROM factures
WHERE factura_relacionada IS NULL OR factura_relacionada<=0;
-- Absence of group is NOT absence of a fiscal invoice or entitlement.
