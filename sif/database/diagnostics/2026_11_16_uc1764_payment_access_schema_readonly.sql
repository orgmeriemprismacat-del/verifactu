-- UC-1764: inspeccio NO DESTRUCTIVA dels 3 payment_access_* a la BD SELECCIONADA.
-- Derivada de main migration 2026_11_14_0001764_payment_access_otp.sql.
-- Aquesta consulta no requereix ROOT ni performance_schema; evita DDL/DML.
-- Executar des de phpMyAdmin amb sif_dev SELECCIONADA. No executar cap ALTER.
-- Qualsevol MISSING/TYPE_MISMATCH -> NO-GO de runtime OTP fins a reconciliar schema.

SELECT DATABASE() AS esquema_seleccionat;

-- 1. Taules absents / motor incorrecte.
SELECT e.table_name AS taula_esperada, COALESCE(t.ENGINE,'MISSING') AS motor,
       CASE WHEN t.TABLE_NAME IS NULL THEN 'MISSING'
            WHEN t.ENGINE <> 'InnoDB' THEN 'ENGINE_MISMATCH'
            ELSE 'OK' END AS validacio
FROM (
  SELECT 'payment_access_contact' AS table_name
  UNION ALL SELECT 'payment_access_challenge' AS table_name
  UNION ALL SELECT 'payment_access_audit' AS table_name
) e
LEFT JOIN information_schema.TABLES t ON t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=e.table_name
ORDER BY e.table_name;

-- 2. Contracte exacte de 46 columnes: absencia i tipus divergent.
SELECT e.table_name AS taula, e.column_name AS columna, e.expected_type AS tipus_esperat,
       c.COLUMN_TYPE AS tipus_real,
       CASE WHEN c.COLUMN_NAME IS NULL THEN 'MISSING'
            WHEN LOWER(c.COLUMN_TYPE) <> e.expected_type THEN 'TYPE_MISMATCH'
            ELSE 'OK' END AS validacio
