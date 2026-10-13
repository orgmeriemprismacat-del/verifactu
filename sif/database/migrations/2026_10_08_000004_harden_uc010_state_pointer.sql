-- UC-010 · Coherència física del pointer singleton.
-- El servei activa la candidata abans d'actualitzar sif_version_state, de manera
-- que el trigger pot exigir que el pointer final apunti exactament a una ACTIVE.
--
-- També impedeix deixar el pointer NULL si ja existeix una ACTIVE.

DROP TRIGGER IF EXISTS trg_sif_version_state_validate_pointer;
CREATE TRIGGER trg_sif_version_state_validate_pointer
BEFORE UPDATE ON sif_version_state
FOR EACH ROW
BEGIN
    DECLARE active_count INT DEFAULT 0;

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
