-- UC-010 · Immutabilitat de la identitat de versió i state machine física.
--
-- Garanties:
--  * una nova sif_version sempre neix DRAFT i sense ACTIVATED_AT;
--  * la identitat/evidència observada no es pot reescriure;
--  * només s'admet DRAFT -> ACTIVE -> SUPERSEDED (o update sense canvi d'estat);
--  * cap fila sif_version es pot esborrar.

DROP TRIGGER IF EXISTS trg_sif_version_validate_insert;
CREATE TRIGGER trg_sif_version_validate_insert
BEFORE INSERT ON sif_version
FOR EACH ROW
BEGIN
    IF NEW.STATUS <> 'DRAFT' OR NEW.ACTIVATED_AT IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'sif_version must be created as DRAFT without ACTIVATED_AT';
    END IF;
END;

DROP TRIGGER IF EXISTS trg_sif_version_validate_update;
CREATE TRIGGER trg_sif_version_validate_update
BEFORE UPDATE ON sif_version
FOR EACH ROW
BEGIN
    IF NOT (NEW.UUID_VERSION <=> OLD.UUID_VERSION)
       OR NOT (NEW.VERSION_CODE <=> OLD.VERSION_CODE)
       OR NOT (NEW.GIT_REVISION <=> OLD.GIT_REVISION)
       OR NOT (NEW.ARTIFACT_HASH <=> OLD.ARTIFACT_HASH)
       OR NOT (NEW.CONFIG_HASH <=> OLD.CONFIG_HASH)
       OR NOT (NEW.DATABASE_VERSION <=> OLD.DATABASE_VERSION)
       OR NOT (NEW.CREATED_BY <=> OLD.CREATED_BY)
       OR NOT (NEW.CREATED_AT <=> OLD.CREATED_AT)
       OR NOT (NEW.IDEMPOTENCY_KEY <=> OLD.IDEMPOTENCY_KEY)
       OR NOT (NEW.IDEMPOTENCY_PAYLOAD_HASH <=> OLD.IDEMPOTENCY_PAYLOAD_HASH)
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'sif_version identity and runtime evidence are immutable';
    END IF;

    IF NEW.STATUS <> OLD.STATUS
       AND NOT (
            (OLD.STATUS = 'DRAFT' AND NEW.STATUS = 'ACTIVE')
            OR (OLD.STATUS = 'ACTIVE' AND NEW.STATUS = 'SUPERSEDED')
       )
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'invalid sif_version status transition';
    END IF;

    IF OLD.STATUS = 'DRAFT' AND NEW.STATUS = 'ACTIVE' AND NEW.ACTIVATED_AT IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'ACTIVE sif_version requires ACTIVATED_AT';
    END IF;

    IF OLD.STATUS <> 'DRAFT'
       AND NOT (NEW.ACTIVATED_AT <=> OLD.ACTIVATED_AT)
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'sif_version ACTIVATED_AT is immutable after activation';
    END IF;
END;

DROP TRIGGER IF EXISTS trg_sif_version_no_delete;
CREATE TRIGGER trg_sif_version_no_delete
BEFORE DELETE ON sif_version
FOR EACH ROW
SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'sif_version is append-only';
