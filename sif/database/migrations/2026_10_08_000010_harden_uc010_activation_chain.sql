-- UC-010 · Cadena física de PREVIOUS_UUID_VERSION.
-- El singleton ja s'ha actualitzat dins la mateixa transacció abans d'escriure el journal.
-- LOCK_VERSION=1 implica primera activació; després, PREVIOUS ha de ser
-- l'última versió SUPERSEDED per ACTIVATED_AT/ID.

DROP TRIGGER IF EXISTS trg_sif_version_activation_validate_chain;
CREATE TRIGGER trg_sif_version_activation_validate_chain
BEFORE INSERT ON sif_version_activation
FOR EACH ROW
BEGIN
    DECLARE state_lock_version BIGINT DEFAULT 0;
    DECLARE expected_previous CHAR(36) DEFAULT NULL;

    SELECT LOCK_VERSION
    INTO state_lock_version
    FROM sif_version_state
    WHERE ID = 1;

    IF state_lock_version < 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'activation journal requires an advanced singleton lock version';
    END IF;

    IF state_lock_version = 1 THEN
        IF NEW.PREVIOUS_UUID_VERSION IS NOT NULL THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'first activation journal must not declare a previous version';
        END IF;
    ELSE
        SELECT UUID_VERSION
        INTO expected_previous
        FROM sif_version
        WHERE STATUS = 'SUPERSEDED'
        ORDER BY ACTIVATED_AT DESC, ID DESC
        LIMIT 1;

        IF expected_previous IS NULL
           OR NOT (NEW.PREVIOUS_UUID_VERSION <=> expected_previous)
        THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'activation journal previous version does not match activation history';
        END IF;
    END IF;
END;
