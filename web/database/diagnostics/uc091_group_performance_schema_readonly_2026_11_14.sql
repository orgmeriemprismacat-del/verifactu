-- UC091/UC118 · HIPOTESI: error 503 en validar la transaccio de GRUP.
-- NOMES CONSULTES DE LECTURA; executar des de phpMyAdmin, separadament si
-- una instruccio falla. No executar cap alta, correu, IDPAG o transaccio.
-- Aquestes consultes usen la connexio de phpMyAdmin; no acrediten permisos
-- ni instrumentacio de la connexio PHP de WEB-DEV. El log PHP es definitiu.

-- 1. Versio i disponibilitat global de Performance Schema.
SELECT VERSION() AS version_servidor,
       @@version_comment AS distribucio,
       @@performance_schema AS performance_schema_activat;

-- 2. Funcio incorporada del servidor MySQL.
-- Si dona 1305 (funcio absent) o un altre error, copiar NOMES error i codi.
SELECT PS_CURRENT_THREAD_ID() AS id_thread_performance_schema;

-- 3. Taula que consulta UC091; cal existir i disposar de les columnes.
SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'performance_schema'
  AND TABLE_NAME = 'events_transactions_current'
  AND COLUMN_NAME IN ('THREAD_ID', 'STATE', 'ISOLATION_LEVEL')
ORDER BY ORDINAL_POSITION;

-- 4. Instrumentacio; pot requerir permisos addicionals.
-- Si aquest SELECT dona 1142/denegat, no alterar permisos ni instruments.
SELECT NAME, ENABLED
FROM performance_schema.setup_consumers
WHERE NAME = 'events_transactions_current';

SELECT NAME, ENABLED
FROM performance_schema.setup_instruments
WHERE NAME = 'transaction';

-- 5. Prova de lectura segura de la taula, sense contingut sensible.
-- No exigeix una transaccio activa a la sessio phpMyAdmin.
-- Una consulta correcta amb 0 files NO es prova del funcionament de PHP.
SELECT COUNT(*) AS events_visibles
FROM performance_schema.events_transactions_current;
