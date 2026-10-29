-- Prepared only. Apply separately to the selected WEB schema after review.
-- Operational recovery metadata; no fiscal writes, PII payloads or email tokens.
CREATE TABLE IF NOT EXISTS course_enrollment_attempt_journal (
    ATTEMPT_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ACADEMIC_LOCK_KEY CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    STATE VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ID_INSC BIGINT UNSIGNED NULL,
    IDPAG BIGINT UNSIGNED NULL,
    ERROR_KIND VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NULL,
    CREATED_AT DATETIME NOT NULL,
    UPDATED_AT DATETIME NOT NULL,
    PRIMARY KEY (ATTEMPT_ID),
    KEY idx_course_attempt_academic (ACADEMIC_LOCK_KEY, CREATED_AT),
    KEY idx_course_attempt_review (STATE, CREATED_AT),
    CONSTRAINT chk_course_attempt_state CHECK (STATE IN ('STARTED','PERSISTED','REVIEW_REQUIRED')),
    CONSTRAINT chk_course_attempt_identity CHECK (
        (IDPAG IS NULL OR IDPAG > 0)
        AND (ID_INSC IS NULL OR (ID_INSC > 0 AND IDPAG IS NOT NULL))
    ),
    CONSTRAINT chk_course_attempt_persisted CHECK (STATE <> 'PERSISTED' OR ID_INSC IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
