-- Neteja no destructiva: retira només l'ACL de la mostra. NO esborra llibre econòmic ni proves.
USE sif_dev;
SET @actor='meriem_developer';
START TRANSACTION;
DELETE a FROM pending_refund_access a JOIN pending_refund_case c ON c.case_id=a.case_id
WHERE a.actor_id=@actor AND a.can_manage=0 AND a.can_decide=0
 AND c.case_id BETWEEN 'fac04400-2026-4dec-8000-000000000001' AND 'fac04400-2026-4dec-8000-000000000011'
 AND c.origin_key=UNHEX(SHA2(CONCAT('DEV-FAC044-20261225:',CAST(RIGHT(c.case_id,12) AS UNSIGNED)),256))
 AND NOT EXISTS (SELECT 1 FROM pending_refund_settlement s WHERE s.case_id=c.case_id);
COMMIT;
