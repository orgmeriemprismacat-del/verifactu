-- UC-010 · Normalització definitiva de l'estat de declaració.
-- La taula original usava DEFAULT 'ACTIVE', mentre el contracte UC-010
-- considera una declaració vinculable únicament quan STATUS='APPROVED'.
--
-- Les files històriques ACTIVE ja tenen APPROVED_BY/APPROVED_AT obligatoris,
-- per tant es normalitzen a APPROVED abans de reactivar la immutabilitat.

DROP TRIGGER IF EXISTS trg_sif_declaration_no_update;
DROP TRIGGER IF EXISTS trg_sif_declaration_no_delete;

UPDATE sif_declaration
SET STATUS = 'APPROVED'
WHERE STATUS = 'ACTIVE';

ALTER TABLE sif_declaration
    MODIFY COLUMN STATUS VARCHAR(30) NOT NULL DEFAULT 'APPROVED',
    ADD CONSTRAINT chk_sif_declaration_status_uc010
        CHECK (STATUS = 'APPROVED');

CREATE TRIGGER trg_sif_declaration_no_update
BEFORE UPDATE ON sif_declaration
FOR EACH ROW
SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'sif_declaration is immutable';

CREATE TRIGGER trg_sif_declaration_no_delete
BEFORE DELETE ON sif_declaration
FOR EACH ROW
SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'sif_declaration is immutable';
