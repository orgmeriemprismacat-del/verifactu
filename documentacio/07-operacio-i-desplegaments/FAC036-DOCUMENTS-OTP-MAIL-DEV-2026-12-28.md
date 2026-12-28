# DEV · Factura manual: correu, OTP i PDF

## FTP selectiu

A PAY, sota l'arrel corresponent a `sif/` (la part privada no va a public/):

- `src/Service/NotificationPhpMailerTransport.php`
- `src/Service/TfpdfPdfEngine.php`, `PdfEngineFactory.php`, `TransitionalCronEnvironment.php`, `PostPaymentCronResultRecorder.php` (tots a src/Service).
- `scripts/comvive-batch-postpayment-pdf.php`, `scripts/run-document-worker-batch.php`, `scripts/run-document-worker.php`.
- Còpia PAY sota l'arrel privada de checkout existent (SIF_PAY_WEB_ROOT): `checkout-release/pagina_pagament_automatic.php`, `checkout-release/js1619773569/fresh-paid-access-code.js`, `checkout-release/release-manifest.json` de `sif/private/`. Pujar conjuntament; no publicar secrets ni el mirall sencer.
- A WEB, equivalents canònics `web/public/pagina_pagament_automatic.php` i `web/public/js1619773569/fresh-paid-access-code.js`.

No cal SQL ni modificar cap runtime-secret o flag per aquesta PR. Conservar les autoritzacions ja vigents. No cal reemetre factures.

## Requisits externs i proves de demostració

1. **PDF:** Comvive ha de tenir el cron existent `scripts/cron/factures-generar-pdf.php` programat. Revisar l'últim informe privat `private/logs/factures-generar-pdf-last.json` (si es llança directament el wrapper antic, `postpayment-pdf-last.json`). Ha de ser posterior al desplegament. `PDF_*_DISABLED` és autorització no activada; `PDF_RUNTIME_CONFIG_FAILED` o `PDF_DATABASE_MISMATCH` són configuració/connexió; `DOCUMENT_DATABASE_IDENTITY_FAILED` confirma BD no esperada. `DOCUMENT_PDF_RUNTIME_SETUP_FAILED`: comprovar el motor configurat, dependències PHP CLI, layout i fonts reals. tFPDF inclou DejaVu Sans i Bold a vendor; les fonts Roboto Regular/Bold TTF aprovades es despleguen de manera privada a `private/assets/fonts/`, no són presents al repositori i no es poden substituir per una altra lletra o fitxer de prova. Comprovar també SIF_DOCUMENT_ROOT privat, accessible pel cron. Cap canvi de guard QR/AEAT. Si PDF READY/ARCHIVED, obrir i descarregar el document real de la mateixa factura; revisar el visor si falla. PENDING no és document preparat.
2. **Correu:** `scripts/cron/correus-factures-manuals.php`, informe `private/logs/correus-factures-manuals-last.json` (històric `manual-invoice-mail-last.json`). Si no existeix o és antic, cron/FTP i stderr. Un perfil Workspace o Comvive vàlid, PHPMailer privat de PAY, OpenSSL/TLS i bústia QA existent a DEV segueixen imprescindibles. Consultar el [runbook de correu](FAC036-CRON-CORREU-DEV-2026-12-28.md) pels codis; si el PDF és pendent, el correu espera. Comprovar les files originals de factura al notification_outbox i el correu rebut a QA: SENT acredita acceptació SMTP, no lectura. No repetir enviament pendent d'evidència.
3. **OTP:** obrir l'enllaç original complet de Factura manual, seleccionant una inscripció CURS pendent autoritzada. Verificar que PAY mostra el panell OTP sense dades de pagament abans de verificar; demanar un codi a la bústia QA definida i provar de recarregar el panell, introduir el codi original sense demanar-ne un altre i arribar al formulari. Verificar també el rebuig d'un codi caducat/no vàlid si l'operadora té autorització per fer la prova. No es necessita iniciar cap càrrec per provar OTP. Cap flag ni destinació nova; sense simulacions de pagament, SMTP o documents.

Proves locals PASS: 3 suites Node, 6 PHP WASM, 11 lints PHP i sintaxi JS. Integritat del mirall verificada. BD, SMTP, OTP HTTP, PDF real, descàrrega i desplegament DEV no verificats aquí.
