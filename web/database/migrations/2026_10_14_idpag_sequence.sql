-- Aplicar a cada BD WEB abans de desplegar l'allocator PHP.
-- Aturar temporalment escriptors legacy IDPAG durant la inicialització.
CREATE TABLE IF NOT EXISTS idpag_sequence (
  ID TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  LAST_IDPAG BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB;

-- Executar sota finestra de manteniment, després de revisar altres fonts històriques.
INSERT INTO idpag_sequence (ID, LAST_IDPAG)
SELECT 1, COALESCE(MAX(IDPAG), 0) FROM inscripcions
ON DUPLICATE KEY UPDATE
  LAST_IDPAG = GREATEST(idpag_sequence.LAST_IDPAG, VALUES(LAST_IDPAG));

-- Diagnòstic: confirmar que el comptador supera qualsevol origen addicional
-- de números IDPAG que encara pugui generar altes.
SELECT LAST_IDPAG FROM idpag_sequence WHERE ID = 1;
