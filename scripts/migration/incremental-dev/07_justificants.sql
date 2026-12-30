-- Seleccionar la base correcta abans de consultar el registre de lots.
SELECT plan_hash,job_type,COUNT(*) AS confirmades,MIN(committed_at) AS inici,MAX(committed_at) AS final_lot
FROM prisma_migration_v3 GROUP BY plan_hash,job_type;
SELECT job_key,body_hash,plan_hash,job_type,committed_at FROM prisma_migration_v3 ORDER BY committed_at,job_key;
