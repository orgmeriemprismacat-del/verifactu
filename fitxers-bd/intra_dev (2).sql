-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Servidor: localhost
-- Tiempo de generación: 28-10-2026 a las 23:54:50
-- Versión del servidor: 8.0.40
-- Versión de PHP: 7.4.34-dev

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `intra_dev`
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

--
-- Estructura de tabla para la tabla `intra_apartat_permission`
--

CREATE TABLE `intra_apartat_permission` (
  `ROL_ID` int NOT NULL,
  `APARTAT_ID` int NOT NULL,
  `PERMISSION` varchar(24) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `CREATED_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
) ;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `intra_role_permission`
--

CREATE TABLE `intra_role_permission` (
  `ROL_ID` int NOT NULL,
  `FUNCIONALITAT_ID` int NOT NULL,
  `PERMISSION` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CREATED_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
) ;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `intra_sif_action_journal`
--

CREATE TABLE `intra_sif_action_journal` (
  `ID` bigint UNSIGNED NOT NULL,
  `REQUEST_UUID` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `USUARI_ID` int NOT NULL,
  `ACTION_CODE` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `SOURCE_KIND` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `SOURCE_ID` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `IDEMPOTENCY_KEY` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `SNAPSHOT_SHA256` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `SIF_OPERATION_UUID` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `STATUS` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'PENDING',
  `LAST_ERROR_CODE` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `CREATED_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `UPDATED_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)
) ;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `intra_user_role`
--

CREATE TABLE `intra_user_role` (
  `USUARI_ID` int NOT NULL,
  `ROL_ID` int NOT NULL,
  `ASSIGNED_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  `SIF_UUID_EVENT` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `ID_INSC_DESTI` int DEFAULT NULL,
  `ACTOR_ID` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `CORRELATION_ID` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `REASON_CODE` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `OCCURRED_AT` datetime(6) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `notificacions`
--

CREATE TABLE `notificacions` (
  `ID` bigint UNSIGNED NOT NULL,
  `UUID_NOTIFICACIO` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `ORIGEN_SISTEMA` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ID_EVENT_ORIGEN` varchar(140) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `UUID_INCIDENCIA_SIF` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `CORRELATION_ID` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `CATEGORIA` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CODI` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `SEVERITAT` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'MEDIUM',
  `ESTAT_ORIGEN` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `TITOL` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `MISSATGE` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `RECURS_TIPUS` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `RECURS_ID` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `URL_DESTI` varchar(400) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ACCIO_REQUERIDA` tinyint(1) NOT NULL DEFAULT '0',
  `OCCURRED_AT` datetime(6) NOT NULL,
  `SYNCED_AT` datetime(6) DEFAULT NULL,
  `CREATED_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `UPDATED_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)
) ;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `notificacions_usuaris`
--

CREATE TABLE `notificacions_usuaris` (
  `NOTIFICACIO_ID` bigint UNSIGNED NOT NULL,
  `USUARI_ID` int NOT NULL,
  `ASSIGNADA_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `VISTA_AT` datetime(6) DEFAULT NULL,
  `LLEGIDA_AT` datetime(6) DEFAULT NULL,
  `DESCARTADA_AT` datetime(6) DEFAULT NULL,
  `CONFIRMADA_AT` datetime(6) DEFAULT NULL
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
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_apartat_parent` (`ID_NIVELL_PARE`),
  ADD KEY `idx_intra_apartats_menu` (`NIVELL`,`ID_NIVELL_PARE`,`ORDRE`),
  ADD KEY `idx_intra_apartats_url` (`URL`);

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
  ADD KEY `idx_entitat_responsable` (`ID_RESP`),
  ADD KEY `CIF` (`CIF`),
  ADD KEY `idx_intra_entitats_rao` (`RAO`);

--
-- Indices de la tabla `entitats_resp`
--
ALTER TABLE `entitats_resp`
  ADD PRIMARY KEY (`ID`),
  ADD UNIQUE KEY `ID` (`ID`),
  ADD KEY `DATAI` (`DATAI`),
  ADD KEY `ID_RESP` (`ID_RESP`),
  ADD KEY `idx_intra_ent_resp_window` (`ID_RESP`,`DATAI`,`DATAF`);

--
-- Indices de la tabla `funcionalitats`
--
ALTER TABLE `funcionalitats`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_func_apartat` (`ID_APARTAT_FUNCIO`),
  ADD KEY `idx_func_parent` (`APARTAT`);

--
-- Indices de la tabla `intra_apartat_permission`
--
ALTER TABLE `intra_apartat_permission`
  ADD PRIMARY KEY (`ROL_ID`,`APARTAT_ID`,`PERMISSION`),
  ADD KEY `idx_intra_apartat_perm_resource` (`APARTAT_ID`,`PERMISSION`);

--
-- Indices de la tabla `intra_role_permission`
--
ALTER TABLE `intra_role_permission`
  ADD PRIMARY KEY (`ROL_ID`,`FUNCIONALITAT_ID`,`PERMISSION`),
  ADD KEY `idx_intra_permission_function` (`FUNCIONALITAT_ID`);

--
-- Indices de la tabla `intra_sif_action_journal`
--
ALTER TABLE `intra_sif_action_journal`
  ADD PRIMARY KEY (`ID`),
  ADD UNIQUE KEY `uq_intra_sif_action_uuid` (`REQUEST_UUID`),
  ADD UNIQUE KEY `uq_intra_sif_action_idp` (`IDEMPOTENCY_KEY`),
  ADD KEY `idx_intra_sif_action_queue` (`STATUS`,`CREATED_AT`),
  ADD KEY `idx_intra_sif_action_actor` (`USUARI_ID`,`CREATED_AT`);

--
-- Indices de la tabla `intra_user_role`
--
ALTER TABLE `intra_user_role`
  ADD PRIMARY KEY (`USUARI_ID`,`ROL_ID`),
  ADD KEY `idx_intra_user_role_role` (`ROL_ID`);

--
-- Indices de la tabla `motiu_canvi`
--
ALTER TABLE `motiu_canvi`
  ADD PRIMARY KEY (`ID`),
  ADD UNIQUE KEY `uq_motiu_canvi_sif_event` (`SIF_UUID_EVENT`),
  ADD KEY `idx_motiu_canvi_insc` (`ID_INSC`),
  ADD KEY `idx_motiu_canvi_insc_occurred` (`ID_INSC`,`OCCURRED_AT`);

--
-- Indices de la tabla `notificacions`
--
ALTER TABLE `notificacions`
  ADD PRIMARY KEY (`ID`),
  ADD UNIQUE KEY `uq_intra_notif_uuid` (`UUID_NOTIFICACIO`),
  ADD UNIQUE KEY `uq_intra_notif_origin_event` (`ORIGEN_SISTEMA`,`ID_EVENT_ORIGEN`),
  ADD KEY `idx_intra_notif_sif_incident` (`UUID_INCIDENCIA_SIF`),
  ADD KEY `idx_intra_notif_correlation` (`CORRELATION_ID`),
  ADD KEY `idx_intra_notif_origin_status` (`ORIGEN_SISTEMA`,`ESTAT_ORIGEN`,`CREATED_AT`),
  ADD KEY `idx_intra_notif_severity` (`SEVERITAT`,`CREATED_AT`),
  ADD KEY `idx_intra_notif_resource` (`RECURS_TIPUS`,`RECURS_ID`);

--
-- Indices de la tabla `notificacions_usuaris`
--
ALTER TABLE `notificacions_usuaris`
  ADD PRIMARY KEY (`NOTIFICACIO_ID`,`USUARI_ID`),
  ADD KEY `idx_intra_notif_user_pending` (`USUARI_ID`,`LLEGIDA_AT`,`DESCARTADA_AT`),
  ADD KEY `idx_intra_notif_user_assigned` (`USUARI_ID`,`ASSIGNADA_AT`);

--
-- Indices de la tabla `params`
--
ALTER TABLE `params`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `PARAM` (`PARAM`),
  ADD KEY `idx_intra_params_key_window` (`PARAM`,`TIPUS`,`DATAI`,`DATAF`),
  ADD KEY `idx_intra_params_type_window` (`TIPUS`,`DATAI`,`DATAF`);

--
-- Indices de la tabla `pendents`
--
ALTER TABLE `pendents`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_intra_pendents_oberts` (`DOIT`,`PRIORITAT`,`DATE_ESTIMATE`),
  ADD KEY `idx_intra_pendents_fets` (`DOIT`,`DATA_REALITZADA`),
  ADD KEY `idx_intra_pendents_usuari` (`QUI`,`DOIT`,`DATE_ESTIMATE`);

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
  ADD PRIMARY KEY (`ID`),
  ADD KEY `idx_intra_xarxes_data` (`DATA`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `apartats`
--
ALTER TABLE `apartats`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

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
-- AUTO_INCREMENT de la tabla `intra_sif_action_journal`
--
ALTER TABLE `intra_sif_action_journal`
  MODIFY `ID` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `motiu_canvi`
--
ALTER TABLE `motiu_canvi`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `notificacions`
--
ALTER TABLE `notificacions`
  MODIFY `ID` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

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

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `intra_apartat_permission`
--
ALTER TABLE `intra_apartat_permission`
  ADD CONSTRAINT `fk_intra_apartat_perm_resource` FOREIGN KEY (`APARTAT_ID`) REFERENCES `apartats` (`ID`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_intra_apartat_perm_rol` FOREIGN KEY (`ROL_ID`) REFERENCES `rols` (`ID`) ON DELETE RESTRICT ON UPDATE RESTRICT;

--
-- Filtros para la tabla `intra_role_permission`
--
ALTER TABLE `intra_role_permission`
  ADD CONSTRAINT `fk_intra_permission_function` FOREIGN KEY (`FUNCIONALITAT_ID`) REFERENCES `funcionalitats` (`ID`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_intra_permission_role` FOREIGN KEY (`ROL_ID`) REFERENCES `rols` (`ID`) ON DELETE RESTRICT ON UPDATE RESTRICT;

--
-- Filtros para la tabla `intra_sif_action_journal`
--
ALTER TABLE `intra_sif_action_journal`
  ADD CONSTRAINT `fk_intra_sif_action_user` FOREIGN KEY (`USUARI_ID`) REFERENCES `usuaris` (`ID`) ON DELETE RESTRICT ON UPDATE RESTRICT;

--
-- Filtros para la tabla `intra_user_role`
--
ALTER TABLE `intra_user_role`
  ADD CONSTRAINT `fk_intra_user_role_role` FOREIGN KEY (`ROL_ID`) REFERENCES `rols` (`ID`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_intra_user_role_user` FOREIGN KEY (`USUARI_ID`) REFERENCES `usuaris` (`ID`) ON DELETE RESTRICT ON UPDATE RESTRICT;

--
-- Filtros para la tabla `notificacions_usuaris`
--
ALTER TABLE `notificacions_usuaris`
  ADD CONSTRAINT `fk_intra_notif_recipient_notification` FOREIGN KEY (`NOTIFICACIO_ID`) REFERENCES `notificacions` (`ID`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_intra_notif_recipient_user` FOREIGN KEY (`USUARI_ID`) REFERENCES `usuaris` (`ID`) ON DELETE RESTRICT ON UPDATE RESTRICT;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
