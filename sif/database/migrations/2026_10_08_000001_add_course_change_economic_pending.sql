-- UC-006 / UC-071. A confirmed course change may require canonical
-- economic execution after fiscal evidence and before academic/Moodle effects.
ALTER TABLE course_change_event
    DROP CHECK chk_course_change_status;

ALTER TABLE course_change_event
    ADD CONSTRAINT chk_course_change_status CHECK (
        STATUS IN (
            'FISCAL_PENDING',
            'ECONOMIC_PENDING',
            'ACADEMIC_PENDING',
            'COMMUNICATION_PENDING',
            'COMPLETED',
            'FAILED_REQUIRES_REVIEW'
        )
    );