FROM (
  SELECT 'payment_access_contact' AS table_name, 'UUID_AUTHORIZATION' AS column_name, 'char(36)' AS expected_type
  UNION ALL SELECT 'payment_access_contact' AS table_name, 'SOURCE_TYPE' AS column_name, 'varchar(12)' AS expected_type
  UNION ALL SELECT 'payment_access_contact' AS table_name, 'ID_INSC' AS column_name, 'bigint unsigned' AS expected_type
  UNION ALL SELECT 'payment_access_contact' AS table_name, 'IDPAG' AS column_name, 'bigint unsigned' AS expected_type
  UNION ALL SELECT 'payment_access_contact' AS table_name, 'PAYER_NAME' AS column_name, 'varchar(150)' AS expected_type
  UNION ALL SELECT 'payment_access_contact' AS table_name, 'PAYER_EMAIL' AS column_name, 'varchar(254)' AS expected_type
  UNION ALL SELECT 'payment_access_contact' AS table_name, 'EMAIL_SHA256' AS column_name, 'char(64)' AS expected_type
  UNION ALL SELECT 'payment_access_contact' AS table_name, 'AUTHORIZED_BY' AS column_name, 'varchar(120)' AS expected_type
  UNION ALL SELECT 'payment_access_contact' AS table_name, 'CHANGE_REASON' AS column_name, 'varchar(255)' AS expected_type
  UNION ALL SELECT 'payment_access_contact' AS table_name, 'STATUS' AS column_name, 'varchar(12)' AS expected_type
  UNION ALL SELECT 'payment_access_contact' AS table_name, 'CREATED_AT' AS column_name, 'datetime(6)' AS expected_type
  UNION ALL SELECT 'payment_access_contact' AS table_name, 'REVOKED_AT' AS column_name, 'datetime(6)' AS expected_type
  UNION ALL SELECT 'payment_access_contact' AS table_name, 'REVOKED_BY' AS column_name, 'varchar(120)' AS expected_type
  UNION ALL SELECT 'payment_access_contact' AS table_name, 'ACTIVE_ID_INSC' AS column_name, 'bigint unsigned' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'UUID_CHALLENGE' AS column_name, 'char(36)' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'SOURCE_TYPE' AS column_name, 'varchar(12)' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'ID_INSC' AS column_name, 'bigint unsigned' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'IDPAG' AS column_name, 'bigint unsigned' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'UUID_AUTHORIZATION' AS column_name, 'char(36)' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'RECIPIENT_NAME' AS column_name, 'varchar(150)' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'RECIPIENT_EMAIL_SNAPSHOT' AS column_name, 'varchar(254)' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'RECIPIENT_SHA256' AS column_name, 'char(64)' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'SESSION_BINDING_HASH' AS column_name, 'char(64)' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'OTP_HASH' AS column_name, 'char(64)' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'STATUS' AS column_name, 'varchar(24)' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'FAILED_ATTEMPTS' AS column_name, 'tinyint unsigned' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'CREATED_AT' AS column_name, 'datetime(6)' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'EXPIRES_AT' AS column_name, 'datetime(6)' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'SMTP_ATTEMPTED_AT' AS column_name, 'datetime(6)' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'SMTP_DESTINATION_EMAIL' AS column_name, 'varchar(254)' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'SMTP_ACCEPTED_AT' AS column_name, 'datetime(6)' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'PROVIDER_REF' AS column_name, 'varchar(120)' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'ERROR_CODE' AS column_name, 'varchar(60)' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'VERIFIED_AT' AS column_name, 'datetime(6)' AS expected_type
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'INVALIDATED_AT' AS column_name, 'datetime(6)' AS expected_type
  UNION ALL SELECT 'payment_access_audit' AS table_name, 'ID' AS column_name, 'bigint unsigned' AS expected_type
  UNION ALL SELECT 'payment_access_audit' AS table_name, 'EVENT_CODE' AS column_name, 'varchar(48)' AS expected_type
  UNION ALL SELECT 'payment_access_audit' AS table_name, 'SOURCE_TYPE' AS column_name, 'varchar(12)' AS expected_type
  UNION ALL SELECT 'payment_access_audit' AS table_name, 'ID_INSC' AS column_name, 'bigint unsigned' AS expected_type
  UNION ALL SELECT 'payment_access_audit' AS table_name, 'IDPAG' AS column_name, 'bigint unsigned' AS expected_type
  UNION ALL SELECT 'payment_access_audit' AS table_name, 'UUID_AUTHORIZATION' AS column_name, 'char(36)' AS expected_type
  UNION ALL SELECT 'payment_access_audit' AS table_name, 'UUID_CHALLENGE' AS column_name, 'char(36)' AS expected_type
  UNION ALL SELECT 'payment_access_audit' AS table_name, 'ACTOR_TYPE' AS column_name, 'varchar(16)' AS expected_type
  UNION ALL SELECT 'payment_access_audit' AS table_name, 'ACTOR_ID' AS column_name, 'varchar(120)' AS expected_type
  UNION ALL SELECT 'payment_access_audit' AS table_name, 'RECIPIENT_SHA256' AS column_name, 'char(64)' AS expected_type
  UNION ALL SELECT 'payment_access_audit' AS table_name, 'CREATED_AT' AS column_name, 'datetime(6)' AS expected_type
) e
LEFT JOIN information_schema.COLUMNS c ON c.TABLE_SCHEMA=DATABASE()
 AND c.TABLE_NAME=e.table_name AND c.COLUMN_NAME=e.column_name
ORDER BY e.table_name,e.column_name;

-- 3. Restriccions i indexos significatius (mateix usuari de lectura).
SELECT e.table_name AS taula, e.index_name AS index_esperat,
       CASE WHEN s.INDEX_NAME IS NULL THEN 'MISSING'
            WHEN e.index_name='uq_payment_access_active_source' AND s.NON_UNIQUE <> 0 THEN 'NOT_UNIQUE'
            ELSE 'OK' END AS validacio
