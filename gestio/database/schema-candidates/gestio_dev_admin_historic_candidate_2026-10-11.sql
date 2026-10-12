-- PrisMa / gestio_dev / ADMIN + HISTORICAL INVOICES (DEV)
-- 2026-10-11; 14 tables, schema ONLY, no business data.
-- This script is an INSTALL FOR AN EXISTING EMPTY gestio_dev DATABASE.
-- USER CONFIRMED gestio_dev CREATED; verify 0 tables before running.
-- Never run in gestio production, web_dev, sif_dev or intranet.
-- All old production tables remain untouched. Never DROP historic facts_rels
-- based on this file: it may contain archival invoice link information.
--
-- 13 administrative legacy tables plus 1 legacy historical invoice table.
-- No `fact_rels` nor old `facts_rels` are created in gestio_dev.
-- The canonical fiscal fact_rels stays in SIF.
-- The business/operational fact_rels projection stays in WEB.
-- STRUCTURE ONLY: must not treat the newly created factures as fiscal issuer.
-- Migrating historic factures data requires reconciliation and authorisation.
-- Derived from web/database/schema-next/web_dev_greenfield_2026-10-10.sql
-- preserving base column types and original named indexes.
USE `gestio_dev`;
SET NAMES utf8mb4;

-- Administracio/observacions internes: aobservacions
CREATE TABLE `aobservacions` (
  `id` int NOT NULL,
  `dni` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `observacio` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `data` date NOT NULL,
  `qui` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `VISIBLE` tinyint(1) NOT NULL DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bestretes col·laboradors: bestretes
CREATE TABLE `bestretes` (
  `ID` int NOT NULL,
  `CURS` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `AUTOR` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DESCRIPCIO` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'TOT',
  `QUANTITAT` decimal(10,2) DEFAULT '0.00',
  `DATA_PAG` datetime DEFAULT NULL,
  `PAGAT` decimal(10,2) DEFAULT '0.00'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Calendari gestio interna: calendaris
CREATE TABLE `calendaris` (
  `id` int NOT NULL,
  `codi` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `text` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `data` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Liquidacions col·laboradors: cobraments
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Calendari liquidacions: dates_cobraments
CREATE TABLE `dates_cobraments` (
  `ID` int NOT NULL,
  `HORES` int DEFAULT NULL,
  `1T` date DEFAULT NULL COMMENT '1T ANY2',
  `2T` date DEFAULT NULL COMMENT '2T ANY2',
  `3T` date DEFAULT NULL COMMENT '3T ANY1',
  `4T` date DEFAULT NULL COMMENT '4T ANY1',
  `curs_escolar` varchar(9) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'ANY1/ANY2'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Factures legacy nomes consulta/migracio historica: factures
-- Estat laboral/historic utilitzat per col·laboradors (INSERT INTO estat).
CREATE TABLE `estat` (
  `ID` int NOT NULL,
  `DNI` varchar(9) COLLATE utf8mb4_unicode_ci NOT NULL,
  `SITUACIO` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `DATA` date NOT NULL,
  `observacions` varchar(254) COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Informes de tutor: informe_tutor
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Antiga intranet: intranet
CREATE TABLE `intranet` (
  `id` int NOT NULL,
  `Nom` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `usuari` int NOT NULL,
  `contrasenya` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rol` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `descripcio` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user` varchar(15) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `altres` text COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mailing centres legacy: mailing_centres
CREATE TABLE `mailing_centres` (
  `id` int NOT NULL,
  `mail` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mailing trobades legacy: mailing_trobades
CREATE TABLE `mailing_trobades` (
  `ID` int NOT NULL,
  `ID_TROBADA` int NOT NULL,
  `EMAIL` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ENVIAT` datetime DEFAULT NULL,
  `ANTIBUG` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Auxiliar antiga: mesos
CREATE TABLE `mesos` (
  `id` int NOT NULL,
  `nom` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `num` varchar(2) COLLATE utf8mb4_unicode_ci NOT NULL,
  `minusc` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Revisio tutors: revisio_tutor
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historic estats alumnes: suspesos
CREATE TABLE `suspesos` (
  `ids` int NOT NULL,
  `codicurs` varchar(13) COLLATE utf8mb4_unicode_ci NOT NULL,
  `usuari` int NOT NULL,
  `seguiment` text COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- PK, secondary indexes, AUTOINCREMENT and other ALTER statements from baseline.
ALTER TABLE `estat`
  ADD PRIMARY KEY (`ID`);

ALTER TABLE `estat`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;
ALTER TABLE `aobservacions`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `bestretes`
  ADD PRIMARY KEY (`ID`);

ALTER TABLE `calendaris`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `cobraments`
  ADD PRIMARY KEY (`ID`);

ALTER TABLE `dates_cobraments`
  ADD PRIMARY KEY (`ID`);

ALTER TABLE `factures`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `informe_tutor`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `intranet`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `mailing_centres`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `mailing_trobades`
  ADD PRIMARY KEY (`ID`);

ALTER TABLE `mesos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `N_Mes` (`num`);

ALTER TABLE `revisio_tutor`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `suspesos`
  ADD PRIMARY KEY (`ids`);

ALTER TABLE `aobservacions`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `bestretes`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `calendaris`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `cobraments`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `dates_cobraments`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `factures`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `informe_tutor`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `intranet`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `mailing_centres`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `mailing_trobades`
  MODIFY `ID` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `mesos`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `revisio_tutor`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `suspesos`
  MODIFY `ids` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `factures`
  ADD KEY `idx_fact_rel` (`factura_relacionada`),
  ADD KEY `idx_fact_order` (`num_comanda`),
  ADD KEY `idx_fact_series` (`any`,`tipus`,`ordre`);

-- DDL is complete; execute the read-only postflight before running PHP.
-- IMPORTANT: this file intentionally contains NO INSERT/UPDATE/DELETE/REPLACE/DROP.
