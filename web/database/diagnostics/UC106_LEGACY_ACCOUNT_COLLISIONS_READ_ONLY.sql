-- UC-106: aggregate-only diagnostics of the historical WEB.USUARI scheme.
-- READ-ONLY. Run separately on an authorized WEB schema after operator review.
-- Does NOT query Moodle, output DNI/USUARI/IDPAG, infer a verified identity,
-- perform a join between Moodle and WEB, or create/revoke any binding.
-- Academic account identity is not approved solely by matching DNI digits.
--
-- A: Count academic rows and missing/canonical-account obstacles.
SELECT COUNT(*) AS enrollment_count,
       SUM(CASE WHEN USUARI IS NULL OR USUARI = 0 THEN 1 ELSE 0 END)
           AS missing_legacy_owner_count,
       SUM(CASE WHEN DNI IS NULL OR TRIM(DNI) = '' THEN 1 ELSE 0 END)
           AS missing_document_count,
       SUM(CASE WHEN IDPAG IS NULL OR IDPAG <= 0 THEN 1 ELSE 0 END)
           AS invalid_payment_id_count
FROM inscripcions;

-- B: How many LEGACY USUARI values are associated with different documents?
-- BINARY makes comparison case-sensitive; results are counts, not user IDs.
-- This is a review signal, never a positive Moodle-account verification.
SELECT COUNT(*) AS legacy_owner_collision_groups
FROM (
    SELECT USUARI
    FROM inscripcions
    WHERE USUARI IS NOT NULL AND USUARI <> 0
    GROUP BY USUARI
    HAVING COUNT(DISTINCT BINARY DNI) > 1
) AS ambiguous_owners;

-- C: The number of duplicate positive IDPAG groups/affected enrollment rows.
-- A duplicated IDPAG must never be arbitrarily linked/charged.
SELECT COUNT(*) AS duplicated_idpag_groups,
       COALESCE(SUM(group_size), 0) AS affected_enrollment_rows
FROM (
    SELECT COUNT(*) AS group_size
    FROM inscripcions
    WHERE IDPAG IS NOT NULL AND IDPAG > 0
    GROUP BY IDPAG
    HAVING COUNT(*) > 1
) AS duplicated_payments;
