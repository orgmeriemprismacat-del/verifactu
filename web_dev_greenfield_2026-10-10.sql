-- ===================== GREENFIELD — WEB web_dev =====================
-- No és el bootstrap legacy. Opció MODERNA PER BD BUIDA: no executar tots dos.
-- PAY/SIF continua propietari de factures, cobraments i VeriFactu.
-- No utilitzar a gestio ni a cap servidor de producció.
-- PrisMa: instal·lació inicial EXCLUSIVA de `web_dev` (BASE BUIDA).
-- Origen de columnes i noms: `gestio` (només estructura, 2026-10-10).
-- SHA-256 del fitxer original: f336dcebe851b21bfffc910d17ab73077c7362f21786e7d126674ab072c13eae
-- No conté dades, usuaris de producció, INSERT, DROP ni esborrats.
-- GREENFIELD: InnoDB + utf8mb4 + tipus monetaris exactes + índexs + bridge SIF.
-- STOP si la BD ja conté taules: aquest fitxer és exclusiu per a esquema buit.
-- Aquest USE fix impedeix executar la instal·lació accidentalment en `gestio`.
USE `web_dev`;

-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Servidor: localhost
-- Tiempo de generación: 10-10-2026 a las 21:51:28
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
-- Esquema d’origen: `gestio`; destí d’aquest script: `web_dev`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `acredit_cdd`
--

