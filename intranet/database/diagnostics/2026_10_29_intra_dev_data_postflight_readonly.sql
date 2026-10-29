-- 29/10/2026 - INTRA-DEV data postflight | SELECT ONLY.
-- Count expectations represent a complete controlled import, NOT a partial run.
-- RBAC values are candidates only; never infer that rights are active or approved.
SELECT 'rols' AS relation_name, COUNT(*) AS rows_present, 13 AS rows_in_original FROM intra_dev.rols
UNION ALL SELECT 'apartats',COUNT(*),109 FROM intra_dev.apartats
UNION ALL SELECT 'funcionalitats',COUNT(*),44 FROM intra_dev.funcionalitats
UNION ALL SELECT 'codis_errors_intranet',COUNT(*),655 FROM intra_dev.codis_errors_intranet
UNION ALL SELECT 'entitats',COUNT(*),91 FROM intra_dev.entitats
UNION ALL SELECT 'entitats_resp',COUNT(*),167 FROM intra_dev.entitats_resp
UNION ALL SELECT 'pendents',COUNT(*),509 FROM intra_dev.pendents
UNION ALL SELECT 'xarxes_dates',COUNT(*),237 FROM intra_dev.xarxes_dates
UNION ALL SELECT 'usuaris',COUNT(*),32 FROM intra_dev.usuaris
UNION ALL SELECT 'params',COUNT(*),39 FROM intra_dev.params
UNION ALL SELECT 'motiu_canvi',COUNT(*),0 FROM intra_dev.motiu_canvi
UNION ALL SELECT 'intra_user_role',COUNT(*),49 FROM intra_dev.intra_user_role
UNION ALL SELECT 'intra_apartat_permission',COUNT(*),577 FROM intra_dev.intra_apartat_permission
UNION ALL SELECT 'intra_role_permission',COUNT(*),81 FROM intra_dev.intra_role_permission
UNION ALL SELECT 'intra_sif_action_journal',COUNT(*),0 FROM intra_dev.intra_sif_action_journal
UNION ALL SELECT 'notificacions',COUNT(*),0 FROM intra_dev.notificacions
UNION ALL SELECT 'notificacions_usuaris',COUNT(*),0 FROM intra_dev.notificacions_usuaris;
SELECT 'USER_ROLE_ORPHAN' AS test, COUNT(*) AS errors
FROM intra_dev.intra_user_role ur
LEFT JOIN intra_dev.usuaris u ON u.ID=ur.USUARI_ID
LEFT JOIN intra_dev.rols r ON r.ID=ur.ROL_ID
WHERE u.ID IS NULL OR r.ID IS NULL
UNION ALL SELECT 'APARTAT_ROLE_ORPHAN',COUNT(*)
FROM intra_dev.intra_apartat_permission ap
LEFT JOIN intra_dev.apartats a ON a.ID=ap.APARTAT_ID
LEFT JOIN intra_dev.rols r ON r.ID=ap.ROL_ID
WHERE a.ID IS NULL OR r.ID IS NULL
UNION ALL SELECT 'FUNCTION_ROLE_ORPHAN',COUNT(*)
FROM intra_dev.intra_role_permission fp
LEFT JOIN intra_dev.funcionalitats f ON f.ID=fp.FUNCIONALITAT_ID
LEFT JOIN intra_dev.rols r ON r.ID=fp.ROL_ID
WHERE f.ID IS NULL OR r.ID IS NULL;
SELECT expected.ID AS unknown_role_id
FROM (SELECT 10 AS ID UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 72) expected
WHERE NOT EXISTS (SELECT 1 FROM intra_dev.rols r WHERE r.ID=expected.ID);
SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE,ENFORCED
FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA='intra_dev'
AND TABLE_NAME IN ('intra_user_role','intra_role_permission',
                   'intra_apartat_permission','notificacions','intra_sif_action_journal');
-- PASS of counts alone does not show row-value equivalence or functionality.
-- Password/config backfills need a separate security approval and DEV credentials.
