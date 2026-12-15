-- #2023 CANDIDAT / NO APLICAR. SIF DEV, fora del circuit automàtic de migracions.
-- Prerequisits: contracte aprovat, revisió de l'engine, grants privats, QA i
-- coordinació de tots els intents i writers. Cap DDL executat en aquesta PR.
SELECT DATABASE() AS selected_schema;
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN
('academic_identity_change','academic_identity_change_event','payment_access_challenge','redsys_payment_intent');

CREATE TABLE academic_identity_change (
    UUID_CHANGE CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    ID_INSC BIGINT UNSIGNED NOT NULL,
    IDPAG BIGINT UNSIGNED NOT NULL,
    ACTOR_ID VARCHAR(120) NOT NULL,
    REQUEST_SCOPE VARCHAR(12) CHARACTER SET ascii NOT NULL,
    REASON_HMAC CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    EXPECTED_REVISION BIGINT UNSIGNED NOT NULL,
    BEFORE_HMAC CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    AFTER_HMAC CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    REQUEST_HMAC CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    STATUS VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    OBSERVED_REVISION BIGINT UNSIGNED NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    ACTIVE_ID_INSC BIGINT UNSIGNED GENERATED ALWAYS AS
        (CASE WHEN STATUS <> 'RECONCILED' THEN ID_INSC ELSE NULL END) STORED,
    ACTIVE_IDPAG BIGINT UNSIGNED GENERATED ALWAYS AS
        (CASE WHEN STATUS <> 'RECONCILED' THEN IDPAG ELSE NULL END) STORED,
    UNIQUE KEY uq_academic_identity_active_enrollment (ACTIVE_ID_INSC),
    UNIQUE KEY uq_academic_identity_active_order (ACTIVE_IDPAG),
    KEY idx_academic_identity_history (ID_INSC, CREATED_AT),
    CHECK (ID_INSC > 0 AND IDPAG > 0 AND EXPECTED_REVISION > 0),
    CHECK (REQUEST_SCOPE IN ('general','enrollment')),
    CHECK (STATUS IN ('PREPARED','WEB_APPLIED','UNCERTAIN','RECONCILED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE academic_identity_change_event (
    ID BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    UUID_CHANGE CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    EVENT_CODE VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    OBSERVED_REVISION BIGINT UNSIGNED NULL,
    CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY idx_academic_identity_event (UUID_CHANGE, ID),
    CONSTRAINT fk_academic_identity_event_operation FOREIGN KEY (UUID_CHANGE)
        REFERENCES academic_identity_change(UUID_CHANGE),
    CHECK (EVENT_CODE IN ('PREPARED','WEB_APPLIED','UNCERTAIN','RECONCILED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- El journal no conté DNI, correu, OTP, ni text lliure del motiu.
-- ACTOR_ID i referències són privats; HMAC amb secret específic separat.
-- Concedir al writer INSERT/SELECT al journal d'esdeveniments, no UPDATE/DELETE.
-- No hi ha encara cap operació de reconciliació terminal accessible:
-- PREPARED/WEB_APPLIED/UNCERTAIN bloquegen fins a una resolució acreditada.
