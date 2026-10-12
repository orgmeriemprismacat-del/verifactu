# DEC-DOC-PDF-2026-10-12-01 — Cua PDF per a totes les factures SIF

**Data:** 2026-10-12  
**Origen de l'aprovació:** instrucció explícita de la responsable del projecte, 12/10/2026: “Afegir un connector durable i idempotent per a totes les emissions. Recuperar factures sense job documental i mostrar l’estat del PDF. Una fallada documental no ha de crear una altra factura.”  
**Estat de la decisió:** ACORDADA.  
**Estat de lliurament:** DOCUMENTAT + CODI IMPLEMENTAT A BRANCA; PROVES ESCRITES PERÒ NO EXECUTADES; NO VERIFICAT A MAIN / NO DESPLEGAT.

## Problema i criteri

La via general `InvoiceService::issueInvoice` i `issueCourseInstallmentInvoice` persistia factura, registre i cua AEAT sense persistir el treball documental. UC-004 sí que cridava `ensurePdf` després de confirmar la factura. Això deixava factures fiscalment emeses sense generació PDF i obligava a recuperar-les manualment.

**Regla aprovada:** cada emissió fiscal nova per la frontera central, incloses fraccions, packs, grups, regals, facturació manual i rectificatives que utilitzen `InvoiceService`, ha de crear un `document_job` PDF **dins de la mateixa transacció** en què es crea la factura. Un replay de la mateixa clau d'emissió retorna la mateixa factura i el mateix job. Un treball pendent/error/reintent PDF mai no torna a executar l'emissió fiscal. La generació, custòdia i descàrrega funcionen per separat i utilitzen el snapshot ALTA immutable.

La clau durable documental queda definida per `UUID_FACTURA + PDF + GENERATOR_VERSION` mitjançant `DocumentJobRepository::ensurePending`. El canal, el `DS_ORDER` o la correlació UC-004 no generen duplicats. Una nova versió de renderitzador pot crear un artefacte nou, sense modificar l'original.

**Frontera de fallades:** si falla la inserció de l'outbox durant una emissió *nova*, la transacció completa es desfà (no queda factura parcial sense job). Si falla la generació, l'emmagatzematge o la descàrrega *després del commit*, la factura fiscal original es conserva; el worker fa `RETRY/ERROR`, registra incidència quan exhaureix reintents i no crea factures. Els reintents d'emissió només es poden fer amb la mateixa idempotency key i payload original.

## Recuperació d'antigues emissions

`sif/scripts/recover-missing-pdf-jobs.php` consulta per defecte: no modifica res. Només `--apply --confirm-env=<SIF_ENV>` encua treballs. Les candidates han de ser factures SIF no històriques, amb ALTA fiscal congelada vàlida, sense cap job PDF i sense un PDF READY custodiat. Les que ja tenen job, inclòs `RETRY` o `ERROR`, no es duplicaran: es tracten amb el worker o amb una operació de rearmament auditada separada. Una factura històrica o un document READY no es reescriu automàticament. El servei usa bloqueig de factura i verificació de hash abans de crear un job.

## Estat observable

Els resultats de les emissions inclouen `document_status`, `document_job` i `status.pdf`; les consultes de factura exposen `invoice.pdf_status` fins i tot en una projecció mínima autoritzada. Valors: `NOT_ENQUEUED`, `PENDING`, `PROCESSING`, `RETRY`, `ERROR`, `COMPLETED` i `READY` per a PDF custodis antics sense job. `COMPLETED` és l'estat del worker; la descàrrega continua obligada a verificar permís, ruta i hash.

## Abast i alternatives

- **Escollit:** outbox a la mateixa BD/transacció fiscal, worker documental existent i conciliació acotada.
- **Descartat:** generació PDF síncrona dins de la transacció fiscal; reemetre factures davant error documental; escriure al servidor FTP dins d'una transacció MySQL; una cua paral·lela per UC sense clau compartida.
- **No canviat:** numeració, hash fiscal, AEAT, assignació de cobraments, permisos d'accés, ubicació de custòdia.
- **Advertiment independent:** el render tFPDF pot incloure l'hora actual i causar un hash diferent en reprocessar el mateix fitxer després d'una caiguda; la seva idempotència a nivell de bytes s'ha de provar i corregir abans del desplegament si persisteix.

## Traçabilitat

- Implementació: `sif/src/Service/InvoiceService.php`, `InvoiceBeforePaymentService.php`, repositoris `DocumentJobRepository`, `InvoiceRepository`, `InvoiceReadRepository`, `InvoicePdfJobRecoveryService` i consulta/política de visibilitat.
- Script: `sif/scripts/recover-missing-pdf-jobs.php`.
- Proves: `sif/tests/Integration/InvoicePdfJobRecoveryServiceTest.php` i ajustos als tests d'UC-004.
- Execució i desplegament: veure `documentacio/07-operacio-i-desplegaments/RECUPERACIO-PDF-JOBS-2026-10-12.md`.
- Font: auditoria transversal `documentacio/05-proves-i-evidencies/AUDITORIA-WEBDEV-PAY-REDSYS-SIF-AEAT-PDF-QR-2026-10-11.md`.

**Prohibició:** no marcar PROVAT, VERIFICAT o DESPLEGAT només per la presència d'aquests fitxers en una PR.
