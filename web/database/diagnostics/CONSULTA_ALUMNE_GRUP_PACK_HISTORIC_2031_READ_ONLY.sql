-- #2031 / #1956. WEB DEV only; read-only account, anonymized dataset.
-- Run metadata first; stop if schema differs. No individual identifiers in output.
-- Not executed. Run heavy aggregates/EXPLAIN during final QA, not on production.
SELECT DATABASE() AS selected_schema;
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('inscripcions','respGrups','regal','curs');
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND (
(TABLE_NAME='inscripcions' AND COLUMN_NAME IN ('ID','IDPAG','DNI','TIPUS_INSC','ANY','MES','CURS','Grup','INSC CURS','OBSERVACIONS'))
OR (TABLE_NAME='respGrups' AND COLUMN_NAME='IDPAG')
OR (TABLE_NAME='regal' AND COLUMN_NAME='USAT')
OR (TABLE_NAME='curs' AND COLUMN_NAME='ID_CURS'));
SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,CARDINALITY
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('inscripcions','respGrups','regal','curs')
ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX;
-- Missing/nonpositive references: not valid purchase scope.
SELECT TIPUS_INSC,COUNT(*) AS total,
SUM(IDPAG IS NULL OR IDPAG<=0) AS invalid_idpag
FROM inscripcions WHERE TIPUS_INSC IN ('P','G') GROUP BY TIPUS_INSC;
-- Include ALL rows sharing IDPAG, not only active or matching type.
-- These are risk indicators, not proof of purchase identity or authorized changes.
SELECT COUNT(*) AS scopes,
COALESCE(SUM(n>1),0) AS shared,
COALESCE(SUM(n>500),0) AS above_limit,
MAX(n) AS max_members,
COALESCE(SUM(types>1 OR missing_type>0),0) AS mixed_or_missing_type,
COALESCE(SUM(g>0 AND editions>1),0) AS group_mixed_edition,
COALESCE(SUM(g>0 AND missing_edition>0),0) AS group_missing_edition,
COALESCE(SUM(g>0 AND changes>0),0) AS group_with_changes,
COALESCE(SUM(g>0 AND withdrawals>0),0) AS group_with_withdrawals,
COALESCE(SUM(p>0 AND (persons>1 OR missing_person>0)),0) AS pack_identity_risk,
COALESCE(SUM(p>0 AND changes>0),0) AS pack_with_changes,
COALESCE(SUM(p>0 AND pack_markers=0),0) AS pack_without_marker_hint,
COALESCE(SUM(p>0 AND pack_markers>0 AND pack_markers<p),0) AS pack_partial_marker_hint
FROM (
 SELECT IDPAG,COUNT(*) n,COUNT(DISTINCT BINARY TIPUS_INSC) types,
 SUM(TIPUS_INSC IS NULL OR TIPUS_INSC='') missing_type,
 SUM(CASE WHEN TIPUS_INSC='G' THEN 1 ELSE 0 END) g,
 SUM(CASE WHEN TIPUS_INSC='P' THEN 1 ELSE 0 END) p,
 COUNT(DISTINCT BINARY DNI) persons,
 SUM(DNI IS NULL OR TRIM(DNI)='') missing_person,
 COUNT(DISTINCT BINARY `ANY`,BINARY MES,BINARY CURS) editions,
 SUM(`ANY` IS NULL OR MES IS NULL OR CURS IS NULL OR TRIM(`ANY`)='' OR TRIM(MES)='' OR TRIM(CURS)='') missing_edition,
 SUM(CASE WHEN `INSC CURS`='C' THEN 1 ELSE 0 END) changes,
 SUM(CASE WHEN `INSC CURS`='X' THEN 1 ELSE 0 END) withdrawals,
 SUM(CASE WHEN TIPUS_INSC='P' AND LEFT(OBSERVACIONS,2000) REGEXP '(^|[[:space:]])PACK[|][1-9][0-9]*([[:space:]]|$)' THEN 1 ELSE 0 END) pack_markers
 FROM inscripcions WHERE IDPAG>0 GROUP BY IDPAG
 HAVING g>0 OR p>0
) scopes;
-- Marker hint is not canonical; exact contradictions require reader parity review.
SELECT COUNT(*) AS group_scopes,
COALESCE(SUM(COALESCE(r.n,0)=0),0) AS missing_responsible,
COALESCE(SUM(r.n>1),0) AS multiple_responsibles
FROM (SELECT DISTINCT IDPAG FROM inscripcions WHERE IDPAG>0 AND TIPUS_INSC='G') g
LEFT JOIN (SELECT IDPAG,COUNT(*) n FROM respGrups GROUP BY IDPAG) r ON r.IDPAG=g.IDPAG;
SELECT TIPUS_INSC,`INSC CURS` AS state,COUNT(*) AS total
FROM inscripcions WHERE TIPUS_INSC IN ('P','G')
GROUP BY TIPUS_INSC,`INSC CURS`;
SELECT COUNT(*) AS enrollments,
COALESCE(SUM(COALESCE(c.n,0)=0),0) AS missing_course,
COALESCE(SUM(c.n>1),0) AS ambiguous_course
FROM inscripcions i LEFT JOIN
 (SELECT ID_CURS,COUNT(*) n FROM curs GROUP BY ID_CURS) c
 ON c.ID_CURS=CONCAT(i.`ANY`,i.CURS,i.MES)
WHERE i.TIPUS_INSC IN ('P','G');
-- EXPLAIN templates: use real authorized anonymized fixture values locally.
-- Never export parameter values, row contents or raw notes.
-- EXPLAIN SELECT m.ID FROM inscripcions i JOIN inscripcions m ON m.IDPAG=i.IDPAG
-- LEFT JOIN curs c ON c.ID_CURS=CONCAT(m.`ANY`,m.CURS,m.MES)
-- WHERE i.ID=<fixture_id> AND i.DNI=<fixture_dni> AND i.IDPAG=<fixture_idpag>
-- AND i.TIPUS_INSC='G' AND i.IDPAG>0 ORDER BY m.ID LIMIT 501;
-- EXPLAIN SELECT r.IDPAG FROM inscripcions i JOIN respGrups r ON r.IDPAG=i.IDPAG
-- WHERE i.ID=<fixture_id> AND i.DNI=<fixture_dni> AND i.IDPAG=<fixture_idpag>
-- AND i.TIPUS_INSC='G' AND i.IDPAG>0 LIMIT 2;
-- EXPLAIN SELECT r.USAT FROM inscripcions i JOIN regal r ON r.USAT=i.ID
-- WHERE i.ID=<fixture_id> AND i.DNI=<fixture_dni> AND i.TIPUS_INSC IN ('I','R') LIMIT 2;
-- No DDL. Capture actual execution time and plans at final QA before index proposals.
