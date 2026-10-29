# EXEC-UC011-RECTIFICATIVES-2026-10-29-02 — Revisió del migrador de factures històriques

**Origen de l'encàrrec:** instrucció expressa de la responsable (29/10/2026): completar migració històrica, reconstruir R amb relació a l'original i mode, propagar `data_pagament` a `payment_date` i conciliar per ID d'origen/UUID respectant els àlies d'arxiu aprovats.

**Estat de la decisió:** ACORDADA l'execució tècnica sota les regles històriques existents; **no s'aprova cap nova classificació fiscal automàtica, cap importació LIVE ni cap canvi de data/estat de factures ja emeses**.

## Alternatives i decisió

- Rebutjat generar automàticament un motiu/mode R a partir de l'import negatiu o de `FACTURA_RELACIONADA`.
- Rebutjat reutilitzar una factura pel número visible quan l'ID d'origen/UUID són diferents.
- Rebutjat editar `factura.DATA_PAGAMENT` de documents històrics persistits amb diferències sense resolució/auditoria (5 casos al dump).
- Reutilitzar l'importador canònic `HistoricalInvoiceMigrationService` i `MigrationRunner`, sense segona facturació ni nova taula econòmica.

**Regla exacta:** R nova només amb `original_legacy_id` i `original_uuid_factura` contrastats a SIF, emisor coincident, motiu i mode explícits, revisió material individual, i vincle `factura_rectificacio` dins de la mateixa transacció que crea el document històric. Original D d'arxiu requereix aprovació registrada i comprovada a `sif_audit_event`. `data_pagament` s'emmagatzema com a data documental, independent de `payment_transaction` i del cobrament `UNKNOWN`.

**Abast GitHub:** PR #870. Fites: `HistoricalRectificationEvidence`, `HistoricalInvoiceRectificationLinkRepository`, `HistoricalInvoiceLegacyPayloadAdapter`, `HistoricalInvoiceMigrationService`, `HistoricalInvoiceMigrationRepository`, `HistoricalInvoiceTargetReconciliationIndex`, i protecció del CLI de migració DEV contra dobles orígens.

**Font de veritat:** les 17 renumeracions auditades en decisió `DEC-DATA-HISTORICAL-D-ARCHIVE-2026-10-14-01`, el contracte R1–R5 i els modes de rectificació revisats, no una regla inventada per l'ETL. Informe [UC-011 dossier 08](../../../documentacio/04-casos-us/UC-011/08-rectificatives-lineage-pagament-alias-2026-10-29.md).

**Proves:** 20/20 simulacions PHP locals de política R i repositori de vincle amb FakePDO; lint dels dos components i runner d'aquest tall. Les tres suites noves/existents estan versionades, però la reexecució sobre el HEAD complet, MySQL8 real, concurrència, dates historificades, custòdia i PRE/PROD estan pendents.

**Separació d'estats:** DOCUMENTAT en PR #870; IMPLEMENTAT en branca; PROVAT localment l'algoritme pur/imitació de PDO; no certificat MySQL/CI de la branca completa; **DESPLEGAT: NO**. No s'ha executat cap DDL ni importació; no hi ha autorització de merge a main.
