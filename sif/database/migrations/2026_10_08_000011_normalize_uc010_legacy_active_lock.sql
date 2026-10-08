-- UC-010 · Compatibilitat amb una ACTIVE legacy adoptada abans del journal.
--
-- Únic cas normalitzat:
--   * singleton ID=1 amb pointer no NULL;
--   * LOCK_VERSION=0;
--   * encara no existeix cap journal d'activació.
--
-- La resta d'incoherències no es reparen automàticament.

DROP TRIGGER IF EXISTS trg_sif_version_state_validate_pointer;

UPDATE sif_version_state AS state_row
SET state_row.LOCK_VERSION = 1
WHERE state_row.ID = 1
  AND state_row.LOCK_VERSION = 0
  AND state_row.ACTIVE_UUID_VERSION IS NOT NULL
  AND NOT EXISTS (
      SELECT 1
      FROM sif_version_activation
      LIMIT 1
  );

CREATE TRIGGER trg_sif_version_state_validate_pointer
BEFORE UPDATE ON sif_version_state
FOR EACH ROW
BEGIN
    DECLARE active_count INT DEFAULT 0;

    IF NEW.LOCK_VERSION <> OLD.LOCK_VERSION + 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'sif_version_state LOCK_VERSION must increment exactly by one';
    END IF;

    IF NEW.ACTIVE_UUID_VERSION <=> OLD.ACTIVE_UUID_VERSION THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'sif_version_state pointer must change on update';
    END IF;

    IF NEW.ACTIVE_UUID_VERSION IS NULL THEN
        SELECT COUNT(*)
        INTO active_count
        FROM sif_version
        WHERE STATUS = 'ACTIVE';

        IF active_count <> 0 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'sif_version_state cannot be NULL while an ACTIVE version exists';
        END IF;
    ELSE
        SELECT COUNT(*)
        INTO active_count
        FROM sif_version
        WHERE UUID_VERSION = NEW.ACTIVE_UUID_VERSION
          AND STATUS = 'ACTIVE';

        IF active_count <> 1 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'sif_version_state must point to an ACTIVE version';
        END IF;
    END IF;
END;
