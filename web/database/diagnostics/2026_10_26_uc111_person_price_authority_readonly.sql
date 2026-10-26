-- UC-111 #1173: academic identity and price source diagnostics, READ ONLY.
-- DO NOT use outputs as a canonical person key or fiscal authorization.
-- Intended for controlled WEB DEV inspection only, after DBA review.
-- Never copy or export individual DNI/NOM/USUARI from production.
-- Queries contain no INSERT/UPDATE/DELETE/DDL, don't send to PAY.

-- Guarded configuration inspection: operator must confirm selected schema
-- separately. Counts do not prove identity or fiscal authenticity.
SELECT DATABASE() AS selected_schema,
       @@session.autocommit AS autocommit_enabled;

-- Count novice JASOM requests and explicit state shapes. No PII output.
SELECT COUNT(*) AS novice_requests,
       SUM(CASE WHEN r.VALIDAT = 0 THEN 1 ELSE 0 END) AS pending,
       SUM(CASE WHEN r.VALIDAT = 1 THEN 1 ELSE 0 END) AS approved,
       SUM(CASE WHEN r.VALIDAT = 2 THEN 1 ELSE 0 END) AS denied,
       SUM(CASE WHEN r.VALIDAT NOT IN (0,1,2) THEN 1 ELSE 0 END) AS invalid_decision,
       SUM(CASE WHEN i.A_PAGAR <= 0 THEN 1 ELSE 0 END) AS no_positive_contract_net,
       SUM(CASE WHEN i.usuari <= 0 THEN 1 ELSE 0 END) AS invalid_academic_user
FROM inscripcions i
JOIN recent_titulat r ON r.ID_INSC=i.ID
WHERE i.CURS='JASOM';

-- Detect broken 1:1 enrollment -> recent_titulat without retrieving names.
SELECT COUNT(*) AS duplicated_recent_links
FROM (
    SELECT r.ID_INSC FROM recent_titulat r
    JOIN inscripcions i ON i.ID=r.ID_INSC AND i.CURS='JASOM'
    GROUP BY r.ID_INSC HAVING COUNT(*) > 1
) AS duplicate_joins;

-- Same Moodle academic identifier, distinct legacy document inputs.
-- A positive count requires investigation: USUARI is NOT a guaranteed
-- one-person key for irreversible lifetime promotional benefits.
SELECT COUNT(*) AS academic_identifiers_with_multiple_documents
FROM (
    SELECT i.usuari
    FROM inscripcions i
    JOIN recent_titulat r ON r.ID_INSC=i.ID
    WHERE i.CURS='JASOM'
    GROUP BY i.usuari
    HAVING COUNT(DISTINCT UPPER(REPLACE(REPLACE(TRIM(i.DNI),' ',''),'-',''))) > 1
) AS candidates;

-- Same legacy document string associated with distinct academic users.
-- This does not establish a verified person match; it flags inconsistency.
SELECT COUNT(*) AS document_strings_with_multiple_academic_users
FROM (
    SELECT UPPER(REPLACE(REPLACE(TRIM(i.DNI),' ',''),'-','')) AS doc_key
    FROM inscripcions i
    JOIN recent_titulat r ON r.ID_INSC=i.ID
    WHERE i.CURS='JASOM'
    GROUP BY doc_key
    HAVING COUNT(DISTINCT i.usuari) > 1
) AS candidates;

-- Informational: a document string repeated across JASOM enrollments is
-- a candidate for duplicate-benefit review, never automatic coalescing.
SELECT COUNT(*) AS repeated_novice_document_strings
FROM (
    SELECT UPPER(REPLACE(REPLACE(TRIM(i.DNI),' ',''),'-','')) AS doc_key
    FROM inscripcions i
    JOIN recent_titulat r ON r.ID_INSC=i.ID
    WHERE i.CURS='JASOM'
    GROUP BY doc_key HAVING COUNT(DISTINCT i.ID) > 1
) AS candidates;

-- Inspect metadata only. Snapshot table is promotional UNIQUE/MEETING,
-- not an all-courses JASOM fiscal source; presence alone is insufficient.
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN (
    'inscripcions', 'recent_titulat',
    'course_enrollment_pricing_snapshot',
    'course_enrollment_temporal_snapshot',
    'uc107_enrollment_receipt'
  )
ORDER BY TABLE_NAME;
