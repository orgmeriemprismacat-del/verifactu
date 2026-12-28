# DEV · Factura manual: paritat, conciliació i resultat (28/12/2026)

Decisió: [DEC-INTRA-FAC036-PARITAT-RESULTAT-2026-12-28-01](../../00-control/01-governanca/DEC-INTRA-FAC036-PARITAT-RESULTAT-2026-12-28-01.md).

## Fitxers FTP d'aquesta revisió (promoció conjunta)

INTRANET, dins arrel de l'aplicació, conservar les rutes:
- `app/pages/facturacio-crear-factura-manual.php`
- `app/ajax/facturacio/facturaManual.php`
- `public/js/facturacio-crear-factura-manual.js`
- `public/css/facturacio-crear-factura-manual.css`

PAY, sota l'arrel SIF existent (fora de public):
- `src/Service/Uc023ManualCommercialSnapshotProducer.php`
- `src/Repository/ManualLinkedSettlementReader.php`
- `src/Service/ManualIndependentInvoiceNotice.php`
- `src/Service/ManualIndependentInvoiceResguardMailComposer.php`
- `src/Service/BeforePaymentInvoiceMailTemplate.php`
- `src/Service/ManualWorkspaceIndependentIssueService.php`

No migracions noves. No canvis de runtime-secrets ni flags. Recàrrega sense memòria cau. No copiar tests o secrets al hosting.

## Bloqueig UC023

Si apareix TPV anterior PENDING sense factura ni cobrament local, no és una factura duplicada acreditada però sí una intenció encara potencialment cobrable. L'assistent exposa el motiu abans d'editar, amb DS_ORDER i estat quan acreditats. Consultar Analitzador TPV i la font bancària autoritzada. Si s'ha cobrat, recuperar el cobrament existent pel flux TPV; si no s'ha cobrat i l'intent s'ha tancat definitivament, aplicar només el procés canònic de retirada acreditada (DEC-UC112-RENEWAL-2026-10-16-01, VerifiedCourseIntentRetirementService). No executar UPDATE manual ni confirmar una transferència contra una intenció que encara pot liquidar-se.

## Correu en cua

Estat PENDING amb NEXT_ATTEMPT_AT NULL és seleccionable pel worker de correu manual; no estableix per si sol la causa que no s'ha enviat. Una factura READY no implica SMTP acceptat. Revisar a Comvive el cron existent `scripts/cron/correus-factures-manuals.php` (runner `scripts/comvive-manual-invoice-mail.php`) i el seu informe privat sota `private/logs/` (`manual-invoice-mail-last.json` o nom configurat per l'àlies de cron), data, status, error_code i worker_result. Si falta o és antic, revisar l'execució del cron i els logs de hosting. Si BLOCKED, revisar el codi comunicat i la configuració existent: SIF_ENV=development, SIF_NOTIFICATION_SMTP_ENABLED, SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED, recipient QA vàlid SIF_DEV_SMTP_TEST_RECIPIENT i perfil SMTP/PHPMailer. No activar cap flag en aquesta revisió. No copiar secrets ni destinatari QA a informes. Preservar les files de cua i versions prèvies; no reiniciar els intents ni enviar manualment la mateixa factura.

## Verificació

14 suites Node PASS, deu lints PHP WASM PASS, dues proves de plantilla i classificació sense BD PASS. No s'ha fet cap cobrament, emissió, enviament, simulació de banc o desplegament. Verificar a DEV una compra sense conflicte acreditat, una compra amb intenció oberta, factura independent i vinculada: targetes, colors, import/IVA acreditats, previsualització, confirmació, PDF i correus; confirmar que l'autorefresc només consulta i que l'acció preparar una altra factura no reemet. Comprovar que el cron de correu real actualitza les dues files sense duplicació. No és acceptació real de DEV.
