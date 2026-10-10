-- ===================== GREENFIELD — INTRANET intra_pre =====================
-- No és el bootstrap legacy. Opció MODERNA PER BD BUIDA: no executar tots dos.
-- PAY/SIF és l'únic propietari de la facturació fiscal i del ledger econòmic.
-- No utilitzar a intranet_prisma ni a cap servidor de producció.
-- PrisMa: instal·lació inicial EXCLUSIVA de `intra_dev` (BASE BUIDA).
-- Origen de columnes i noms: `intranet_prisma` (només estructura, 2026-10-10).
-- SHA-256 del fitxer original: 6aebb407e5fd5e9a991f14c35423ed7086ae0958e995e9e0fc03cc5bf21e7ecc
-- No conté dades, usuaris de producció, INSERT, DROP ni esborrats.
-- GREENFIELD: InnoDB + utf8mb4 + índexs i noves taules segures d'autorització/accions.
-- STOP si la BD ja conté taules: aquest fitxer és exclusiu per a esquema buit.
-- Aquest USE fix impedeix executar la instal·lació accidentalment en `intranet_prisma`.
USE `intra_pre`;

-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Servidor: localhost
-- Tiempo de generación: 10-10-2026 a las 21:51:56
-- Versión del servidor: 8.0.40
-- Versión de PHP: 7.4.33

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Esquema d’origen: `intranet_prisma`; destí d’aquest script: `intra_dev`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `apartats`
--

