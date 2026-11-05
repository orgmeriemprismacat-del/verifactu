-- UC011 and academic lineage handoff / original intranet_prisma; SELECT only.
-- Never publish extracted file; source has no destination SIF UUID evidence.
SELECT DATABASE() AS selected_schema;
SELECT ID,ID_INSC,TYPE_CANVI,TYPE_CANVI2,ANTIBUG
FROM motiu_canvi ORDER BY ID;
-- Target INTRA adds ID_INSC_DESTI, SIF_UUID_EVENT, ACTOR_ID,
-- CORRELATION_ID, REASON_CODE and OCCURRED_AT: do not fabricate them.
-- DO NOT JOIN to WEB_DEV from a different physical server.
