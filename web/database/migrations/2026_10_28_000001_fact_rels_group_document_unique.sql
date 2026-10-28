-- 28/10/2026 · WEB group-document integrity (candidate; NOT APPLIED).
-- Additive DDL only. Does not change invoices, membership or SYNC_STATE.
-- Existing contract: one WEB fact_rels row per (FACTURA_RELACIONADA,
-- SIF_UUID_FACTURA), even when several inscriptions belong to the same group.
-- Source: web_dev_separated_candidate_2026-10-11.sql and
-- sif/src/Service/WebInvoiceRelationWriter.php at main@ab65afea8a6fbf55f2415f5cb43deccd30980f7a.
--
-- OPERATOR GATES (read-only diagnostics must be exported and approved first):
-- 1) DATABASE() = 'web_dev' in DEV. Backup tested, no checkout/writer activity.
-- 2) fact_rels is InnoDB with the expected two columns and collations.
-- 3) ZERO duplicates by (FACTURA_RELACIONADA, LOWER(SIF_UUID_FACTURA)).
-- 4) ZERO invalid/empty UUID and non-positive group; classify historical
--    PENDING/REVIEW_REQUIRED separately. DO NOT mark them VERIFIED.
-- 5) Confirm this key is not already present via information_schema.STATISTICS.
-- 6) Validate MySQL version and LOCK impact; an ALTER may rebuild the table.
-- If any gate fails: STOP, record divergence; do not DELETE/UPDATE rows.
--
-- MySQL DDL is implicitly committed; do not treat a failed invocation as
-- rolled back. If the index exists after an interrupted run, inspect it and
-- record completion manually; never execute this file again blindly.
ALTER TABLE fact_rels
  ADD UNIQUE KEY uq_web_fact_rels_group_document
  (FACTURA_RELACIONADA, SIF_UUID_FACTURA);
