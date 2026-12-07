-- La reserva es comparteix a la BD WEB per NORMAL, PACK, GRUP i els
-- escriptors legitims de la intranet; no es crea cap comptador a INTRA.
-- PRECONDICIO: aturar tots els escriptors d'IDPAG (WEB i INTRANET)
-- fins desplegar tots els allocators compatibles i validar els maxims.
CREATE TABLE IF NOT EXISTS idpag_sequence (
  ID TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  LAST_IDPAG BIGINT UNSIGNED NOT NULL,
  CONSTRAINT chk_idpag_sequence_singleton CHECK (ID = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Inicialitzacio idempotent i monotona. Inclou responsables GRUP que
-- poden existir sense les inscripcions corresponents per fallades legacy.
-- Revisar altres fonts de numeros abans de donar autoritzacio de cutover.
INSERT INTO idpag_sequence (ID, LAST_IDPAG)
SELECT 1, GREATEST(
  (SELECT COALESCE(MAX(IDPAG), 0) FROM inscripcions),
  (SELECT COALESCE(MAX(IDPAG), 0) FROM respGrups)
)
ON DUPLICATE KEY UPDATE LAST_IDPAG =
  GREATEST(idpag_sequence.LAST_IDPAG, VALUES(LAST_IDPAG));

SELECT s.ID, s.LAST_IDPAG,
 (SELECT COALESCE(MAX(IDPAG), 0) FROM inscripcions) AS max_inscripcions,
 (SELECT COALESCE(MAX(IDPAG), 0) FROM respGrups) AS max_responsables
FROM idpag_sequence AS s WHERE s.ID = 1;

-- Aquest script no autoritza per si sol el desplegament.
