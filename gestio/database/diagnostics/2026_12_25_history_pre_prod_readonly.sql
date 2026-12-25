-- SELECT-only preflight for the selected, independently provisioned historical GESTIO database.
-- Select the confirmed PRE historical schema or PROD gestio in phpMyAdmin first.
-- Do not run with a privileged account to infer the reader's actual grants.
SELECT DATABASE() AS selected_database;
SELECT COUNT(*) AS historical_factures_table
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'factures' AND TABLE_TYPE = 'BASE TABLE';
SELECT LOWER(COLUMN_NAME) AS required_column, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'factures'
  AND LOWER(COLUMN_NAME) IN ('id','factura_relacionada','any','num','rao','cif','curs','tipus','data_pagament','num_comanda','import')
ORDER BY LOWER(COLUMN_NAME);
-- Expected: one historical table, eleven required columns (UC001 metadata + TPV legacy lookup).
-- Verify the account has SELECT on factures and no DML or administrative privileges separately.
-- No data rows, grants, DDL, imports or writes are executed by this script.
