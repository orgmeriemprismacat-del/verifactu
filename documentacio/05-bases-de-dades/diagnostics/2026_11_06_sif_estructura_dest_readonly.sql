-- PrisMa C51: diagnostic estructural SIF de nomes lectura per a phpMyAdmin.
-- Seleccionar primer la BD de desti a la interfície; aquest fitxer no fa USE.
-- No autoritza cap aplicacio, substitucio d'objectes, seed o efecte fiscal.
-- Nomes consulta variables de sessio/servidor i information_schema.
-- No consulta factures, persones, imports ni files del ledger de migracions.
-- L'absencia de metadades pot ser falta de visibilitat; no equival a objecte absent.
-- Els resultats no son PASS ni prova dels 149 registres del ledger.
-- Conservar el resultat en privat amb el servidor, esquema i moment de captura.

-- 1. Identitat real i sessio observada; no es modifica cap variable.
SELECT
    VERSION() AS mysql_version,
    DATABASE() AS selected_database,
    @@server_uuid AS server_uuid,
    @@SESSION.sql_mode AS session_sql_mode,
    @@SESSION.time_zone AS session_time_zone,
    @@SESSION.character_set_client AS character_set_client,
    @@SESSION.character_set_connection AS character_set_connection,
    @@SESSION.collation_connection AS collation_connection,
    @@SESSION.collation_database AS database_collation,
    @@SESSION.foreign_key_checks AS foreign_key_checks,
    @@SESSION.unique_checks AS unique_checks;

-- 2. Defaults de l'esquema seleccionat, segons la visibilitat del compte.
SELECT
    SCHEMA_NAME,
    DEFAULT_CHARACTER_SET_NAME,
    DEFAULT_COLLATION_NAME
FROM information_schema.SCHEMATA
WHERE SCHEMA_NAME = DATABASE();

-- 3. Tipus, engine i defaults dels objectes previs que protegeix el procediment.
-- TABLES no acredita el contingut ni que la governanca sigui buida.
SELECT
    TABLE_NAME,
    TABLE_TYPE,
    ENGINE,
    TABLE_COLLATION,
    ROW_FORMAT,
    CREATE_OPTIONS,
    TABLE_COMMENT
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
      'sif_version', 'sif_version_activation', 'sif_version_state',
      'sif_declaration', 'sif_schema_migration', 'commercial_operation_party'
  )
ORDER BY TABLE_NAME;

-- 4. Estructura del ledger existent i capacitat actual de NIF_CIF.
-- No llegeix ni crea registres de sif_schema_migration.
SELECT
    TABLE_NAME,
    ORDINAL_POSITION,
    COLUMN_NAME,
    COLUMN_TYPE,
    IS_NULLABLE,
    COLUMN_DEFAULT,
    EXTRA,
    GENERATION_EXPRESSION,
    CHARACTER_SET_NAME,
    COLLATION_NAME,
    COLUMN_COMMENT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND (
      TABLE_NAME = 'sif_schema_migration'
      OR (TABLE_NAME = 'commercial_operation_party' AND COLUMN_NAME = 'NIF_CIF')
  )
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- 5. Indexs del ledger; una PK present no acredita els seus registres o hashes.
SELECT
    TABLE_NAME,
    INDEX_NAME,
    NON_UNIQUE,
    SEQ_IN_INDEX,
    COLUMN_NAME,
    SUB_PART,
    COLLATION,
    INDEX_TYPE,
    IS_VISIBLE,
    EXPRESSION
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'sif_schema_migration'
ORDER BY INDEX_NAME, SEQ_IN_INDEX;

-- 6. Els cinc noms exactes de trigger de les transicions estructurals acotades.
-- Les definicions observades serveixen per revisar; no autoritzen substituir-les.
SELECT
    TRIGGER_NAME,
    EVENT_OBJECT_TABLE,
    ACTION_TIMING,
    EVENT_MANIPULATION,
    ACTION_ORIENTATION,
    ACTION_ORDER,
    ACTION_CONDITION,
    ACTION_STATEMENT,
    SQL_MODE,
    DEFINER,
    CHARACTER_SET_CLIENT,
    COLLATION_CONNECTION,
    DATABASE_COLLATION
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
  AND TRIGGER_NAME IN (
      'trg_sif_version_validate_insert',
      'trg_sif_version_validate_update',
      'trg_sif_declaration_validate_insert',
      'trg_sif_version_activation_validate_insert',
      'trg_sif_version_state_validate_pointer'
  )
ORDER BY TRIGGER_NAME;

-- 7. Els dos noms de CHECK, incloses col·lisions amb una altra taula o tipus.
SELECT
    t.TABLE_NAME,
    t.CONSTRAINT_NAME,
    t.CONSTRAINT_TYPE,
    t.ENFORCED,
    c.CHECK_CLAUSE
FROM information_schema.TABLE_CONSTRAINTS AS t
LEFT JOIN information_schema.CHECK_CONSTRAINTS AS c
    ON c.CONSTRAINT_SCHEMA = t.CONSTRAINT_SCHEMA
   AND c.CONSTRAINT_NAME = t.CONSTRAINT_NAME
WHERE t.TABLE_SCHEMA = DATABASE()
  AND t.CONSTRAINT_NAME IN (
      'chk_withdrawn_auth_state',
      'chk_uc090_review_action'
  )
ORDER BY t.CONSTRAINT_NAME, t.TABLE_NAME;