CREATE TABLE `apartats` (
  `ID` int NOT NULL,
  `ICONA` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `NOM` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `NIVELL` int NOT NULL DEFAULT '1',
  `URL` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ID_NIVELL_PARE` int NOT NULL DEFAULT '0',
  `ROLS_VISUALITZAR` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '1',
  `ROLS_EDITAR` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '1',
  `ROLS_ENVIAR_MSG` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '1',
  `ORDRE` int NOT NULL,
  `ANTIBUG` timestamp NOT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Exclosa del model nou: `apartats_` (sense ús segons responsable)
--


-- --------------------------------------------------------

--
-- Exclosa del model nou: `calendari_moduls` (sense ús segons responsable)
--


-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `codis_errors_intranet`
--

CREATE TABLE `codis_errors_intranet` (
  `ID` int NOT NULL,
  `CODI` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `NOM_ERROR` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ORIGEN_ERROR` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `entitats`
--

CREATE TABLE `entitats` (
  `ID` int NOT NULL,
  `CIF` varchar(9) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `RAO` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ADRECA` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `CP` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `POBLACIO` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ID_RESP` int NOT NULL,
  `ANTIBUG` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `entitats_resp`
--

CREATE TABLE `entitats_resp` (
  `ID` int NOT NULL,
  `ID_RESP` int NOT NULL,
  `NOM` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `COGNOMS` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `CORREU` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `DATAI` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `DATAF` datetime DEFAULT NULL,
  `ANTIBUG` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `funcionalitats`
--

CREATE TABLE `funcionalitats` (
  `ID` int NOT NULL,
  `APARTAT` int NOT NULL DEFAULT '1',
  `ID_FUNCIO` int DEFAULT NULL,
  `NOM_FUNCIO` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `DESC_FUNCIO` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `ID_APARTAT_FUNCIO` int NOT NULL,
  `ROLS` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ORDRE` int NOT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------


-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `motiu_canvi`
--

CREATE TABLE `motiu_canvi` (
  `ID` int NOT NULL,
  `ID_INSC` int NOT NULL,
  `TYPE_CANVI` int DEFAULT NULL,
  `TYPE_CANVI2` int DEFAULT NULL,
  `DETAILS` text,
  `ANTIBUG` int NOT NULL,
  -- Una projecció administrativa opcional de l'esdeveniment canònic al SIF.
  -- NULL en registres històrics sense UUID; cap FK entre BDs/hosts.
  `SIF_UUID_EVENT` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `ID_INSC_DESTI` int DEFAULT NULL,
  `ACTOR_ID` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `CORRELATION_ID` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `REASON_CODE` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `OCCURRED_AT` datetime(6) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `params`
--

CREATE TABLE `params` (
  `ID` int NOT NULL,
  `PARAM` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `TIPUS` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `VALOR` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `DATAI` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'inclòs',
  `DATAF` timestamp NULL DEFAULT NULL COMMENT 'inclòs'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `pendents`
--

CREATE TABLE `pendents` (
  `ID` int NOT NULL,
  `TIPUS` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '01 - MRKT\r\n02 - INTRANET\r\n03 - WEB\r\n04 - XS\r\n05 - MAILING\r\n06 - TASTETS\r\n07 - INTRANET TUTOR\r\n08 - INTRANET ALUMNE\r\n09 - CURSOS\r\n10 - DEVELOPER (ÉS PER EL CALENDARI)',
  `QUI` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'meriem_developer',
  `TITOL` varchar(300) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `DESCRIPCIO` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `URL` varchar(300) DEFAULT NULL,
  `PRIORITAT` int NOT NULL DEFAULT '5' COMMENT '0 - NO DETERMINADA\r\n1 - MOLT URGENT\r\n2 - A CURT TERMINI\r\n3 - A MIG TERMINI\r\n4 - QUAN ES PUGUI\r\n',
  `MOTIU_PRIO` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `DATE_ESTIMATE` date DEFAULT NULL COMMENT 'NULL NO ES POT ESTIMAR',
  `DOIT` tinyint(1) NOT NULL DEFAULT '0',
  `DATA_REALITZADA` datetime DEFAULT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `rols`
--

CREATE TABLE `rols` (
  `ID` int NOT NULL,
  `ROL` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `usuaris`
--

CREATE TABLE `usuaris` (
  `ID` int NOT NULL,
  `USUARI` varchar(102) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `PASSWORD` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `ROLS` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `NOM` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `COGNOMS` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `IMG_PERFIL` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `DEPARTAMENT` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '',
  `ROL_PROVA` tinyint NOT NULL DEFAULT '0',
  `MENU_EXT` int NOT NULL DEFAULT '0',
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `xarxes_dates`
--

CREATE TABLE `xarxes_dates` (
  `ID` int NOT NULL,
  `NOM` varchar(300) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `TIPUS` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '#INICI -> INICI DE CURSOS\r\n#EDICIÓ -> EDICIÓ DE CURSOS\r\n#DIA -> DIA INTERNACIONAL',
  `DATA` date DEFAULT NULL,
  `TEXT_PUBLICACIO` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ID_POST_PUBLICAT` int NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `apartats`
--
ALTER TABLE `apartats`
  ADD PRIMARY KEY (`ID`);

--
-- Exclosa del model nou: `apartats_` (sense ús segons responsable)
--

--
-- Exclosa del model nou: `calendari_moduls` (sense ús segons responsable)
--

--
-- Indices de la tabla `codis_errors_intranet`
--
ALTER TABLE `codis_errors_intranet`
  ADD PRIMARY KEY (`ID`),
  ADD UNIQUE KEY `CODI` (`CODI`);

--
-- Indices de la tabla `entitats`
--
ALTER TABLE `entitats`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `CIF` (`CIF`);

--
-- Indices de la tabla `entitats_resp`
--
ALTER TABLE `entitats_resp`
  ADD PRIMARY KEY (`ID`),
  ADD UNIQUE KEY `ID` (`ID`),
  ADD KEY `DATAI` (`DATAI`),
  ADD KEY `ID_RESP` (`ID_RESP`);

--
-- Indices de la tabla `funcionalitats`
--
ALTER TABLE `funcionalitats`
  ADD PRIMARY KEY (`ID`);


--
-- Indices de la tabla `motiu_canvi`
--
ALTER TABLE `motiu_canvi`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `params`
--
ALTER TABLE `params`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `PARAM` (`PARAM`);

--
-- Indices de la tabla `pendents`
--
ALTER TABLE `pendents`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `rols`
--
ALTER TABLE `rols`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `ID` (`ID`);

--
-- Indices de la tabla `usuaris`
--
ALTER TABLE `usuaris`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `USUARI` (`USUARI`);

--
-- Indices de la tabla `xarxes_dates`
--
ALTER TABLE `xarxes_dates`
  ADD PRIMARY KEY (`ID`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `apartats`
--
ALTER TABLE `apartats`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- Exclosa del model nou: `apartats_` (sense ús segons responsable)
--

--
-- Exclosa del model nou: `calendari_moduls` (sense ús segons responsable)
--

--
-- AUTO_INCREMENT de la tabla `codis_errors_intranet`
--
ALTER TABLE `codis_errors_intranet`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `entitats`
--
ALTER TABLE `entitats`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `entitats_resp`
--
ALTER TABLE `entitats_resp`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `funcionalitats`
--
ALTER TABLE `funcionalitats`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;


--
-- AUTO_INCREMENT de la tabla `motiu_canvi`
--
ALTER TABLE `motiu_canvi`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `params`
--
ALTER TABLE `params`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `pendents`
--
ALTER TABLE `pendents`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `rols`
--
ALTER TABLE `rols`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `usuaris`
--
ALTER TABLE `usuaris`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `xarxes_dates`
--
ALTER TABLE `xarxes_dates`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;


-- Indexing, without inventing uniqueness of existing legacy references.
ALTER TABLE `motiu_canvi`
  ADD KEY `idx_motiu_canvi_insc` (`ID_INSC`),
  ADD UNIQUE KEY `uq_motiu_canvi_sif_event` (`SIF_UUID_EVENT`),
  ADD KEY `idx_motiu_canvi_insc_occurred` (`ID_INSC`,`OCCURRED_AT`);
ALTER TABLE `funcionalitats`
  ADD KEY `idx_func_apartat` (`ID_APARTAT_FUNCIO`),
  ADD KEY `idx_func_parent` (`APARTAT`);
ALTER TABLE `entitats` ADD KEY `idx_entitat_responsable` (`ID_RESP`);
ALTER TABLE `apartats` ADD KEY `idx_apartat_parent` (`ID_NIVELL_PARE`);

-- Shadow model: NOT a replacement for legacy usuaris.ROLS / apartats.ROLS_*.
-- New applications may read it after an explicit permissions migration.
CREATE TABLE `intra_user_role` (
 `USUARI_ID` int NOT NULL,
 `ROL_ID` int NOT NULL,
 `ASSIGNED_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 PRIMARY KEY (`USUARI_ID`,`ROL_ID`),
 KEY `idx_intra_user_role_role` (`ROL_ID`),
 CONSTRAINT `fk_intra_user_role_user` FOREIGN KEY (`USUARI_ID`)
   REFERENCES `usuaris` (`ID`) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT `fk_intra_user_role_role` FOREIGN KEY (`ROL_ID`)
   REFERENCES `rols` (`ID`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `intra_role_permission` (
 `ROL_ID` int NOT NULL,
 `FUNCIONALITAT_ID` int NOT NULL,
 `PERMISSION` varchar(24) NOT NULL,
 `CREATED_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 PRIMARY KEY (`ROL_ID`,`FUNCIONALITAT_ID`,`PERMISSION`),
 KEY `idx_intra_permission_function` (`FUNCIONALITAT_ID`),
 CONSTRAINT `fk_intra_permission_role` FOREIGN KEY (`ROL_ID`)
   REFERENCES `rols` (`ID`) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT `fk_intra_permission_function` FOREIGN KEY (`FUNCIONALITAT_ID`)
   REFERENCES `funcionalitats` (`ID`) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT `chk_intra_permission` CHECK
   (`PERMISSION` IN ('READ','WRITE','SEND_MESSAGE','APPROVE','ADMIN'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Intranet logs administrative intent/ack; PAY/SIF owns fiscal documents.
-- No password, name, email or fiscal payload is stored in this journal.
CREATE TABLE `intra_sif_action_journal` (
 `ID` bigint unsigned NOT NULL AUTO_INCREMENT,
 `REQUEST_UUID` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 `USUARI_ID` int NOT NULL,
 `ACTION_CODE` varchar(64) NOT NULL,
 `SOURCE_KIND` varchar(40) NOT NULL,
 `SOURCE_ID` varchar(80) NOT NULL,
 `IDEMPOTENCY_KEY` varchar(160) COLLATE utf8mb4_bin NOT NULL,
 `SNAPSHOT_SHA256` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 `SIF_OPERATION_UUID` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
 `STATUS` varchar(24) NOT NULL DEFAULT 'PENDING',
 `LAST_ERROR_CODE` varchar(80) DEFAULT NULL,
 `CREATED_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 `UPDATED_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
 PRIMARY KEY (`ID`),
 UNIQUE KEY `uq_intra_sif_action_uuid` (`REQUEST_UUID`),
 UNIQUE KEY `uq_intra_sif_action_idp` (`IDEMPOTENCY_KEY`),
 KEY `idx_intra_sif_action_queue` (`STATUS`,`CREATED_AT`),
 KEY `idx_intra_sif_action_actor` (`USUARI_ID`,`CREATED_AT`),
 CONSTRAINT `fk_intra_sif_action_user` FOREIGN KEY (`USUARI_ID`)
   REFERENCES `usuaris` (`ID`) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT `chk_intra_sif_action_status` CHECK
   (`STATUS` IN ('PENDING','ACKNOWLEDGED','FAILED','REVIEW_REQUIRED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- IMPORTANTE: aquest SQL només és vàlid per a una BD nova i COMPLETAMENT BUIDA.
-- Si ja heu començat a importar una versió anterior amb error #1253,
-- executeu primer el preflight i NO repetiu aquest SQL sobre taules existents.

-- OBJECTIU INTRANET: permisos, traça motiu de canvi i índexs basats en consultes legacy.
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
