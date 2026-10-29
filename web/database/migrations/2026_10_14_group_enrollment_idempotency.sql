-- UC-015 GRUP: una fila per intent d'alta CONFIRMAT, amb unicitat per clau.
-- PRECONDICIO: migrar a BD WEB de cada entorn abans d'activar el codi.
-- Aquest registre es crea DINS la mateixa transaccio que respGrups/inscripcions.
-- Cap fila no queda registrada si la transaccio d'alta fa ROLLBACK.
-- No executar al hosting sense revisar motors, backup i tall coordinat.
CREATE TABLE IF NOT EXISTS group_enrollment_attempts (
  REQUEST_KEY CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PAYLOAD_SHA256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  IDPAG BIGINT UNSIGNED NOT NULL,
  RETURN_TOKEN VARCHAR(512) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  COMMITTED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  -- PENDING = crash possible després del COMMIT; mai reenviar cegament.
  -- SMTP_ACCEPTED = tots els send() han retornat true (no confirma recepcio).
  -- REVIEW_REQUIRED = hi ha hagut error/error de transport parcial.
  NOTIFICATION_STATUS ENUM('PENDING', 'SMTP_ACCEPTED', 'REVIEW_REQUIRED') NOT NULL DEFAULT 'PENDING',
  NOTIFICATION_CHECKED_AT DATETIME(6) NULL,
  PRIMARY KEY (REQUEST_KEY),
  UNIQUE KEY uq_group_enrollment_idpag (IDPAG)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Post-migracio: verificar que existeix i que el motor és InnoDB.
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
AND TABLE_NAME = 'group_enrollment_attempts';
