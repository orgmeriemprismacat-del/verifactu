-- TEST ONLY: one reviewed structure-only table, no records.
-- Source: main 816b9dd45cbe780cd28d9aedefe47c323dac40ab
-- gestio/database/schema-candidates/gestio_dev_admin_historic_candidate_2026-10-11.sql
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
