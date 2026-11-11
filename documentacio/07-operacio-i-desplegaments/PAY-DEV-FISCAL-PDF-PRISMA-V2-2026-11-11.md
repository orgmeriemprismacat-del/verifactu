# PAY-DEV · factura fiscal PrisMa v2 i custòdia — 11/11/2026

## Origen del problema
El PDF A2026/002922 es va generar amb el motor tFPDF simplificat i una clau física sota factures/. El contracte de custòdia acordat és private/documents/invoices/ (F1/F2) i private/documents/rectifications/ (R1–R5). El motor tFPDF no aplica CSS HTML com un navegador.

## Implementació
- FiscalDocumentJobProcessor tria la carpeta a partir de invoice.type dins del snapshot ALTA immutable verificat, no d'un camp editable de WEB.
- Si hi ha bytes del mateix job publicats sota factures/, els recupera a la mateixa ruta, verificant-los; si n'hi ha també a la nova ruta, bloqueja per revisió.
- Els documents COMPLETED existents no es mouen ni es regeneren i no es modifica factura_documents. Un trasllat històric requereix procediment separat auditat.
- VerifactuFiscalPdfRenderer manté identitats, dades d'emissió/operació, línies/descomptes, informació de rectificació, desglossament fiscal i total del payload original.
- PrismaBrandedTfpdfInvoiceLayout genera una factura A4 corporativa amb dues fitxes, taula, total i QR VERI*FACTU de 30–40 mm al començament de la primera pàgina.
- Els HTML antics sense data-prisma-fiscal=v2 continuen amb el motor antic.
- Es pot copiar per FTP el logotip original des d'original/intranet/img/logo_factura.png fins a htdocs/private/assets/logo_factura.png (fora del DocumentRoot). Si no existeix, es mostra el nom PrisMa de forma tipogràfica.
- SIF_DOCUMENT_ROOT ha de ser la carpeta mare htdocs/private/documents, mai un subdirectori factures o invoices.

## Validació abans del primer PDF nou
1. Executar php -l als fitxers PHP modificats i php sif/tests/run-uc004-branded-fiscal-pdf-no-db.php.
2. Validar els casos F1/R1 i textos llargs amb el generador sintètic de PAY-DEV, incloent multipàgina, caràcters UTF-8 i logotip.
3. Llegir òpticament el QR al PDF final. Un PNG generat no acredita readback del QR.
4. Fins que les proves siguin correctes, mantenir SIF_POSTPAYMENT_PDF_DEV_ENABLED=0.
5. Després de l'aprovació visual, executar el cron documental puntual i comparar PATH_FITXER, HASH_FITXER i estat READY, sense tocar A2026/002922.

## Límits
Cap reemissió de factura, cap canvi en hashes fiscals, AEAT, Redsys, correus o outbox. Codi candidat pendent de proves PHP natives / Comvive / verificació òptica i revisió visual.