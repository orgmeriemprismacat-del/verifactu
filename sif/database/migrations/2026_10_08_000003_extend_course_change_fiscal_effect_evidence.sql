-- UC-006 / UC-071. Persist terminal UC-005 execution evidence used to
-- unlock a fiscal-pending course change. Nullable for historical rows.
ALTER TABLE course_change_fiscal_effect
    ADD COLUMN RECTIFICATION_AUDIT_EVENT_UUID CHAR(36) NULL
        AFTER CLASSIFICATION_EVENT_UUID,
    ADD COLUMN RECTIFICATION_OPERATIONAL_EVENT_UUID CHAR(36) NULL
        AFTER RECTIFICATION_AUDIT_EVENT_UUID,
    ADD KEY idx_course_change_fiscal_rect_audit (
        RECTIFICATION_AUDIT_EVENT_UUID
    ),
    ADD KEY idx_course_change_fiscal_rect_operational (
        RECTIFICATION_OPERATIONAL_EVENT_UUID
    ),
    ADD CONSTRAINT fk_course_change_fiscal_rect_audit
        FOREIGN KEY (RECTIFICATION_AUDIT_EVENT_UUID)
        REFERENCES sif_audit_event(UUID_EVENT),
    ADD CONSTRAINT fk_course_change_fiscal_rect_operational
        FOREIGN KEY (RECTIFICATION_OPERATIONAL_EVENT_UUID)
        REFERENCES operational_event(UUID_OPERATIONAL_EVENT);
