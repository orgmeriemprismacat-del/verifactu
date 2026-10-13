-- UC-010 · Immutabilitat física de la traça transversal d'activació.
-- Només bloqueja files VERSION_ACTIVATED / SIF_VERSION; la resta d'UC no canvien.

DROP TRIGGER IF EXISTS trg_sif_audit_event_uc010_no_update;
CREATE TRIGGER trg_sif_audit_event_uc010_no_update
BEFORE UPDATE ON sif_audit_event
FOR EACH ROW
BEGIN
    IF (OLD.ACTION = 'VERSION_ACTIVATED' AND OLD.RESOURCE_TYPE = 'SIF_VERSION')
       OR (NEW.ACTION = 'VERSION_ACTIVATED' AND NEW.RESOURCE_TYPE = 'SIF_VERSION')
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'UC-010 activation audit event is immutable';
    END IF;
END;

DROP TRIGGER IF EXISTS trg_sif_audit_event_uc010_no_delete;
CREATE TRIGGER trg_sif_audit_event_uc010_no_delete
BEFORE DELETE ON sif_audit_event
FOR EACH ROW
BEGIN
    IF OLD.ACTION = 'VERSION_ACTIVATED' AND OLD.RESOURCE_TYPE = 'SIF_VERSION' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'UC-010 activation audit event is immutable';
    END IF;
END;

DROP TRIGGER IF EXISTS trg_operational_event_uc010_no_update;
CREATE TRIGGER trg_operational_event_uc010_no_update
BEFORE UPDATE ON operational_event
FOR EACH ROW
BEGIN
    IF (OLD.OPERATION_TYPE = 'VERSION_ACTIVATED' AND OLD.SOURCE_TYPE = 'SIF_VERSION')
       OR (NEW.OPERATION_TYPE = 'VERSION_ACTIVATED' AND NEW.SOURCE_TYPE = 'SIF_VERSION')
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'UC-010 activation operational event is immutable';
    END IF;
END;

DROP TRIGGER IF EXISTS trg_operational_event_uc010_no_delete;
CREATE TRIGGER trg_operational_event_uc010_no_delete
BEFORE DELETE ON operational_event
FOR EACH ROW
BEGIN
    IF OLD.OPERATION_TYPE = 'VERSION_ACTIVATED' AND OLD.SOURCE_TYPE = 'SIF_VERSION' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'UC-010 activation operational event is immutable';
    END IF;
END;
