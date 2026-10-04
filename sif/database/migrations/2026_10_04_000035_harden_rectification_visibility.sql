-- A RECTIFICATIVA/RECTIFIES relation is fiscal lineage only.
-- It must never be interpreted as a student-visibility grant.
UPDATE fact_rels
SET VISIBLE_ALUMNE = 0
WHERE SOURCE_TYPE = 'RECTIFICATIVA'
  AND RELATION_TYPE = 'RECTIFIES'
  AND VISIBLE_ALUMNE <> 0;
