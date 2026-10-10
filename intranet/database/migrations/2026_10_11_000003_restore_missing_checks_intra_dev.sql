-- PrisMa / intra_dev / recovery of 3 CHECK constraints missing in uploaded dump.
-- EXECUTE ONLY AFTER diagnostics/2026_10_11_intra_dev_export_15tables_postflight_readonly.sql.
--
-- Required preconditions:
--  * physical database is intra_dev, MySQL >=8.0.16;
--  * 15 exact expected tables, 7 existing FK, 10 named query indexes, 6 trace cols;
--  * all three named CHECKs are ABSENT and no equivalent unnamed checks exist;
--  * diagnostics 'invalid_rows' equals 0 in all 3 tables;
--  * current backup/export secured.
--
-- STOP if checks are already present, or only some are missing: DO NOT RE-RUN
-- THE ENTIRE FILE; determine exactly what is missing.
-- No rows are inserted, changed or deleted. Each ALTER commits implicitly.
USE `intra_dev`;

ALTER TABLE `intra_role_permission`
  ADD CONSTRAINT `chk_intra_permission` CHECK
    (`PERMISSION` IN ('READ','WRITE','SEND_MESSAGE','APPROVE','ADMIN'));

ALTER TABLE `intra_apartat_permission`
  ADD CONSTRAINT `chk_intra_apartat_permission` CHECK
    (`PERMISSION` IN ('READ','WRITE','SEND_MESSAGE','APPROVE','ADMIN'));

ALTER TABLE `intra_sif_action_journal`
  ADD CONSTRAINT `chk_intra_sif_action_status` CHECK
    (`STATUS` IN ('PENDING','ACKNOWLEDGED','FAILED','REVIEW_REQUIRED'));

-- Follow with read-only diagnostic and verify all 3 CHECKs now appear
-- with the expected check clauses.
