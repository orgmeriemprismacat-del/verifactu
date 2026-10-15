-- UC-010 · Rellotge autoritatiu i ordre temporal físic.
--
-- Tots els timestamps que defineixen la història UC-010 provenen de MySQL:
--  * sif_version.CREATED_AT en alta;
--  * sif_declaration.APPROVED_AT / CREATED_AT en aprovació;
--  * sif_version.ACTIVATED_AT en DRAFT -> ACTIVE;
--  * sif_version_activation.CREATED_AT en journal.
--
-- Això evita drift PHP/MySQL i impedeix backdating/future-dating per SQL directe.

DROP TRIGGER IF EXISTS trg_sif_version_validate_insert;
CREATE TRIGGER trg_sif_version_validate_insert
BEFORE INSERT ON sif_version
FOR EACH ROW
BEGIN
    SET NEW.CREATED_AT = NOW(6);

    IF NEW.STATUS <> 'DRAFT' OR NEW.ACTIVATED_AT IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'sif_version must be created as DRAFT without ACTIVATED_AT';
    END IF;

    IF NEW.VERSION_CODE IS NULL OR TRIM(NEW.VERSION_CODE) = ''
       OR NEW.GIT_REVISION NOT REGEXP '^[0-9a-f]{40}$'
       OR NEW.ARTIFACT_HASH NOT REGEXP '^[0-9a-f]{64}$'
       OR NEW.CONFIG_HASH NOT REGEXP '^[0-9a-f]{64}$'
       OR NEW.DATABASE_VERSION IS NULL OR TRIM(NEW.DATABASE_VERSION) = ''
       OR NEW.CREATED_BY IS NULL OR TRIM(NEW.CREATED_BY) = ''
       OR NEW.IDEMPOTENCY_KEY IS NULL OR TRIM(NEW.IDEMPOTENCY_KEY) = ''
       OR NEW.IDEMPOTENCY_PAYLOAD_HASH NOT REGEXP '^[0-9a-f]{64}$'
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'invalid sif_version authoritative evidence';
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

    IF OLD.STATUS = 'DRAFT' AND NEW.STATUS = 'ACTIVE' THEN
        SET NEW.ACTIVATED_AT = NOW(6);
    ELSEIF OLD.STATUS <> 'DRAFT'
       AND NOT (NEW.ACTIVATED_AT <=> OLD.ACTIVATED_AT)
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'sif_version ACTIVATED_AT is immutable after activation';
    ELSEIF OLD.STATUS = 'DRAFT' AND NEW.STATUS = 'DRAFT'
       AND NEW.ACTIVATED_AT IS NOT NULL
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'DRAFT sif_version cannot have ACTIVATED_AT';
    END IF;
END;

DROP TRIGGER IF EXISTS trg_sif_declaration_validate_insert;
CREATE TRIGGER trg_sif_declaration_validate_insert
BEFORE INSERT ON sif_declaration
FOR EACH ROW
BEGIN
    DECLARE draft_count INT DEFAULT 0;
    DECLARE version_created_at DATETIME(6);

    SELECT COUNT(*), MAX(CREATED_AT)
    INTO draft_count, version_created_at
    FROM sif_version
    WHERE UUID_VERSION = NEW.UUID_VERSION
      AND STATUS = 'DRAFT';

    IF draft_count <> 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'sif_declaration requires a DRAFT version';
    END IF;

    SET NEW.APPROVED_AT = NOW(6);
    SET NEW.CREATED_AT = NEW.APPROVED_AT;

    IF NEW.APPROVED_AT < version_created_at THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'sif_declaration approval cannot predate version';
    END IF;

    IF NEW.STATUS <> 'APPROVED'
       OR NEW.DECLARATION_VERSION IS NULL OR TRIM(NEW.DECLARATION_VERSION) = ''
       OR NEW.DOCUMENT_HASH NOT REGEXP '^[0-9a-f]{64}$'
       OR NEW.STORAGE_KEY IS NULL OR TRIM(NEW.STORAGE_KEY) = ''
       OR NEW.APPROVED_BY IS NULL OR TRIM(NEW.APPROVED_BY) = ''
       OR NEW.IDEMPOTENCY_KEY IS NULL OR TRIM(NEW.IDEMPOTENCY_KEY) = ''
       OR NEW.IDEMPOTENCY_PAYLOAD_HASH NOT REGEXP '^[0-9a-f]{64}$'
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'invalid sif_declaration authoritative evidence';
    END IF;
END;

DROP TRIGGER IF EXISTS trg_sif_version_activation_validate_insert;
CREATE TRIGGER trg_sif_version_activation_validate_insert
BEFORE INSERT ON sif_version_activation
FOR EACH ROW
BEGIN
    DECLARE version_count INT DEFAULT 0;
    DECLARE state_count INT DEFAULT 0;
    DECLARE declaration_count INT DEFAULT 0;
    DECLARE previous_count INT DEFAULT 0;
    DECLARE backup_count INT DEFAULT 0;
    DECLARE activated_at DATETIME(6);
    DECLARE approved_at DATETIME(6);

    SELECT COUNT(*), MAX(ACTIVATED_AT)
    INTO version_count, activated_at
    FROM sif_version
    WHERE UUID_VERSION = NEW.UUID_VERSION
      AND STATUS = 'ACTIVE'
      AND GIT_REVISION = NEW.RUNTIME_GIT_REVISION
      AND ARTIFACT_HASH = NEW.RUNTIME_ARTIFACT_HASH
      AND CONFIG_HASH = NEW.RUNTIME_CONFIG_HASH
      AND DATABASE_VERSION = NEW.RUNTIME_DATABASE_VERSION;

    IF version_count <> 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'activation journal runtime does not match ACTIVE version';
    END IF;

    SELECT COUNT(*)
    INTO state_count
    FROM sif_version_state
    WHERE ID = 1
      AND ACTIVE_UUID_VERSION = NEW.UUID_VERSION;

    IF state_count <> 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'activation journal version does not match singleton';
    END IF;

    SELECT COUNT(*), MAX(APPROVED_AT)
    INTO declaration_count, approved_at
    FROM sif_declaration
    WHERE UUID_DECLARATION = NEW.UUID_DECLARATION
      AND UUID_VERSION = NEW.UUID_VERSION
      AND STATUS = 'APPROVED';

    IF declaration_count <> 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'activation journal declaration is not approved for version';
    END IF;

    SET NEW.CREATED_AT = NOW(6);

    IF approved_at > activated_at OR activated_at > NEW.CREATED_AT THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'activation journal temporal order is invalid';
    END IF;

    IF NEW.PREVIOUS_UUID_VERSION IS NOT NULL THEN
        SELECT COUNT(*)
        INTO previous_count
        FROM sif_version
        WHERE UUID_VERSION = NEW.PREVIOUS_UUID_VERSION
          AND STATUS = 'SUPERSEDED';

        IF previous_count <> 1 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'activation journal previous version must be SUPERSEDED';
        END IF;
    END IF;

    IF NEW.UUID_BACKUP_EVIDENCE IS NOT NULL THEN
        SELECT COUNT(*)
        INTO backup_count
        FROM backup_restore_evidence
        WHERE UUID_EVIDENCE = NEW.UUID_BACKUP_EVIDENCE
          AND LOWER(ENVIRONMENT) = LOWER(NEW.ENVIRONMENT);

        IF backup_count <> 1 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'activation journal backup environment mismatch';
        END IF;
    END IF;
END;
