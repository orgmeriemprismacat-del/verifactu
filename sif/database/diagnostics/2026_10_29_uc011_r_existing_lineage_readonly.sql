-- UC-011 REVIEW ONLY. Existing R fiscal lineage is not necessarily one-to-one.
-- Export from one consistent SIF cut together with R candidate origins.
-- Do not collapse multiple UUID_FACTURA_RECTIFICADA into a single parent.
SELECT UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA,
       MODE_RECTIFICACIO, MOTIU
FROM factura_rectificacio
ORDER BY UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA;
