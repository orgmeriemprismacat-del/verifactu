-- PRIVATE SNAPSHOT / READ ONLY. Returns ONE JSON with role catalog names,
-- never user names, passwords or emails. Treat role names as private policy data.
-- Do not put the JSON into GitHub, PR, issue, chat or public artifact.
-- Export its value to a PRIVATE JSON file outside the repository and run
-- scripts/migration/prepare_intra_rbac_backfill.py.
SELECT JSON_OBJECT(
  'schema', 'intra_dev',
  'rols', COALESCE((SELECT JSON_ARRAYAGG(JSON_OBJECT('ID', r.ID, 'ROL', r.ROL))
                   FROM intra_dev.rols r), JSON_ARRAY()),
  'usuaris', COALESCE((SELECT JSON_ARRAYAGG(JSON_OBJECT('ID', u.ID, 'ROLS', u.ROLS))
                      FROM intra_dev.usuaris u), JSON_ARRAY()),
  'apartats', COALESCE((SELECT JSON_ARRAYAGG(JSON_OBJECT(
                          'ID', a.ID, 'ROLS_VISUALITZAR', a.ROLS_VISUALITZAR,
                          'ROLS_EDITAR', a.ROLS_EDITAR, 'ROLS_ENVIAR_MSG', a.ROLS_ENVIAR_MSG))
                       FROM intra_dev.apartats a), JSON_ARRAY()),
  'funcionalitats', COALESCE((SELECT JSON_ARRAYAGG(JSON_OBJECT('ID', f.ID, 'ROLS', f.ROLS))
                             FROM intra_dev.funcionalitats f), JSON_ARRAY()),
  'intra_user_role', COALESCE((SELECT JSON_ARRAYAGG(JSON_OBJECT(
                                 'USUARI_ID', ur.USUARI_ID, 'ROL_ID', ur.ROL_ID))
                              FROM intra_dev.intra_user_role ur), JSON_ARRAY()),
  'intra_apartat_permission', COALESCE((SELECT JSON_ARRAYAGG(JSON_OBJECT(
                                 'ROL_ID', ap.ROL_ID, 'APARTAT_ID', ap.APARTAT_ID,
                                 'PERMISSION', ap.PERMISSION))
                              FROM intra_dev.intra_apartat_permission ap), JSON_ARRAY()),
  'intra_role_permission', COALESCE((SELECT JSON_ARRAYAGG(JSON_OBJECT(
                                 'ROL_ID', rp.ROL_ID, 'FUNCIONALITAT_ID', rp.FUNCIONALITAT_ID,
                                 'PERMISSION', rp.PERMISSION))
                              FROM intra_dev.intra_role_permission rp), JSON_ARRAY())
) AS private_rbac_snapshot_json;
