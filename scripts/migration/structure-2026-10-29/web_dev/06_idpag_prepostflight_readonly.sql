-- SELECT-only; seleccionar explícitament la BD de revisió a phpMyAdmin.
-- No afegeix CHECK, no modifica comptador ni reserva IDPAG.
SELECT DATABASE() AS selected_schema,VERSION() AS mysql_version;
SELECT ENGINE,TABLE_COLLATION,CREATE_OPTIONS
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='idpag_sequence';
SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,
       CHARACTER_SET_NAME,COLLATION_NAME,GENERATION_EXPRESSION
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='idpag_sequence'
ORDER BY ORDINAL_POSITION;
SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,INDEX_TYPE
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='idpag_sequence'
ORDER BY INDEX_NAME,SEQ_IN_INDEX;
SELECT t.TABLE_NAME,t.CONSTRAINT_NAME,c.CHECK_CLAUSE,t.ENFORCED
FROM information_schema.TABLE_CONSTRAINTS AS t
JOIN information_schema.CHECK_CONSTRAINTS AS c
  ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA
 AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
WHERE t.CONSTRAINT_SCHEMA=DATABASE() AND t.CONSTRAINT_TYPE='CHECK'
  AND (t.TABLE_NAME='idpag_sequence' OR
       LOWER(t.CONSTRAINT_NAME)='chk_idpag_sequence_singleton');
SELECT TRIGGER_NAME,EVENT_MANIPULATION,ACTION_TIMING
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='idpag_sequence';
-- Executar només si les consultes anteriors confirmen que existeix la taula.
SELECT COUNT(*) AS counter_rows,
       COALESCE(SUM(ID<>1),0) AS non_singleton_rows
FROM idpag_sequence;
-- PENDING només amb esquema canònic i 0/1 fila amb ID=1; REVIEW altrament.
-- Aplicació guardada: prepare_idpag_sequence_schema.py (fase separada).
