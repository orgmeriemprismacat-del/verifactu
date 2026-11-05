-- UC011 handoff / frozen original gestio source only; SELECT-only.
-- Export under private custody with source SHA and same extraction cut.
-- These technical IDs are potentially linkable to people. NEVER commit CSV.
SELECT DATABASE() AS selected_schema;
SELECT ID, IDPAG, ANY, MES, CURS, `Grup`,
       FACTURA_RELACIONADA, TIPUS_INSC, TIPUS_DESC, VALID_DESC,
       FRACCIONAT, A_PAGAR, FRACCIO, PAGAMENT,
       `DATA PAG`, forma_pagament, DATA_BAIXA, MOTIU_BAIXA, QUI_BAIXA
FROM inscripcions ORDER BY ID;
SELECT ID,ID_PACK,ID_CURS,ESTAT FROM packs ORDER BY ID;
SELECT ID,IDPAG FROM respGrups ORDER BY ID;
-- Composite course edition is (id_Curs, ANY, MES, CURS).
SELECT id_Curs,ANY,MES,CURS,ID_PREU FROM cursos ORDER BY id_Curs,ANY,MES,CURS;
SELECT ID_CURS,ANY,MES,CURS,ID_PREU FROM curs ORDER BY ID_CURS;
-- No invoices, payments or fiscal operations are exported here.