FROM (
  SELECT 'payment_access_contact' AS table_name, 'uq_payment_access_active_source' AS index_name
  UNION ALL SELECT 'payment_access_contact' AS table_name, 'idx_payment_access_history' AS index_name
  UNION ALL SELECT 'payment_access_contact' AS table_name, 'idx_payment_access_order' AS index_name
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'idx_payment_challenge_scope_time' AS index_name
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'idx_payment_challenge_session' AS index_name
  UNION ALL SELECT 'payment_access_challenge' AS table_name, 'idx_payment_challenge_status' AS index_name
  UNION ALL SELECT 'payment_access_audit' AS table_name, 'idx_payment_access_audit_scope' AS index_name
  UNION ALL SELECT 'payment_access_audit' AS table_name, 'idx_payment_access_audit_challenge' AS index_name
) e
LEFT JOIN (SELECT TABLE_NAME,INDEX_NAME, MIN(NON_UNIQUE) AS NON_UNIQUE FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA=DATABASE() GROUP BY TABLE_NAME, INDEX_NAME) s
 ON s.TABLE_NAME=e.table_name AND s.INDEX_NAME=e.index_name
ORDER BY e.table_name,e.index_name;

-- 4. Unica FK fisica del modul (challenge -> contact); audit no te FK.
SELECT 'fk_payment_challenge_contact' AS fk_esperada,
 CASE WHEN COUNT(*)=1 THEN 'OK' ELSE 'MISSING_OR_MISMATCH' END AS validacio
FROM information_schema.KEY_COLUMN_USAGE k
WHERE k.CONSTRAINT_SCHEMA=DATABASE()
 AND k.TABLE_NAME='payment_access_challenge'
 AND k.CONSTRAINT_NAME='fk_payment_challenge_contact'
 AND k.COLUMN_NAME='UUID_AUTHORIZATION'
 AND k.REFERENCED_TABLE_NAME='payment_access_contact'
 AND k.REFERENCED_COLUMN_NAME='UUID_AUTHORIZATION';


-- 5. CHECKs de domini previstos a la migracio original (informació visible a l'usuari SQL).
SELECT e.table_name AS taula, e.constraint_name AS check_esperat,
       CASE WHEN tc.CONSTRAINT_NAME IS NULL THEN 'MISSING' ELSE 'OK' END AS validacio
FROM (
 SELECT 'payment_access_contact' AS table_name, 'chk_payment_access_contact_source' AS constraint_name
 UNION ALL  SELECT 'payment_access_contact' AS table_name, 'chk_payment_access_contact_status' AS constraint_name
 UNION ALL  SELECT 'payment_access_contact' AS table_name, 'chk_payment_access_contact_ids' AS constraint_name
 UNION ALL  SELECT 'payment_access_contact' AS table_name, 'chk_payment_access_contact_revocation' AS constraint_name
 UNION ALL  SELECT 'payment_access_challenge' AS table_name, 'chk_payment_challenge_source' AS constraint_name
 UNION ALL  SELECT 'payment_access_challenge' AS table_name, 'chk_payment_challenge_status' AS constraint_name
 UNION ALL  SELECT 'payment_access_challenge' AS table_name, 'chk_payment_challenge_attempts' AS constraint_name
 UNION ALL  SELECT 'payment_access_challenge' AS table_name, 'chk_payment_challenge_expiry' AS constraint_name
 UNION ALL  SELECT 'payment_access_audit' AS table_name, 'chk_payment_access_audit_source' AS constraint_name
) e
LEFT JOIN information_schema.TABLE_CONSTRAINTS tc ON tc.CONSTRAINT_SCHEMA=DATABASE()
 AND tc.TABLE_NAME=e.table_name AND tc.CONSTRAINT_NAME=e.constraint_name
 AND tc.CONSTRAINT_TYPE='CHECK'
ORDER BY e.table_name,e.constraint_name;

-- 6. Numero d'events / challenges per estat, SENSE accedir a PII ni codis.
-- No fer SELECT * de contactes o challenges. Si la BD esta buida, no hi ha dades a provar.
-- Consultes opcionals NOMES si les 3 taules existeixen:
-- SELECT STATUS, COUNT(*) AS registres FROM payment_access_challenge GROUP BY STATUS;
-- SELECT EVENT_CODE, COUNT(*) AS registres FROM payment_access_audit GROUP BY EVENT_CODE;

-- 7. Si hi ha errors, examinar el DDL amb SHOW CREATE TABLE i verificar
-- sif_schema_migration segons el format existent; no tornem a crear taules.
