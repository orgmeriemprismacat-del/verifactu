-- PrisMa: instal·lació inicial EXCLUSIVA de `intra_dev` (BASE BUIDA).
-- Origen: esquema de producció `intranet_prisma` exportat de phpMyAdmin el 2026-10-10 (només estructura).
-- SHA-256 del fitxer original: 6aebb407e5fd5e9a991f14c35423ed7086ae0958e995e9e0fc03cc5bf21e7ecc
-- No conté dades, usuaris de producció, INSERT, DROP ni esborrats.
-- Reprodueix fidelment el model legacy (MyISAM i charsets). NO modernitza ni crea estructures SIF.
-- STOP si `intra_dev` no existeix o ja conté taules. Comprovar amb phpMyAdmin abans.
-- Aquest USE fix impedeix executar la instal·lació accidentalment en `intranet_prisma`.
USE `intra_dev`;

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
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `apartats_`
--

CREATE TABLE `apartats_` (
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
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `calendari_moduls`
--

CREATE TABLE `calendari_moduls` (
  `id` int NOT NULL,
  `ID_CURS` varchar(15) CHARACTER SET latin1 COLLATE latin1_spanish_ci NOT NULL,
  `M2` date NOT NULL,
  `M3` date NOT NULL,
  `M4` date DEFAULT NULL,
  `M5` date DEFAULT NULL,
  `M6` date DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `codis_errors_intranet`
--

CREATE TABLE `codis_errors_intranet` (
  `ID` int NOT NULL,
  `CODI` varchar(5) CHARACTER SET latin1 COLLATE latin1_spanish_ci NOT NULL,
  `NOM_ERROR` text CHARACTER SET latin1 COLLATE latin1_spanish_ci NOT NULL,
  `ORIGEN_ERROR` varchar(50) CHARACTER SET latin1 COLLATE latin1_spanish_ci NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1 COLLATE=latin1_spanish_ci;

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
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `entitats_resp`
--

CREATE TABLE `entitats_resp` (
  `ID` int NOT NULL,
  `ID_RESP` int NOT NULL,
  `NOM` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `COGNOMS` varchar(150) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `CORREU` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `DATAI` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `DATAF` datetime DEFAULT NULL,
  `ANTIBUG` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `model_calendaris`
--

CREATE TABLE `model_calendaris` (
  `id` int NOT NULL,
  `curs` varchar(15) CHARACTER SET latin1 COLLATE latin1_spanish_ci NOT NULL,
  `contingut` text CHARACTER SET latin1 COLLATE latin1_spanish_ci NOT NULL,
  `dilluns` int NOT NULL,
  `dimarts` int NOT NULL,
  `dimecres` int NOT NULL,
  `tasca` int NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1 COLLATE=latin1_spanish_ci;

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
  `ANTIBUG` int NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `params`
--

CREATE TABLE `params` (
  `ID` int NOT NULL,
  `PARAM` varchar(50) CHARACTER SET latin1 COLLATE latin1_spanish_ci NOT NULL,
  `TIPUS` varchar(50) CHARACTER SET latin1 COLLATE latin1_spanish_ci DEFAULT NULL,
  `VALOR` text CHARACTER SET latin1 COLLATE latin1_spanish_ci NOT NULL,
  `DATAI` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'inclòs',
  `DATAF` timestamp NULL DEFAULT NULL COMMENT 'inclòs'
) ENGINE=MyISAM DEFAULT CHARSET=latin1 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `pendents`
--

CREATE TABLE `pendents` (
  `ID` int NOT NULL,
  `TIPUS` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL COMMENT '01 - MRKT\r\n02 - INTRANET\r\n03 - WEB\r\n04 - XS\r\n05 - MAILING\r\n06 - TASTETS\r\n07 - INTRANET TUTOR\r\n08 - INTRANET ALUMNE\r\n09 - CURSOS\r\n10 - DEVELOPER (ÉS PER EL CALENDARI)',
  `QUI` varchar(100) CHARACTER SET latin1 COLLATE latin1_spanish_ci DEFAULT 'meriem_developer',
  `TITOL` varchar(300) CHARACTER SET latin1 COLLATE latin1_spanish_ci NOT NULL,
  `DESCRIPCIO` text CHARACTER SET latin1 COLLATE latin1_spanish_ci,
  `URL` varchar(300) DEFAULT NULL,
  `PRIORITAT` int NOT NULL DEFAULT '5' COMMENT '0 - NO DETERMINADA\r\n1 - MOLT URGENT\r\n2 - A CURT TERMINI\r\n3 - A MIG TERMINI\r\n4 - QUAN ES PUGUI\r\n',
  `MOTIU_PRIO` text CHARACTER SET latin1 COLLATE latin1_spanish_ci,
  `DATE_ESTIMATE` date DEFAULT NULL COMMENT 'NULL NO ES POT ESTIMAR',
  `DOIT` tinyint(1) NOT NULL DEFAULT '0',
  `DATA_REALITZADA` datetime DEFAULT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `rols`
--

CREATE TABLE `rols` (
  `ID` int NOT NULL,
  `ROL` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `xarxes_dates`
--

CREATE TABLE `xarxes_dates` (
  `ID` int NOT NULL,
  `NOM` varchar(300) CHARACTER SET latin1 COLLATE latin1_general_ci DEFAULT NULL,
  `TIPUS` varchar(100) CHARACTER SET latin1 COLLATE latin1_general_ci NOT NULL COMMENT '#INICI -> INICI DE CURSOS\r\n#EDICIÓ -> EDICIÓ DE CURSOS\r\n#DIA -> DIA INTERNACIONAL',
  `DATA` date DEFAULT NULL,
  `TEXT_PUBLICACIO` text CHARACTER SET latin1 COLLATE latin1_general_ci NOT NULL,
  `ID_POST_PUBLICAT` int NOT NULL DEFAULT '0'
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `apartats`
--
ALTER TABLE `apartats`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `apartats_`
--
ALTER TABLE `apartats_`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `calendari_moduls`
--
ALTER TABLE `calendari_moduls`
  ADD PRIMARY KEY (`id`);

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
-- Indices de la tabla `model_calendaris`
--
ALTER TABLE `model_calendaris`
  ADD PRIMARY KEY (`id`);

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
-- AUTO_INCREMENT de la tabla `apartats_`
--
ALTER TABLE `apartats_`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `calendari_moduls`
--
ALTER TABLE `calendari_moduls`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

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
-- AUTO_INCREMENT de la tabla `model_calendaris`
--
ALTER TABLE `model_calendaris`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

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
