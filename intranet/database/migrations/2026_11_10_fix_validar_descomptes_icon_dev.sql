-- INTRA-DEV, 10/11/2026. Correccio visual de l'entrada Validar descomptes.
-- Script NOMES DE CONSULTA si s'executa sencer. No DDL ni permisos.
-- Cal verificar que hi ha UNA sola fila i conservar-ne la ICONA actual.
SELECT ID, URL, ICONA
FROM apartats
WHERE URL = '/alumnes/validar-descomptes/';

-- Accio manual opcional, NO executar com a migracio automatica.
-- Descomentar nomes despres de verificar el registre i preparar rollback.
-- START TRANSACTION;
-- UPDATE apartats
--    SET ICONA = '<i class="material-icons">fact_check</i>'
--  WHERE URL = '/alumnes/validar-descomptes/';
-- SELECT ROW_COUNT() AS files_modificades;
-- COMMIT;

-- Verificacio posterior, en una nova consulta:
SELECT ID, URL, ICONA
FROM apartats
WHERE URL = '/alumnes/validar-descomptes/';

