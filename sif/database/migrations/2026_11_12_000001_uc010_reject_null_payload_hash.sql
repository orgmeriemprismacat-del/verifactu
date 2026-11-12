-- UC-010: reject SQL NULL idempotency payload hashes (NOT REGEXP NULL is UNKNOWN).
-- Additive fix AFTER the original 16 UC010 triggers are installed and verified.
-- DO NOT edit the old migration: its published SHA256 must remain intact.
-- MySQL trigger DDL commits implicitly; execute only within an approved maintenance window.
-- These two definitions differ from authoritative_clock ONLY in one IS NULL OR predicate each.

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
       OR NEW.IDEMPOTENCY_PAYLOAD_HASH IS NULL
       OR NEW.IDEMPOTENCY_PAYLOAD_HASH NOT REGEXP '^[0-9a-f]{64}
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'invalid sif_version authoritative evidence';
    END IF;
END;
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'invalid sif_version authoritative evidence';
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
       OR NEW.IDEMPOTENCY_PAYLOAD_HASH IS NULL
       OR NEW.IDEMPOTENCY_PAYLOAD_HASH NOT REGEXP '^[0-9a-f]{64}
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'invalid sif_declaration authoritative evidence';
    END IF;
END;
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'invalid sif_declaration authoritative evidence';
    END IF;
END;

