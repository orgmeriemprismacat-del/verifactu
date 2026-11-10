-- INTRA-DEV, 10/11/2026. Correccio visual de l'entrada de Validar descomptes.
-- No DDL ni ampliacio de rols. Executar MANUALMENT nomes a intra_dev.
-- Abans de canviar-la, verificar que hi ha UNA sola fila i conservar-ne l'ICONA.
SELECT ID, URL, ICONA
FROM apartats
WHERE URL = '/alumnes/validar-descomptes/';

-- Amb un rollback de l'ICONA original disponible:
START TRANSACTION;
UPDATE apartats
   SET ICONA = '<i class="material-icons">fact_check</i>'
 WHERE URL = '/alumnes/validar-descomptes/';
SELECT ROW_COUNT() AS files_modificades;
-- Confirmar el resultat abans del COMMIT: 1, o 0 si la icona ja era correcta.
COMMIT;

SELECT ID, URL, ICONA
FROM apartats
WHERE URL = '/alumnes/validar-descomptes/';
