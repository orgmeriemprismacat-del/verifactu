-- Diagnòstic de només lectura. Executar a intra_dev, mai a una altra base.
-- No revela credencials ni modifica permisos, icones o taules.
SELECT DATABASE() AS base_actual;

SELECT ID, URL, ICONA, ROLS_VISUALITZAR, ROLS_EDITAR
FROM intra_dev.apartats
WHERE BINARY URL = BINARY '/alumnes/validar-descomptes/';

SELECT COUNT(*) AS files_politica
FROM intra_dev.apartats
WHERE BINARY URL = BINARY '/alumnes/validar-descomptes/';

-- Ha d'existir exactament una fila. Revisar els rols a Gestionar accessos.
-- No assignar IDs de rol per intuïció ni convertir l'apartat en públic.
