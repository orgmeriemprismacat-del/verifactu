ALTER TABLE usoc_lifecycle_execution
    ADD COLUMN ACTIVE_COURSE_CHANGE_KEY VARCHAR(100)
        GENERATED ALWAYS AS (
            CASE
                WHEN OPERATION = 'COURSE_CHANGE'
                 AND STATE IN ('REQUESTED', 'REVIEW_REQUIRED')
                THEN CONCAT(ID_INSC, ':', IDPAG)
                ELSE NULL
            END
        ) STORED,
    ADD UNIQUE KEY uq_usoc_lifecycle_active_course_change (ACTIVE_COURSE_CHANGE_KEY);
