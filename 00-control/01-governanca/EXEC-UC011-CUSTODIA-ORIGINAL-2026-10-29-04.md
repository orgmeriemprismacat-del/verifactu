# EXEC-UC011-CUSTODIA-ORIGINAL-2026-10-29-04 — Evidència documental original i importació històrica

**Data:** 29/10/2026. **Abast:** correcció d'integritat del circuit UC-011 en PR #870, no nova regla fiscal aprovada. **Base:** `AGENTS.md`, protocol `DEC-GOV-2026-10-11-01`, contractes d'`HistoricalInvoiceMigrationService`, `HistoricalInvoiceMigrationRepository`, `HistoricalInvoiceDocumentCustodyService`, `PrivateDocumentStore`, dump `sif_dev (5).zip` del 28/10.

## Motiu de la correcció

El sistema original no mantenia necessàriament PDF persistents: els podia generar sota demanda. El dump SIF analitzat té **zero files de `factura_documents`**. Al codi anterior de #870, un importador podia posar `ESTAT='ARCHIVED'` a `factura_documents` emprant només una ruta i SHA-256 de 64 caràcters aportats pel caller, sense comprovar l'existència, bytes ni emmagatzematge privat. Un hash declaratiu no és prova que hi hagi un document custodiat.

## Canvi tècnic compatible amb la frontera existent

- El writer canònic de factures i el seu repositori **rebutgen amb 422** `payload.document` no nul abans de cap SQL; el repositori ja no insereix `factura_documents` sense evidència real. Això no afecta la importació de factures històriques sense document.
- `HistoricalInvoiceLegacyPayloadAdapter` conserva la informació de proposta com a **`source.document_custody_pending=true` sempre**. La dada `source.document_evidence_supplied` indica exclusivament si s'ha ofert metadada original, no que s'hagi verificat un fitxer. El payload de factura **no** porta ruta/hash no verificats. Cap original es fabrica.
- El servei **existent** `HistoricalInvoiceDocumentCustodyService` és l'únic que pot posar `ARCHIVED` després de validar la signatura PDF/XML, el SHA-256 dels bytes, la ubicació privada i la transacció documental.
- El servei de custòdia verifica el retorn de `PDO::prepare/execute` i que l'INSERT generi un ID vàlid; una fallada silenciosa no es considera èxit i es neteja el fitxer nou després del rollback. Un UPDATE que no canvia valors pot retornar `rowCount=0` en MySQL: aquest cas només s'accepta si el registre ja tenia el mateix `STORAGE_REF` i `ESTAT=ARCHIVED`, amb comprovació posterior dels bytes; la resta de zeros no es confonen amb èxit.
- Una rectificativa R només pot utilitzar una original `HISTORICAL/NO_VERIFACTU/MIGRACIO`; s'ha afegit la comprovació de `ESTAT_AEAT` que faltava.
- No es crea cap taula, procés alternatiu de PDF, operació de cobrament, flux AEAT, ni es modifica la cadena fiscal.

**Alternatives rebutjades:** arxivar metadades sense PDF; registrar un PDF regenerat com si fos un original; fer INSERT en una taula documental nova; executar un backfill massiu de metadades; canviar l'estat de cobrament a PAID pel fet d'existir `data_pagament`.

## Proves i límits

Unitat adapter: dos casos nous, amb i sense metadades d'origen, `document_custody_pending=true`. Unitat repositori: `sif/tests/run-uc011-document-custody-boundary-no-db.php`, sis casos 422 abans de SQL. FakePDO servei de custòdia: `sif/tests/run-uc011-custody-silent-sql-no-db.php`, vuit casos negatius d'INSERT, UPDATE i consultes, amb reversió i neteja; tots **versionats, encara no executats en checkout complet de la PR**. Integració MySQL en `sif_test*`: `HistoricalInvoiceMigrationServiceTest` prova que un PDF fals no crea factura ni auditoria; `HistoricalInvoiceDocumentCustodyServiceTest` prova ruta antiga de referència i recuperació dels bytes amb replay. **No executada**.

**Dependència de #1410:** conservar el DDL canònic, el ledger i el backfill de claims via MigrationRunner. #1410 no genera PDFs ni valida originals. La documentació privada recuperada des de GESTIO continua REVIEW_REQUIRED, sense inferir custodial original.

**Estat:** IMPLEMENTAT a #870 DRAFT, validació MySQL/FTP i fiscal documental pendent, no desplegat ni fusionat. No s'han escrit dades reals, ni creat factures, pagaments o documents.