CREATE TABLE `acredit_cdd` (
  `ID` int NOT NULL,
  `ID_CDD` int NOT NULL,
  `NOM_CURT` varchar(2) COLLATE utf8mb4_unicode_ci NOT NULL,
  `COMENTARI` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `amigable`
--

CREATE TABLE `amigable` (
  `ID` int NOT NULL,
  `NAME` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `TITLE` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `URL` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `TARGET` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '_self',
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `aobservacions`
--

CREATE TABLE `aobservacions` (
  `id` int NOT NULL,
  `dni` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `observacio` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `data` date NOT NULL,
  `qui` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `VISIBLE` tinyint(1) NOT NULL DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `articles`
--

CREATE TABLE `articles` (
  `ID` int NOT NULL,
  `TITOL` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `AUTOR` varchar(75) COLLATE utf8mb4_unicode_ci NOT NULL,
  `URL_IMG` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `URL_ARTICLE` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ALT` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `TITLE_URL` varchar(90) COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `aula`
--

CREATE TABLE `aula` (
  `ID` int NOT NULL,
  `ID_AULA` int NOT NULL,
  `AULA` varchar(1) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ID_CUHO` int NOT NULL DEFAULT '17',
  `CONFIRMAT` int NOT NULL DEFAULT '0',
  `DATA_REVISIO` date DEFAULT NULL,
  `DATA_INFORME` date DEFAULT NULL,
  `DATA_CANVI_FORUM` date DEFAULT NULL COMMENT 'Data de canvi de forum preguntes a debat simple',
  `DATA_BLOQUEIG` date DEFAULT NULL,
  `GTAF_AULA` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'gtaf per aula',
  `DATA_RES` date DEFAULT NULL,
  `DATA_VALORACIO_AULA` date DEFAULT NULL COMMENT 'data de valoració del gtaf per aula',
  `OBS` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `AVISAR_TUTOR` int NOT NULL DEFAULT '0',
  `ID_MOODLE` int DEFAULT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `bestretes`
--

CREATE TABLE `bestretes` (
  `ID` int NOT NULL,
  `CURS` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `AUTOR` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DESCRIPCIO` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'TOT',
  `QUANTITAT` decimal(10,2) DEFAULT '0.00',
  `DATA_PAG` datetime DEFAULT NULL,
  `PAGAT` decimal(10,2) DEFAULT '0.00'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `calendaris`
--

CREATE TABLE `calendaris` (
  `id` int NOT NULL,
  `codi` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `text` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `data` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `calendari_moduls`
--

CREATE TABLE `calendari_moduls` (
  `id` int NOT NULL,
  `ID_CURS` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `M2` date NOT NULL,
  `M3` date NOT NULL,
  `M4` date DEFAULT NULL,
  `M5` date DEFAULT NULL,
  `M6` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `canonica`
--

CREATE TABLE `canonica` (
  `ID` int NOT NULL,
  `LINK` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'https://www.prisma.cat'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `cobraments`
--

CREATE TABLE `cobraments` (
  `ID` int NOT NULL,
  `DNI_TUTOR` varchar(9) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ROL` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `ANY` int NOT NULL,
  `CURS` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL,
  `MES` varchar(2) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DATES` varchar(70) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ALUMNES` int NOT NULL,
  `IMPORT` decimal(10,2) NOT NULL,
  `IRPF` decimal(10,2) NOT NULL,
  `APAGAR` decimal(10,2) NOT NULL,
  `GESTIONAT` date DEFAULT NULL,
  `PAGAT` date DEFAULT NULL,
  `BESTRETA` int NOT NULL DEFAULT '0',
  `APAGAR_REAL` decimal(10,2) NOT NULL DEFAULT '0.00',
  `OBSERVACIONS` text COLLATE utf8mb4_unicode_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `codis_errors_web`
--

CREATE TABLE `codis_errors_web` (
  `ID` int NOT NULL,
  `CODI` varchar(5) COLLATE utf8mb4_unicode_ci NOT NULL,
  `NOM_ERROR` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `ORIGEN_ERROR` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `collaboradors`
--

CREATE TABLE `collaboradors` (
  `ID` int NOT NULL,
  `DNI` varchar(9) COLLATE utf8mb4_unicode_ci NOT NULL,
  `NOM` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `COGNOMS` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `MAIL_PRISMA` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `MAIL_PERSONAL` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `TLF_MBL` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `TLF_FIX` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ADRECA` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `CP` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `POBLACIO` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `DESCRIPCIO` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `CURRICULUM` text COLLATE utf8mb4_unicode_ci,
  `TITULACIO` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ID_IMG_LARGE` int DEFAULT NULL,
  `ID_IMG_SMALL` int DEFAULT NULL,
  `IBAN` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '0',
  `ESTAT` varchar(1) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'B',
  `OBS_COBRAMENT` text COLLATE utf8mb4_unicode_ci,
  `OBSERVACIONS` text COLLATE utf8mb4_unicode_ci,
  `ID_URL` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `contacte`
--

CREATE TABLE `contacte` (
  `ID` int NOT NULL,
  `ADRECA` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CP` varchar(8) COLLATE utf8mb4_unicode_ci NOT NULL,
  `POBLE` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `FIX` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL,
  `MBL` varchar(11) COLLATE utf8mb4_unicode_ci NOT NULL,
  `EMAIL` varchar(25) COLLATE utf8mb4_unicode_ci NOT NULL,
  `HORARI` varchar(75) COLLATE utf8mb4_unicode_ci NOT NULL,
  `HESTIU` varchar(350) COLLATE utf8mb4_unicode_ci NOT NULL,
  `MAPA` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `ESTAT` tinyint(1) NOT NULL DEFAULT '0',
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `contingut`
--

CREATE TABLE `contingut` (
  `ID` int NOT NULL,
  `CONTINGUT` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `curs`
--

CREATE TABLE `curs` (
  `ID_CURS` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ANY` int NOT NULL,
  `MES` varchar(2) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CURS` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ID_AULA` int DEFAULT NULL,
  `NOM_CURS` varchar(135) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DATAI` date DEFAULT NULL,
  `DATAF` date DEFAULT NULL,
  `DATA_QUAL` date DEFAULT NULL COMMENT 'Data de quaificacions enviat?',
  `HORES` int DEFAULT NULL,
  `ID_PREU` int NOT NULL,
  `CURS_ESCOLAR` varchar(9) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `GTAF` varchar(12) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `FISS` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `CDD` int NOT NULL DEFAULT '0' COMMENT 'Correspon al ID_CDD de la taula acredit-cdd. Si és 0, vol dir que no té CDD. Si és 1, té acreditació sense nivell. Si és > 1, té acreditació amb un nivell determinat',
  `DATA_RESOL` date DEFAULT NULL,
  `DATA_BLOQUEIG` date DEFAULT NULL,
  `DATA_VALORACIO` date DEFAULT NULL,
  `DATA_VALORACIO_FISS` date DEFAULT NULL,
  `ESTAT` varchar(1) COLLATE utf8mb4_unicode_ci DEFAULT '1' COMMENT '0=Anul·lat; 1=Actiu; T=Tancat; P=Pendent; I=Intensiu',
  `PUBLIC` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1: indica que s''ha de veure a la web, altrament, 0',
  `OBSERVACIONS` text COLLATE utf8mb4_unicode_ci,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `cursives`
--

CREATE TABLE `cursives` (
  `ID` int NOT NULL,
  `PARAULA` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci COMMENT='Paraules en cursiva';

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `cursos`
--

CREATE TABLE `cursos` (
  `id_Curs` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ANY` int NOT NULL,
  `MES` varchar(2) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CURS` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `AULA` varchar(1) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'A',
  `NOM CURS` varchar(135) COLLATE utf8mb4_unicode_ci NOT NULL,
  `OBERT AULES` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `DATA INICI` date DEFAULT NULL,
  `Data_llarga_Inici` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `DATA FIN` date DEFAULT NULL,
  `Data_llarga_Fin` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `data_qualificacions` date DEFAULT NULL,
  `HORES` int DEFAULT NULL,
  `PREU` decimal(18,2) DEFAULT '0.00',
  `ID_PREU` int NOT NULL,
  `curs_escolar` varchar(9) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Codi GTAF` varchar(12) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `FISS` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Data Resol` date DEFAULT NULL,
  `Data_llarga_Resol` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `data_bloqueig` date DEFAULT NULL,
  `data_informe` date DEFAULT NULL,
  `data_revisio` date DEFAULT NULL,
  `data_valoracio` date DEFAULT NULL,
  `data_valoracio_fiss` date DEFAULT NULL,
  `DATA_CANVI_FORUM` date DEFAULT NULL COMMENT 'Data de canvi de forum preguntes a debat simple',
  `codi_udg` varchar(12) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `avisar_tutor` int NOT NULL DEFAULT '0',
  `DNI_TUTOR` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT '1',
  `id_cuho` int DEFAULT '17',
  `confirmat` int NOT NULL DEFAULT '0',
  `pagat` varchar(1) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'N',
  `antibug` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `OBSERVACIONS` text COLLATE utf8mb4_unicode_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `dates_cobraments`
--

CREATE TABLE `dates_cobraments` (
  `ID` int NOT NULL,
  `HORES` int DEFAULT NULL,
  `1T` date DEFAULT NULL COMMENT '1T ANY2',
  `2T` date DEFAULT NULL COMMENT '2T ANY2',
  `3T` date DEFAULT NULL COMMENT '3T ANY1',
  `4T` date DEFAULT NULL COMMENT '4T ANY1',
  `curs_escolar` varchar(9) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'ANY1/ANY2'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `descomptes`
--

CREATE TABLE `descomptes` (
  `ID` int NOT NULL,
  `ID_PREU` int NOT NULL,
  `TIPUS` int NOT NULL COMMENT '1-10 reservats. Del 11-99 promocions',
  `DESCRIPCIO` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `MSG_INSC` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `MSG_INSC_MODAL` varchar(270) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `FINS_AL` text COLLATE utf8mb4_unicode_ci,
  `MES` varchar(4) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Si es totes les edicions TOTS i si és una edició doncs el MES',
  `CURS` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'El codi del curs, TOTS o el nombre d''hores.',
  `PERCENTATGE` int NOT NULL COMMENT 'Percentatge que s''hagi de fer als cursos amb descompte',
  `PREU` decimal(10,2) NOT NULL,
  `ORDRE` int NOT NULL,
  `DATAI` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Data inclosa',
  `DATAF` timestamp NULL DEFAULT NULL COMMENT 'Data inclosa'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `descomptes_grup`
--

CREATE TABLE `descomptes_grup` (
  `ID` int NOT NULL,
  `ID_PREU` int NOT NULL,
  `NUM_ALUMN_MIN` int NOT NULL DEFAULT '0',
  `NUM_ALUMN_MAX` int DEFAULT '0',
  `MES` varchar(4) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Si es totes les edicions TOTS i si és una edició doncs el MES',
  `CURS` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'El codi del curs, TOTS o el nombre d''hores.',
  `PREU` decimal(10,2) NOT NULL,
  `ORDRE` int NOT NULL,
  `DATAI` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Data inclosa',
  `DATAF` timestamp NULL DEFAULT NULL COMMENT 'Data inclosa'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `estat`
--

CREATE TABLE `estat` (
  `ID` int NOT NULL,
  `DNI` varchar(9) COLLATE utf8mb4_unicode_ci NOT NULL,
  `SITUACIO` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DATA` date NOT NULL,
  `observacions` varchar(254) COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `events`
--

CREATE TABLE `events` (
  `ID` int NOT NULL,
  `DATA` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'El dia de l''esdeveniment',
  `DESCR` varchar(155) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Descripció de l''esdeveniment',
  `DATAF` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'L''últim dia en què apareixerà a la web',
  `ESTAT` tinyint NOT NULL DEFAULT '1',
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `facts_rels`
--

CREATE TABLE `facts_rels` (
  `ID` int NOT NULL,
  `FACTURA_RELACIONADA` int NOT NULL,
  `TIPUS` varchar(1) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT 'A',
  `ANY` int NOT NULL,
  `ORDRE` int NOT NULL,
  `ENTITAT` varchar(5) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Asso',
  `FORMA_PAGAMENT` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `OBS` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `ESTAT` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'no_generada' COMMENT 'no_generada ->  quan la factura no ha estat generada\r\ngenerada -> quan ha estat generada pero no amb verifactu\r\nverifactu -> generada amb verifactu',
  `E_FACT` tinyint(1) NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `factures`
--

CREATE TABLE `factures` (
  `id` int NOT NULL,
  `factura_relacionada` int DEFAULT NULL,
  `tipus` varchar(1) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'A',
  `any` int NOT NULL,
  `ordre` int DEFAULT NULL,
  `num` varchar(12) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `data` datetime DEFAULT NULL,
  `data_pagament` datetime DEFAULT NULL,
  `num_comanda` int DEFAULT NULL,
  `generada` date DEFAULT NULL,
  `rao` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cif` varchar(9) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `adreca` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cp` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `poblacio` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `concepte1` longtext COLLATE utf8mb4_unicode_ci,
  `concepte2` longtext COLLATE utf8mb4_unicode_ci,
  `import` decimal(12,2) DEFAULT NULL,
  `entitat` varchar(5) COLLATE utf8mb4_unicode_ci NOT NULL,
  `forma_pagament` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `curs` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `hores` int NOT NULL,
  `observacions` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `E_FACT` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'Si és 1, es tracta d''una factura electrònica'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `faq`
--

CREATE TABLE `faq` (
  `ID` int NOT NULL,
  `TIPUS` int NOT NULL COMMENT 'TIPUS 1 (GENERAL), TIPUS 3 (PERFILS) TIPUS 4 (CDD) TIPUS 5 (SUBVENCIONATS) TIPUS 6 (SORTEJOS)',
  `APARTAT` int DEFAULT '0',
  `CURS` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'TOTS',
  `PREGUNTA` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `RESPOSTA` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `ORDRE` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `festius_dates`
--

CREATE TABLE `festius_dates` (
  `id` int NOT NULL,
  `data` date NOT NULL,
  `text` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `DATAI` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `DATAF` timestamp NULL DEFAULT NULL,
  `ID_FESTIU` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `festius_text`
--

CREATE TABLE `festius_text` (
  `ID` int NOT NULL,
  `ATENCIO` text COLLATE utf8mb4_unicode_ci,
  `AGENDA` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `filtres`
--

CREATE TABLE `filtres` (
  `ID` int NOT NULL,
  `ID_INFO` int NOT NULL,
  `TIPUS` tinyint NOT NULL DEFAULT '1' COMMENT '1 (CURS), 2 (PACK)',
  `ID_TEMA` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ID_NIVELL` varchar(8) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ID_KEY` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ID_REL` varchar(35) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ID_PACK_REL` varchar(35) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Packs que apareixen a l''apartat de "Packs que et poden interessar"',
  `DATAI` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `DATAF` timestamp NULL DEFAULT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `gtafs_subv`
--

CREATE TABLE `gtafs_subv` (
  `ID` int NOT NULL,
  `ANY` int NOT NULL,
  `MES` varchar(2) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CURS` varchar(9) COLLATE utf8mb4_unicode_ci NOT NULL,
  `AULA` char(1) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'A',
  `GTAF` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `head`
--

CREATE TABLE `head` (
  `ID` int NOT NULL,
  `ID_OG` int DEFAULT NULL,
  `ID_TWITTER` int DEFAULT NULL,
  `ID_META` int DEFAULT NULL,
  `ID_URL` int NOT NULL,
  `ID_CANONICA` int DEFAULT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `honoraris`
--

CREATE TABLE `honoraris` (
  `ID` int NOT NULL,
  `DNI_TUTOR` varchar(9) COLLATE utf8mb4_unicode_ci NOT NULL,
  `PREU_ALUMNE` decimal(10,2) NOT NULL,
  `IRPF` int NOT NULL DEFAULT '-1',
  `CURS` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL,
  `PERFIL` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `MINIM_ALUMNES` int NOT NULL DEFAULT '0' COMMENT 'Nombre mínim alumnes per fer-lo',
  `MINIM_COBRAR` int NOT NULL DEFAULT '0' COMMENT 'Nombre mínim d''alumnes a cobrar pels tutors',
  `ORDRE_CURS` int DEFAULT NULL COMMENT 'Ordre dels cursos per un tutor',
  `ORDRE_TUTOR` int DEFAULT NULL COMMENT '	Ordre dels tutors per un curs',
  `ESTAT` varchar(1) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DBAIXA` varchar(7) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `OBSERVACIONS` text COLLATE utf8mb4_unicode_ci,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `imatges`
--

CREATE TABLE `imatges` (
  `ID` int NOT NULL,
  `ALT` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `URL` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `VERSIO` varchar(4) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '1.0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `informacio`
--

CREATE TABLE `informacio` (
  `ID` int NOT NULL,
  `CODI_CURS` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `TIPUS_CURS` char(1) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'N' COMMENT 'El tipus de curs. "N" si és un curs normal, "S" si és un curs subvencionat, "R" si és un Repte, "C" si el curs és un centre, "X" si no es fa servir',
  `SINCRON` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1 SI ES SINCRON, 0 SI ES ASINCRON, 2 SI ES MIXIT',
  `TITOL` varchar(135) COLLATE utf8mb4_unicode_ci NOT NULL,
  `SHORT_DESC` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `PRESENTACIO` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `AUTORIA` text COLLATE utf8mb4_unicode_ci,
  `DESTINATARIS` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `OBJECTIUS` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `PROGRAMA` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `VALORACIONS` text COLLATE utf8mb4_unicode_ci,
  `ESTAT` tinyint(1) NOT NULL DEFAULT '0',
  `ID_VIDEO` int DEFAULT NULL,
  `ID_ARTICLE` int DEFAULT NULL,
  `ID_IMG_LARGE` int DEFAULT NULL,
  `ID_IMG_SMALL` int DEFAULT NULL,
  `ID_IMG_PERFIL` int DEFAULT NULL,
  `ID_AMIGABLE` int DEFAULT NULL,
  `DERIVA` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'El codi del curs del qual prové.',
  `CURS_ORIG` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '	Només s''omple en el cas dels reptes. Es posa el curs original del repte',
  `ID_PERFILS_PENDENT` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Ens indica els ID dels perfils que cal posar com a pendent en el bloc del curs a la web separats per |. Si seguim tenint els mateixos perfils que l''any passat no cal fer res, però si deixem de tenir acreditacions de perfil, cal eliminar-los',
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `informe_tutor`
--

CREATE TABLE `informe_tutor` (
  `id` int NOT NULL,
  `codic` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `guardat` date DEFAULT NULL,
  `finalitzat` date DEFAULT NULL,
  `radios` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `expectatives` text COLLATE utf8mb4_unicode_ci,
  `mes_debat` text COLLATE utf8mb4_unicode_ci,
  `menys_debat` text COLLATE utf8mb4_unicode_ci,
  `observacions` text COLLATE utf8mb4_unicode_ci,
  `dubtes` text COLLATE utf8mb4_unicode_ci,
  `incidencies` text COLLATE utf8mb4_unicode_ci,
  `enquesta` text COLLATE utf8mb4_unicode_ci,
  `valoracions` text COLLATE utf8mb4_unicode_ci,
  `millores` text COLLATE utf8mb4_unicode_ci,
  `comentaris` text COLLATE utf8mb4_unicode_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `info_pack`
--

CREATE TABLE `info_pack` (
  `ID` int NOT NULL,
  `ID_PACK` int NOT NULL,
  `CODI` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `TITOL` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `SHORT_DESC` text COLLATE utf8mb4_unicode_ci,
  `PRESENTACIO` text COLLATE utf8mb4_unicode_ci,
  `AUTORIA` text COLLATE utf8mb4_unicode_ci,
  `DESTINATARIS` text COLLATE utf8mb4_unicode_ci,
  `PROGRAMA_MIN` text COLLATE utf8mb4_unicode_ci,
  `VALORACIONS` text COLLATE utf8mb4_unicode_ci,
  `ESTAT` tinyint NOT NULL DEFAULT '1',
  `ID_PREU` int DEFAULT NULL,
  `ETIQ_DESC` varchar(29) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `IDS_VIDEO` varchar(11) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `IDS_ARTICLE` int DEFAULT NULL,
  `ID_IMG_LARGE` int DEFAULT NULL,
  `ID_IMG_LARGE_MOB` int DEFAULT NULL,
  `ID_IMG_SMALL` int DEFAULT NULL,
  `ID_URL` int DEFAULT NULL,
  `DATA_CREATE` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ETIQ_EDICIO` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Si ens interessa remarcar l''edició amb una etiqueta',
  `ETIQ_PERFIL` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Hores de perfil reconegudes _ ID_PERFIL del perfil que reconeig separats per | si acredita + d''un perfil',
  `ETIQ_CDD` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `info_taller`
--

CREATE TABLE `info_taller` (
  `ID` int NOT NULL,
  `CODI_CURS` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ANY` int NOT NULL,
  `MES` varchar(2) COLLATE utf8mb4_unicode_ci NOT NULL,
  `HORES` smallint NOT NULL,
  `ID_PREU` smallint NOT NULL,
  `DATAI` date NOT NULL,
  `CIUTAT` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `LLOC` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `COM_ARRIBAR` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `FRACC` tinyint(1) NOT NULL DEFAULT '1',
  `ESTAT` tinyint NOT NULL DEFAULT '1',
  `ANTIBUG` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `LLOC2` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `inscripcions`
--

CREATE TABLE `inscripcions` (
  `ID` int NOT NULL,
  `ANY` int NOT NULL,
  `MES` varchar(2) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CURS` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `GENERAT` int NOT NULL DEFAULT '0',
  `CERTIFICAT` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `OBS CERT` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Grup` varchar(1) COLLATE utf8mb4_unicode_ci DEFAULT 'A',
  `DATA_INSC` datetime NOT NULL,
  `NOM` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `COGNOMS` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CORREU` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DNI` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ADRECA` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Codi_Postal` varchar(8) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Poblacio` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `PERFIL` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `Titulacio` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `TELEFON` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `A_PAGAR` decimal(10,2) NOT NULL,
  `FRACCIO` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `PAGAMENT` decimal(10,2) DEFAULT '0.00',
  `DATA PAG` datetime DEFAULT NULL,
  `IDPAG` int NOT NULL DEFAULT '0',
  `FACTURA_RELACIONADA` int DEFAULT NULL,
  `ENTITAT` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `INSC CURS` varchar(1) COLLATE utf8mb4_unicode_ci DEFAULT '0',
  `INSC_MAILING` varchar(1) COLLATE utf8mb4_unicode_ci DEFAULT '0',
  `TIPUS_INSC` varchar(1) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'I',
  `TIPUS_DESC` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'El tipus de descompte que té (segon el tipus que li hem posat a la taula de descomptes)',
  `VALID_DESC` tinyint(1) NOT NULL DEFAULT '1' COMMENT 'Si el descompte està validat (utilitzat si el camp TIPUS_DESC és 4, 5, 6 o 7). 0 (NO VALIDAT), 1 (VALIDAT I VÀLID), 2 (VALIDAT I NO VÀLID)',
  `OBSERVACIONS` longtext COLLATE utf8mb4_unicode_ci,
  `COMENTARIS` longtext COLLATE utf8mb4_unicode_ci,
  `PERENNE` varchar(1) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'X',
  `reclamat` text COLLATE utf8mb4_unicode_ci,
  `data_reclamacio` datetime DEFAULT NULL,
  `pag_observacions` longtext COLLATE utf8mb4_unicode_ci,
  `forma_pagament` text COLLATE utf8mb4_unicode_ci,
  `enviat_correu_confirmacio` int NOT NULL DEFAULT '0',
  `correu_pendent_inici` varchar(1) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '0',
  `correu_pendent_inici_gen` int NOT NULL DEFAULT '0',
  `correu_curs_superat` int NOT NULL DEFAULT '0',
  `DATA_BAIXA` datetime DEFAULT NULL,
  `MOTIU_BAIXA` longtext COLLATE utf8mb4_unicode_ci,
  `QUI_BAIXA` text COLLATE utf8mb4_unicode_ci,
  `FRACCIONAT` tinyint(1) DEFAULT '0',
  `usuari` int NOT NULL,
  `antibug` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `correu_info_certificat` int NOT NULL DEFAULT '0',
  `CONEGUT` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `inscripcions_reptes`
--

CREATE TABLE `inscripcions_reptes` (
  `ID` int NOT NULL,
  `CURS` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DATA_INSC` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `NOM` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `COGNOMS` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CORREU` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DNI` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `POBLACIO` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `INSC_CURS` varchar(1) COLLATE utf8mb4_unicode_ci DEFAULT '0',
  `OBSERVACIONS` longtext COLLATE utf8mb4_unicode_ci,
  `COMENTARIS` longtext COLLATE utf8mb4_unicode_ci,
  `CONEGUT` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `USUARI_MDL` int NOT NULL,
  `ORIGINAL` varchar(6) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `intranet`
--

CREATE TABLE `intranet` (
  `id` int NOT NULL,
  `Nom` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `usuari` int NOT NULL,
  `contrasenya` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rol` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `descripcio` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user` varchar(15) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `altres` text COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `jornades`
--

CREATE TABLE `jornades` (
  `ID` int NOT NULL,
  `CODI_CURS` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ANY` int NOT NULL,
  `MES` varchar(2) COLLATE utf8mb4_unicode_ci NOT NULL,
  `TITOL` varchar(135) COLLATE utf8mb4_unicode_ci NOT NULL,
  `SUBTITOL` varchar(135) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `HORES` smallint NOT NULL,
  `ID_PREU` smallint NOT NULL,
  `DATAI` date NOT NULL,
  `DATAF` date NOT NULL,
  `TEXT_DATA` varchar(70) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Si la jornada és mès d''un dia, posar el text de les dates aquí',
  `CIUTAT` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `PRESENTACIO` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `DESTINATARIS` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `OBJECTIUS` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `PROGRAMA` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `NOM_PONENT` varchar(35) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `PONENTS` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `LLOC` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `COM_ARRIBAR` text COLLATE utf8mb4_unicode_ci,
  `DESCOMPTE_TEMPS` date DEFAULT NULL COMMENT 'Canvi de preu a partir d''aquesta data',
  `FRAC` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1 si es permet fraccionar',
  `ID_IMG_LARGE` int NOT NULL,
  `ID_IMG_SMALL` int NOT NULL,
  `ID_VIDEO` int DEFAULT NULL,
  `ID_AMIGABLE` int NOT NULL,
  `ESTAT` tinyint NOT NULL DEFAULT '0',
  `EXCLUSIVA` varchar(5) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '0',
  `TEXT_EXCLUSIVA` text COLLATE utf8mb4_unicode_ci,
  `DATA_QUAL` tinyint(1) DEFAULT NULL,
  `CURS_ESCOLAR` varchar(9) COLLATE utf8mb4_unicode_ci NOT NULL,
  `GTAF` varchar(12) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `FISS` varchar(3) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `DATA_RESOL` date DEFAULT NULL,
  `DATA_BLOQUEIG` date DEFAULT NULL,
  `DATA_VALORACIO` text COLLATE utf8mb4_unicode_ci,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `keywords`
--

CREATE TABLE `keywords` (
  `ID` int NOT NULL,
  `ID_KEY` int NOT NULL,
  `NOM` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DATAI` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `DATAF` timestamp NULL DEFAULT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `mailing`
--

CREATE TABLE `mailing` (
  `id` int NOT NULL,
  `nom` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mail` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `usuari` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `mailing_centres`
--

CREATE TABLE `mailing_centres` (
  `id` int NOT NULL,
  `mail` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `mailing_trobades`
--

CREATE TABLE `mailing_trobades` (
  `ID` int NOT NULL,
  `ID_TROBADA` int NOT NULL,
  `EMAIL` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ENVIAT` datetime DEFAULT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `mesos`
--

CREATE TABLE `mesos` (
  `id` int NOT NULL,
  `nom` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `num` varchar(2) COLLATE utf8mb4_unicode_ci NOT NULL,
  `minusc` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `meta`
--

CREATE TABLE `meta` (
  `ID` int NOT NULL,
  `TITLE` varchar(135) COLLATE utf8mb4_unicode_ci NOT NULL,
  `AUTHOR` varchar(25) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DESCRIPCIO` varchar(155) COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `model_calendaris`
--

CREATE TABLE `model_calendaris` (
  `id` int NOT NULL,
  `curs` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contingut` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `dilluns` int NOT NULL,
  `dimarts` int NOT NULL,
  `dimecres` int NOT NULL,
  `tasca` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `nivells`
--

CREATE TABLE `nivells` (
  `ID` int NOT NULL,
  `ID_NIVELL` int NOT NULL,
  `NOM` varchar(25) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ORDRE` int NOT NULL,
  `NOM_INFO` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `og`
--

CREATE TABLE `og` (
  `ID` int NOT NULL,
  `TITLE` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `SITE_NAME` varchar(25) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DESCRIPTION` varchar(155) COLLATE utf8mb4_unicode_ci NOT NULL,
  `LOCALE` varchar(5) COLLATE utf8mb4_unicode_ci NOT NULL,
  `TYPE` varchar(11) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ID_URL` int NOT NULL,
  `ID_IMG` int NOT NULL,
  `VIDEO` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `packs`
--

CREATE TABLE `packs` (
  `ID` int NOT NULL,
  `ID_PACK` int NOT NULL,
  `ID_CURS` varchar(15) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ESTAT` tinyint NOT NULL DEFAULT '0',
  `PUBLIC` tinyint NOT NULL DEFAULT '1',
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `pagina`
--

CREATE TABLE `pagina` (
  `ID` int NOT NULL,
  `ID_CONTINGUT` int DEFAULT NULL,
  `ESTAT` tinyint(1) NOT NULL DEFAULT '0',
  `MODIFICAT` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ID_URL` int DEFAULT NULL,
  `ID_IMG` int DEFAULT NULL,
  `TITOL` varchar(70) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `params`
--

CREATE TABLE `params` (
  `ID` int NOT NULL,
  `TIPUS` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `VALOR` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `DATAI` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'inclòs',
  `DATAF` timestamp NULL DEFAULT NULL COMMENT 'inclòs',
  `COMENTARIS` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `perfils`
--

CREATE TABLE `perfils` (
  `id` int NOT NULL,
  `codi` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `hores` int NOT NULL,
  `codi_gtaf` varchar(11) COLLATE utf8mb4_unicode_ci NOT NULL,
  `curs_escolar` varchar(9) COLLATE utf8mb4_unicode_ci NOT NULL,
  `perfil` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ID_PERFIL` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `perfils_list`
--

CREATE TABLE `perfils_list` (
  `ID` int NOT NULL,
  `NOM` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `NDEPT` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `NCURT` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `NHORES` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `personal`
--

CREATE TABLE `personal` (
  `ID` int NOT NULL,
  `DNI` varchar(9) COLLATE utf8mb4_unicode_ci NOT NULL,
  `NOM` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `COGNOMS` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `MAIL_PRISMA` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `MAIL_PERSONAL` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `TLF_MBL` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `TLF_FIX` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ADRECA` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `CP` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `POBLACIO` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `DESCRIPCIO` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `CURRICULUM` text COLLATE utf8mb4_unicode_ci,
  `TITULACIO` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ID_IMG_LARGE` int DEFAULT NULL,
  `ID_IMG_SMALL` int DEFAULT NULL,
  `IBAN` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '0',
  `ESTAT` tinyint(1) NOT NULL DEFAULT '1' COMMENT '0=Baixa definitiva; 1=Actiu',
  `OBS_COBRAMENT` text COLLATE utf8mb4_unicode_ci,
  `OBSERVACIONS` text COLLATE utf8mb4_unicode_ci,
  `ID_URL` int DEFAULT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `poblacions`
--

CREATE TABLE `poblacions` (
  `ID` int NOT NULL,
  `POBLE` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CP` varchar(5) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `poblacions_antic`
--

CREATE TABLE `poblacions_antic` (
  `id` int UNSIGNED NOT NULL,
  `id_provincia` int NOT NULL,
  `poblacio` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `poblacio_min` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `codi_postal` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `latitud` decimal(9,6) DEFAULT NULL,
  `longitud` decimal(9,6) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `poblacions_validar`
--

CREATE TABLE `poblacions_validar` (
  `ID` int NOT NULL,
  `POBLE` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CP` varchar(5) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `preu`
--

CREATE TABLE `preu` (
  `ID` int NOT NULL,
  `IMPORT` int NOT NULL,
  `DATAI` timestamp NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Data inclosa',
  `DATAF` timestamp NULL DEFAULT NULL COMMENT 'Data inclosa',
  `COMENTARIS` text COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `promocions`
--

CREATE TABLE `promocions` (
  `ID` int NOT NULL,
  `CODI_DESCOMPTE` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `DNI` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `MES` varchar(4) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'TOTS' COMMENT 'Si es totes les edicions TOTS i si és una edició doncs el MES',
  `CURS` varchar(8) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'El codi del curs, TOTS o el nombre d''hores',
  `ACUM` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'Si el descompte és acumulable o no. 1 si ho és. 0 si no. ESTÀ PENDENT DE PROGRMAR QUE SIGUI ACUMULABLE',
  `TIPUS_CALC` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'Ens indica com es calcula el descompte. \r\n0 si apliquem un descompte és per percentatge sobre l''original (s''ha d''emplenar el camp PERCENTATGE amb el percentatge a descomptar), \r\n1 si apliquem un descompte és per preu sobre l''original (s''ha d''emplenar el camp PREU amb el preu a descomptar),\r\n2 si volem aplicar un preu fix quan introdueixi el codi promocional (s''ha d''emplenar el camp PREU_FIX amb el preu fix que tindrà l''alumne)',
  `PERCENTATGE` int NOT NULL COMMENT '	Percentatge que s''hagi de fer als cursos amb descompte',
  `PREU` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT 'Preu a descomptar de l''original. (omplir si TIPUS_CALC és 1)',
  `PREU_FIX` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT 'Preu fixe de la inscripció. (A omplir si TIPUS_CALC es 2)',
  `USED` tinyint NOT NULL DEFAULT '0',
  `DATAI` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `DATAF` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `COMENTARI` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci COMMENT='codis de promocions únics per les persones';

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `provincies`
--

CREATE TABLE `provincies` (
  `id` int UNSIGNED NOT NULL,
  `provincia` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `provincia_min` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `provincia_3CHAR` char(3) COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `recent_titulat`
--

CREATE TABLE `recent_titulat` (
  `ID` int NOT NULL,
  `ID_INSC` int NOT NULL,
  `VALIDAT` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'Si el titol està validat: 0 (NO VALIDAT), 1 (VALIDAT I VÀLID), 2 (VALIDAT I NO VÀLID)',
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `regal`
--

CREATE TABLE `regal` (
  `ID` int NOT NULL,
  `NOMC` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `NIFC` varchar(9) COLLATE utf8mb4_unicode_ci NOT NULL,
  `TELC` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `MAILC` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CPC` varchar(5) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ADRECAC` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `POBLEC` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DATA` date NOT NULL,
  `CCURS` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `NOM_CURS` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `IMPORT` decimal(10,2) NOT NULL,
  `DESTI` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DEDICATORIA` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ORIGEN` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CODI` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ESTIL` int NOT NULL,
  `OBSERVACIONS` text COLLATE utf8mb4_unicode_ci,
  `FACT_REL` int DEFAULT '0',
  `USAT` int DEFAULT '0',
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `rel_cuho`
--

CREATE TABLE `rel_cuho` (
  `IDENT` int NOT NULL,
  `id_cuho` int NOT NULL,
  `id_hono` int NOT NULL,
  `ACTIU` int NOT NULL DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `reptes`
--

CREATE TABLE `reptes` (
  `ID` int NOT NULL,
  `CODI_CURS` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `TITOL` varchar(135) COLLATE utf8mb4_unicode_ci NOT NULL,
  `SHORT_DESC` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `PRESENTACIO` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `ESTAT` tinyint(1) NOT NULL DEFAULT '0',
  `ID_IMG_LARGE` int DEFAULT NULL,
  `ID_IMG_SMALL` int DEFAULT NULL,
  `ID_URL` int DEFAULT NULL,
  `CURS_ORIG` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'El curs original del repte',
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `reptes_enquestes`
--

CREATE TABLE `reptes_enquestes` (
  `ID` int NOT NULL,
  `USUARI` varchar(11) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CODI_REPTE` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `UTILITAT` tinyint(1) NOT NULL COMMENT 'sÍ = 1; No = 0',
  `OPINIO` longtext COLLATE utf8mb4_unicode_ci,
  `DATA` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `respGrups`
--

CREATE TABLE `respGrups` (
  `ID` int NOT NULL,
  `NOM` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `COGNOMS` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DNI` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `TELEFON` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CORREU` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ADRECA` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CODI_POSTAL` varchar(8) COLLATE utf8mb4_unicode_ci NOT NULL,
  `POBLACIO` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `IDPAG` int NOT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `revisio_tutor`
--

CREATE TABLE `revisio_tutor` (
  `id` int NOT NULL,
  `codic` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `guardat` date DEFAULT NULL,
  `finalitzat` date DEFAULT NULL,
  `revisat` text COLLATE utf8mb4_unicode_ci,
  `incidencies` text COLLATE utf8mb4_unicode_ci,
  `incidencies_corregides` int NOT NULL DEFAULT '0',
  `INC_GENERAL` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `INC_LECTURES` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `INC_MEDIATECA` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `INC_BIBLIO` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `INC_ALTRES` text COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `sessions_sincrones`
--

CREATE TABLE `sessions_sincrones` (
  `ID` int NOT NULL,
  `ANY` int NOT NULL,
  `MES` varchar(2) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CURS` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `NUM_SESSIO` tinyint NOT NULL,
  `DATA_SESSIO` date NOT NULL,
  `ESTAT` int NOT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `sinonims`
--

CREATE TABLE `sinonims` (
  `ID` int NOT NULL,
  `ID_KEY` int NOT NULL,
  `NOM` varchar(25) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DATAI` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `DATAF` timestamp NULL DEFAULT NULL,
  `ANTIGUB` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `slider`
--

CREATE TABLE `slider` (
  `ID` int NOT NULL,
  `TITOL` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `DESTACATS` varchar(400) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `DESCRIPCIO` varchar(650) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `CLASS` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `BOTO` tinyint(1) NOT NULL DEFAULT '1',
  `TEXT_BOTO` varchar(35) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Si és NULL, apareixerà el text de Més informació',
  `ID_IMG` int DEFAULT NULL,
  `ID_URL` int DEFAULT NULL,
  `CAMPANYA` varchar(300) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ORDRE` int NOT NULL,
  `DATAI` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `DATAF` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `sortejos`
--

CREATE TABLE `sortejos` (
  `ID` int NOT NULL,
  `MAIL` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CODI_PARTICIPACIO` varchar(25) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `DATA` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `NOM` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `suspesos`
--

CREATE TABLE `suspesos` (
  `ids` int NOT NULL,
  `codicurs` varchar(13) COLLATE utf8mb4_unicode_ci NOT NULL,
  `usuari` int NOT NULL,
  `seguiment` text COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `temes`
--

CREATE TABLE `temes` (
  `ID` int NOT NULL,
  `NOM` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ORDRE` int NOT NULL,
  `ESTAT` tinyint NOT NULL DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `textos`
--

CREATE TABLE `textos` (
  `ID` int NOT NULL,
  `NOM` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DESCRIPCIO` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `DATAI` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'inclòs',
  `DATAF` timestamp NULL DEFAULT NULL COMMENT 'inclòs'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `tramitsDep`
--

CREATE TABLE `tramitsDep` (
  `ID` int NOT NULL,
  `DATA_RESOL` date DEFAULT NULL,
  `TRAMIT` varchar(9) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ESTAT` int NOT NULL DEFAULT '1',
  `DESCRIPCIO` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `trobades`
--

CREATE TABLE `trobades` (
  `ID` int NOT NULL,
  `TITOL` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `DNI_PONENT` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `DATA_INICI` datetime DEFAULT NULL,
  `CODI_DESCOMPTE` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Conté el codi promocional i la durada del codi promocional separat per |',
  `CURS_DESCOMPTE` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Conté el codi del curs, el percentatge i l''edició del descompte',
  `SHORT_DESC` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'ID de la descripció curta corresponent a la taula textos. Per tenir més d''un paragraf, afegir dos IDs separats per |',
  `DESCRIPCIO` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'ID de la descripció corresponent a la taula textos. Per tenir més d''un paragraf, afegir dos IDs separats per |',
  `OBJECTIUS` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'ID del llistat d''objectius corresponent a la taula textos. Per tenir més d''un llistat, afegir dos IDs separats per |',
  `CURSOS_REL` varchar(35) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ID_URL` int DEFAULT NULL,
  `ID_IMG` int DEFAULT NULL,
  `ID_VIDEO_DIRECTE` int DEFAULT NULL,
  `ID_VIDEOS` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'ID del video resultant de la trobada. Si hi ha d''haver-hi més d''un video, separar les IDs per |',
  `DOCUMENTS` text COLLATE utf8mb4_unicode_ci COMMENT 'Documents (vídeos, PDF, etc.) que ens dóna el ponent per mostrar en directe i posteriorment',
  `ESTAT` int NOT NULL DEFAULT '0',
  `MAILING_ENVIAT` tinyint NOT NULL DEFAULT '0',
  `ANTIBUG` timestamp NOT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `twitter`
--

CREATE TABLE `twitter` (
  `ID` int NOT NULL,
  `TITLE` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `SITE` varchar(25) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DESCRIPTION` varchar(155) COLLATE utf8mb4_unicode_ci NOT NULL,
  `CARD` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ID_IMG` int NOT NULL,
  `VIDEO` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `vals`
--

CREATE TABLE `vals` (
  `id` int NOT NULL,
  `codi` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `alumne` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sollicitud` date DEFAULT NULL,
  `RECORDAT` tinyint(1) NOT NULL DEFAULT '0',
  `data_enviament` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `videos`
--

CREATE TABLE `videos` (
  `ID` int NOT NULL,
  `CODI` varchar(11) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DURADA` int NOT NULL,
  `CARATULA` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=latin1_spanish_ci;

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `acredit_cdd`
--
ALTER TABLE `acredit_cdd`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `ID_CDD` (`ID_CDD`);

--
-- Indices de la tabla `amigable`
--
ALTER TABLE `amigable`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `URL` (`URL`);

--
-- Indices de la tabla `aobservacions`
--
ALTER TABLE `aobservacions`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `articles`
--
ALTER TABLE `articles`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `aula`
--
ALTER TABLE `aula`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `ID_AULA` (`ID_AULA`);

--
-- Indices de la tabla `bestretes`
--
ALTER TABLE `bestretes`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `calendaris`
--
ALTER TABLE `calendaris`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `calendari_moduls`
--
ALTER TABLE `calendari_moduls`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `canonica`
--
ALTER TABLE `canonica`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `cobraments`
--
ALTER TABLE `cobraments`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `codis_errors_web`
--
ALTER TABLE `codis_errors_web`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `collaboradors`
--
ALTER TABLE `collaboradors`
  ADD PRIMARY KEY (`ID`),
  ADD UNIQUE KEY `INDICE` (`DNI`),
  ADD UNIQUE KEY `ID` (`ID`);

--
-- Indices de la tabla `contacte`
--
ALTER TABLE `contacte`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `contingut`
--
ALTER TABLE `contingut`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `curs`
--
ALTER TABLE `curs`
  ADD PRIMARY KEY (`ID_CURS`),
  ADD KEY `ANY` (`ANY`),
  ADD KEY `MES` (`MES`),
  ADD KEY `CURS` (`CURS`);

--
-- Indices de la tabla `cursives`
--
ALTER TABLE `cursives`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `cursos`
--
ALTER TABLE `cursos`
  ADD PRIMARY KEY (`id_Curs`,`ANY`,`MES`,`CURS`),
  ADD UNIQUE KEY `id_Curs` (`id_Curs`),
  ADD UNIQUE KEY `id_Curs_2` (`id_Curs`);

--
-- Indices de la tabla `dates_cobraments`
--
ALTER TABLE `dates_cobraments`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `descomptes`
--
ALTER TABLE `descomptes`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `descomptes_grup`
--
ALTER TABLE `descomptes_grup`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `estat`
--
ALTER TABLE `estat`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `events`
--
ALTER TABLE `events`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `factures`
--
ALTER TABLE `factures`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `faq`
--
ALTER TABLE `faq`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `TIPUS` (`TIPUS`);

--
-- Indices de la tabla `festius_dates`
--
ALTER TABLE `festius_dates`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `festius_text`
--
ALTER TABLE `festius_text`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `filtres`
--
ALTER TABLE `filtres`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `CERCA KEYWORD` (`ID_KEY`),
  ADD KEY `CERCA NIVELLS` (`ID_NIVELL`) USING BTREE,
  ADD KEY `CERCA TEMÀTIQUES` (`ID_TEMA`) USING BTREE,
  ADD KEY `CERCA PER INFO` (`ID_INFO`) USING BTREE,
  ADD KEY `CERCA PER CURSOS RELACIONATS` (`ID_REL`);

--
-- Indices de la tabla `gtafs_subv`
--
ALTER TABLE `gtafs_subv`
  ADD PRIMARY KEY (`ID`),
  ADD UNIQUE KEY `Ccurs` (`ANY`,`MES`,`CURS`,`AULA`) USING BTREE;

--
-- Indices de la tabla `head`
--
ALTER TABLE `head`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `honoraris`
--
ALTER TABLE `honoraris`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `imatges`
--
ALTER TABLE `imatges`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `informacio`
--
ALTER TABLE `informacio`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `CODI_CURS` (`CODI_CURS`),
  ADD KEY `ID_AMIGABLE` (`ID_AMIGABLE`),
  ADD KEY `SINCRON` (`SINCRON`);
ALTER TABLE `informacio` ADD FULLTEXT KEY `TITOL` (`TITOL`,`PRESENTACIO`,`DESTINATARIS`,`OBJECTIUS`,`PROGRAMA`,`AUTORIA`);

--
-- Indices de la tabla `informe_tutor`
--
ALTER TABLE `informe_tutor`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `info_pack`
--
ALTER TABLE `info_pack`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `ID_URL` (`ID_URL`),
  ADD KEY `ID_PACK` (`ID_PACK`);

--
-- Indices de la tabla `info_taller`
--
ALTER TABLE `info_taller`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `inscripcions`
--
ALTER TABLE `inscripcions`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `dni` (`DNI`),
  ADD KEY `cerca per curs` (`ANY`,`MES`,`CURS`);

--
-- Indices de la tabla `inscripcions_reptes`
--
ALTER TABLE `inscripcions_reptes`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `dni` (`DNI`),
  ADD KEY `cerca per curs` (`CURS`);

--
-- Indices de la tabla `intranet`
--
ALTER TABLE `intranet`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `jornades`
--
ALTER TABLE `jornades`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `keywords`
--
ALTER TABLE `keywords`
  ADD PRIMARY KEY (`ID`),
  ADD UNIQUE KEY `ID` (`ID`),
  ADD KEY `ID_KEY` (`ID_KEY`),
  ADD KEY `NOM` (`NOM`);

--
-- Indices de la tabla `mailing`
--
ALTER TABLE `mailing`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `mailing_centres`
--
ALTER TABLE `mailing_centres`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `mailing_trobades`
--
ALTER TABLE `mailing_trobades`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `mesos`
--
ALTER TABLE `mesos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `N_Mes` (`num`);

--
-- Indices de la tabla `meta`
--
ALTER TABLE `meta`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `model_calendaris`
--
ALTER TABLE `model_calendaris`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `nivells`
--
ALTER TABLE `nivells`
  ADD PRIMARY KEY (`ID`),
  ADD UNIQUE KEY `ID` (`ID`);

--
-- Indices de la tabla `og`
--
ALTER TABLE `og`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `packs`
--
ALTER TABLE `packs`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `ID_PACK` (`ID_PACK`);

--
-- Indices de la tabla `pagina`
--
ALTER TABLE `pagina`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `ID_CONTINGUT` (`ID_CONTINGUT`);

--
-- Indices de la tabla `params`
--
ALTER TABLE `params`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `perfils`
--
ALTER TABLE `perfils`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `perfils_list`
--
ALTER TABLE `perfils_list`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `personal`
--
ALTER TABLE `personal`
  ADD PRIMARY KEY (`ID`),
  ADD UNIQUE KEY `INDICE` (`DNI`),
  ADD UNIQUE KEY `ID` (`ID`),
  ADD KEY `ID_URL` (`ID_URL`);

--
-- Indices de la tabla `poblacions`
--
ALTER TABLE `poblacions`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `poblacions_antic`
--
ALTER TABLE `poblacions_antic`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `poblacions_validar`
--
ALTER TABLE `poblacions_validar`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `preu`
--
ALTER TABLE `preu`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `promocions`
--
ALTER TABLE `promocions`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `provincies`
--
ALTER TABLE `provincies`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `provincia_min` (`provincia_min`);

--
-- Indices de la tabla `recent_titulat`
--
ALTER TABLE `recent_titulat`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `regal`
--
ALTER TABLE `regal`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `rel_cuho`
--
ALTER TABLE `rel_cuho`
  ADD PRIMARY KEY (`IDENT`);

--
-- Indices de la tabla `reptes`
--
ALTER TABLE `reptes`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `CODI_CURS` (`CODI_CURS`),
  ADD KEY `ID_AMIGABLE` (`ID_URL`);
ALTER TABLE `reptes` ADD FULLTEXT KEY `TITOL` (`TITOL`,`PRESENTACIO`);

--
-- Indices de la tabla `reptes_enquestes`
--
ALTER TABLE `reptes_enquestes`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `respGrups`
--
ALTER TABLE `respGrups`
  ADD PRIMARY KEY (`ID`),
  ADD UNIQUE KEY `ID` (`ID`);

--
-- Indices de la tabla `revisio_tutor`
--
ALTER TABLE `revisio_tutor`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `sessions_sincrones`
--
ALTER TABLE `sessions_sincrones`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `sinonims`
--
ALTER TABLE `sinonims`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `NOM` (`NOM`);

--
-- Indices de la tabla `slider`
--
ALTER TABLE `slider`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `sortejos`
--
ALTER TABLE `sortejos`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `suspesos`
--
ALTER TABLE `suspesos`
  ADD PRIMARY KEY (`ids`);

--
-- Indices de la tabla `temes`
--
ALTER TABLE `temes`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `textos`
--
ALTER TABLE `textos`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `tramitsDep`
--
ALTER TABLE `tramitsDep`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `trobades`
--
ALTER TABLE `trobades`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `ID_URL` (`ID_URL`);

--
-- Indices de la tabla `twitter`
--
ALTER TABLE `twitter`
  ADD PRIMARY KEY (`ID`);

--
-- Indices de la tabla `vals`
--
ALTER TABLE `vals`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `id` (`id`);

--
-- Indices de la tabla `videos`
--
ALTER TABLE `videos`
  ADD PRIMARY KEY (`ID`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `acredit_cdd`
--
ALTER TABLE `acredit_cdd`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `amigable`
--
ALTER TABLE `amigable`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `aobservacions`
--
ALTER TABLE `aobservacions`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `articles`
--
ALTER TABLE `articles`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `aula`
--
ALTER TABLE `aula`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `bestretes`
--
ALTER TABLE `bestretes`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `calendaris`
--
ALTER TABLE `calendaris`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `calendari_moduls`
--
ALTER TABLE `calendari_moduls`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `canonica`
--
ALTER TABLE `canonica`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `cobraments`
--
ALTER TABLE `cobraments`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `codis_errors_web`
--
ALTER TABLE `codis_errors_web`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `collaboradors`
--
ALTER TABLE `collaboradors`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `contacte`
--
ALTER TABLE `contacte`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `contingut`
--
ALTER TABLE `contingut`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `cursives`
--
ALTER TABLE `cursives`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `dates_cobraments`
--
ALTER TABLE `dates_cobraments`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `descomptes`
--
ALTER TABLE `descomptes`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `descomptes_grup`
--
ALTER TABLE `descomptes_grup`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `estat`
--
ALTER TABLE `estat`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `events`
--
ALTER TABLE `events`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `factures`
--
ALTER TABLE `factures`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `faq`
--
ALTER TABLE `faq`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `festius_dates`
--
ALTER TABLE `festius_dates`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `festius_text`
--
ALTER TABLE `festius_text`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `filtres`
--
ALTER TABLE `filtres`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `gtafs_subv`
--
ALTER TABLE `gtafs_subv`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `head`
--
ALTER TABLE `head`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `honoraris`
--
ALTER TABLE `honoraris`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `imatges`
--
ALTER TABLE `imatges`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `informacio`
--
ALTER TABLE `informacio`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `informe_tutor`
--
ALTER TABLE `informe_tutor`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `info_pack`
--
ALTER TABLE `info_pack`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `info_taller`
--
ALTER TABLE `info_taller`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `inscripcions`
--
ALTER TABLE `inscripcions`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `inscripcions_reptes`
--
ALTER TABLE `inscripcions_reptes`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `intranet`
--
ALTER TABLE `intranet`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `jornades`
--
ALTER TABLE `jornades`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `keywords`
--
ALTER TABLE `keywords`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `mailing`
--
ALTER TABLE `mailing`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `mailing_centres`
--
ALTER TABLE `mailing_centres`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `mailing_trobades`
--
ALTER TABLE `mailing_trobades`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `mesos`
--
ALTER TABLE `mesos`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `meta`
--
ALTER TABLE `meta`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `model_calendaris`
--
ALTER TABLE `model_calendaris`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `nivells`
--
ALTER TABLE `nivells`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `og`
--
ALTER TABLE `og`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `packs`
--
ALTER TABLE `packs`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `pagina`
--
ALTER TABLE `pagina`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `params`
--
ALTER TABLE `params`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `perfils`
--
ALTER TABLE `perfils`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `perfils_list`
--
ALTER TABLE `perfils_list`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `personal`
--
ALTER TABLE `personal`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `poblacions`
--
ALTER TABLE `poblacions`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `poblacions_antic`
--
ALTER TABLE `poblacions_antic`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `poblacions_validar`
--
ALTER TABLE `poblacions_validar`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `preu`
--
ALTER TABLE `preu`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `promocions`
--
ALTER TABLE `promocions`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `provincies`
--
ALTER TABLE `provincies`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `recent_titulat`
--
ALTER TABLE `recent_titulat`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `regal`
--
ALTER TABLE `regal`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `rel_cuho`
--
ALTER TABLE `rel_cuho`
  MODIFY `IDENT` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `reptes`
--
ALTER TABLE `reptes`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `reptes_enquestes`
--
ALTER TABLE `reptes_enquestes`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `respGrups`
--
ALTER TABLE `respGrups`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `revisio_tutor`
--
ALTER TABLE `revisio_tutor`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `sessions_sincrones`
--
ALTER TABLE `sessions_sincrones`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `sinonims`
--
ALTER TABLE `sinonims`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `slider`
--
ALTER TABLE `slider`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `sortejos`
--
ALTER TABLE `sortejos`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `suspesos`
--
ALTER TABLE `suspesos`
  MODIFY `ids` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `temes`
--
ALTER TABLE `temes`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `textos`
--
ALTER TABLE `textos`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `tramitsDep`
--
ALTER TABLE `tramitsDep`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `trobades`
--
ALTER TABLE `trobades`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `twitter`
--
ALTER TABLE `twitter`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `videos`
--
ALTER TABLE `videos`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;


-- Greenfield changes: all indexes below are NON-UNIQUE; business
-- uniqueness and legacy cross-table relationships require data validation.
ALTER TABLE `inscripcions`
  ADD KEY `idx_insc_idpag` (`IDPAG`),
  ADD KEY `idx_insc_fact_rel` (`FACTURA_RELACIONADA`),
  ADD KEY `idx_insc_date` (`DATA_INSC`),
  ADD KEY `idx_insc_baixa` (`DATA_BAIXA`);
ALTER TABLE `factures`
  ADD KEY `idx_fact_rel` (`factura_relacionada`),
  ADD KEY `idx_fact_order` (`num_comanda`),
  ADD KEY `idx_fact_series` (`any`,`tipus`,`ordre`);
ALTER TABLE `facts_rels`
  ADD KEY `idx_factrel_id` (`ID`),
  ADD KEY `idx_factrel_group` (`FACTURA_RELACIONADA`),
  ADD KEY `idx_factrel_visible` (`ANY`,`ENTITAT`,`ORDRE`);
ALTER TABLE `packs` ADD KEY `idx_pack_course` (`ID_PACK`,`ID_CURS`);
ALTER TABLE `regal`
  ADD KEY `idx_regal_fact_rel` (`FACT_REL`),
  ADD KEY `idx_regal_code` (`CODI`);
ALTER TABLE `promocions` ADD KEY `idx_promo_code` (`CODI_DESCOMPTE`);
ALTER TABLE `recent_titulat` ADD KEY `idx_recent_insc` (`ID_INSC`);
ALTER TABLE `descomptes`
  ADD KEY `idx_desc_price_window` (`ID_PREU`,`DATAI`,`DATAF`);
ALTER TABLE `info_pack` ADD KEY `idx_info_pack_code` (`CODI`);

-- New bridge infrastructure. These tables are intentionally empty until
-- application writers/workers are implemented and tested. No fiscal ledger
-- or invoice data are authoritative here: that belongs to PAY/SIF only.
CREATE TABLE `web_sif_integration_outbox` (
  `ID` bigint unsigned NOT NULL AUTO_INCREMENT,
  `REQUEST_UUID` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `SOURCE_KIND` varchar(40) NOT NULL,
  `SOURCE_ID` varchar(80) NOT NULL,
  `EVENT_KIND` varchar(60) NOT NULL,
  `IDEMPOTENCY_KEY` varchar(160) COLLATE utf8mb4_bin NOT NULL,
  `SNAPSHOT_SHA256` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `STATUS` varchar(24) NOT NULL DEFAULT 'PENDING',
  `ATTEMPTS` int unsigned NOT NULL DEFAULT 0,
  `NEXT_ATTEMPT_AT` datetime(6) DEFAULT NULL,
  `CLAIM_TOKEN` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `ACK_RESOURCE_UUID` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `LAST_ERROR_CODE` varchar(80) DEFAULT NULL,
  `CREATED_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `UPDATED_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`ID`),
  UNIQUE KEY `uq_web_sif_outbox_uuid` (`REQUEST_UUID`),
  UNIQUE KEY `uq_web_sif_outbox_idempotency` (`IDEMPOTENCY_KEY`),
  KEY `idx_web_sif_outbox_queue` (`STATUS`,`NEXT_ATTEMPT_AT`,`ID`),
  KEY `idx_web_sif_outbox_source` (`SOURCE_KIND`,`SOURCE_ID`),
  CONSTRAINT `chk_web_sif_outbox_status` CHECK
    (`STATUS` IN ('PENDING','PROCESSING','ACKNOWLEDGED','FAILED','REVIEW_REQUIRED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `web_sif_resource_link` (
  `ID` bigint unsigned NOT NULL AUTO_INCREMENT,
  `SOURCE_KIND` varchar(40) NOT NULL,
  `SOURCE_ID` varchar(80) NOT NULL,
  `SIF_RESOURCE_KIND` varchar(40) NOT NULL,
  `SIF_RESOURCE_UUID` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `RELATION_KIND` varchar(40) NOT NULL,
  `CREATED_AT` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`ID`),
  UNIQUE KEY `uq_web_sif_resource_link`
    (`SOURCE_KIND`,`SOURCE_ID`,`SIF_RESOURCE_KIND`,`SIF_RESOURCE_UUID`,`RELATION_KIND`),
  KEY `idx_web_sif_resource_reverse` (`SIF_RESOURCE_UUID`,`SIF_RESOURCE_KIND`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
