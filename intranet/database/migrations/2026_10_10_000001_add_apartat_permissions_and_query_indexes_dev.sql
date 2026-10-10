-- PrisMa Intranet — millores additives del model DEV (16 taules)
-- Necessari DESPRES del bootstrap greenfield CORREGIT de 15 taules.
-- Només per a `intra_dev`; cap DROP/DELETE/UPDATE ni canvis WEB/SIF.
-- PRECONDICIO MANUAL: `intra_dev` ha d'estar completament creada amb les
-- 15 taules de la baseline de main i sense aquesta migracio aplicada.
-- No executar sobre importacions parcials. No repetir si ja hi ha l'index/taula.
-- L'usuaria esta important taules: esperar que acabi, executar preflight,
-- i conservar l'evidencia abans d'aplicar.
USE `intra_dev`;

-- Els apartats tenen permisos legacy serialitzats ROLS_VISUALITZAR/EDITAR/
-- ENVIAR_MSG; no eliminar-los ni canviar el codi abans del cutover RBAC.
CREATE TABLE `intra_apartat_permission` (
  `ROL_ID` int NOT NULL,
  `APARTAT_ID` int NOT NULL,
  `PERMISSION` varchar(24) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `CREATED_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`ROL_ID`,`APARTAT_ID`,`PERMISSION`),
  KEY `idx_intra_apartat_perm_resource` (`APARTAT_ID`,`PERMISSION`),
  CONSTRAINT `fk_intra_apartat_perm_rol` FOREIGN KEY (`ROL_ID`)
    REFERENCES `rols` (`ID`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_intra_apartat_perm_resource` FOREIGN KEY (`APARTAT_ID`)
    REFERENCES `apartats` (`ID`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `chk_intra_apartat_permission` CHECK
    (`PERMISSION` IN ('READ','WRITE','SEND_MESSAGE','APPROVE','ADMIN'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Menú: WHERE NIVELL=? AND ID_NIVELL_PARE=? ORDER BY ORDRE.
-- L'índex separat `idx_apartat_parent` preexistent es conserva, sense DROP.
ALTER TABLE `apartats`
  ADD KEY `idx_intra_apartats_menu` (`NIVELL`,`ID_NIVELL_PARE`,`ORDRE`),
  ADD KEY `idx_intra_apartats_url` (`URL`);

-- Paràmetres INTRANET: PARAM, TIPUS i dates DATAI/DATAF. El login\n-- històric consulta en canvi el params de WEB (ConnexioWeb).
ALTER TABLE `params`
  ADD KEY `idx_intra_params_key_window` (`PARAM`,`TIPUS`,`DATAI`,`DATAF`),
  ADD KEY `idx_intra_params_type_window` (`TIPUS`,`DATAI`,`DATAF`);

-- Històric de contactes d'entitat: ID_RESP pot tenir vàries versions de data.
ALTER TABLE `entitats_resp`
  ADD KEY `idx_intra_ent_resp_window` (`ID_RESP`,`DATAI`,`DATAF`);

-- Consulta d'entitats per RAO LIKE 'prefix%' i ORDER BY RAO.
ALTER TABLE `entitats`
  ADD KEY `idx_intra_entitats_rao` (`RAO`);

-- Pendents: llista oberts/fets i filtratge per responsable.
-- TIPUS és TEXT legacy; no afegir index sobre TEXT ni inferir un únic valor.
ALTER TABLE `pendents`
  ADD KEY `idx_intra_pendents_oberts` (`DOIT`,`PRIORITAT`,`DATE_ESTIMATE`),
  ADD KEY `idx_intra_pendents_fets` (`DOIT`,`DATA_REALITZADA`),
  ADD KEY `idx_intra_pendents_usuari` (`QUI`,`DOIT`,`DATE_ESTIMATE`);

-- Calendari de publicacions de xarxes: WHERE DATA = ?.
ALTER TABLE `xarxes_dates`
  ADD KEY `idx_intra_xarxes_data` (`DATA`);

-- Ni `motiu_canvi.ID_INSC` ni `entitats.ID_RESP` reben FK:
-- la primera referencia WEB (pot estar en un altre host),
-- la segona apunta a un grup temporal no unic a entitats_resp.
-- NO s'han alterat `usuaris.ROLS` ni els ACL CSV dels apartats.
