-- Executar a WEB DEV (connexió web_dev), consulta només de lectura.
USE web_dev;
SELECT ID,IDPAG FROM inscripcions
WHERE ID BETWEEN 2147006001 AND 2147006011 OR IDPAG BETWEEN 2147006001 AND 2147006011;
-- Ha de retornar zero files. NO usar en producció. No crea matrícules.
