# Factura manual · cron de correu (DEV, 28/12/2026)

[Decisió DEC-SIF-CRON-MANUAL-CORREU-2026-12-28-01](../../00-control/01-governanca/DEC-SIF-CRON-MANUAL-CORREU-2026-12-28-01.md).

## Fitxers FTP PAY (relatius a l'arrel SIF existent, fora de public)

- `scripts/cron/correus-factures-manuals.php`
- `scripts/comvive-manual-invoice-mail.php`
- `src/Service/ManualInvoiceMailCronReport.php` (nou)
- `src/Service/PrivatePaymentNotificationWorker.php`
- `src/Service/TransitionalCronEnvironment.php`
- `src/Service/PostPaymentCronResultRecorder.php`

Cap SQL nou ni canvi d'INTRANET. Mantenir el cron existent de 5 minuts (lot 20)
si ja està autoritzat i programat. No activar ni programar si no ho està. L'àlies
únic és `htdocs/scripts/cron/correus-factures-manuals.php` en el desplegament
pla; no invocar el genèric ni el CLI antic en paral·lel. El lock local privat
`private/logs/manual-invoice-mail.lock` evita solapaments; les claims
transaccionals continuen protegint entre processos/hosts. No esborreu el lock
ni editeu la cua.

## Informe i configuració que cal comprovar (sense canviar flags)

A l'arrel PAY DEV, inspeccionar `private/logs/correus-factures-manuals-last.json`
per a l'àlies habitual; `private/logs/manual-invoice-mail-last.json` només si
s'invoca directament el llançador històric. Compareu dates UTC amb el calendari
del cron. Si no existeix o és antic, revisar el programador i stderr de Comvive.

| Codi | Comprovació |
|---|---|
| MANUAL_SMTP_RUNTIME_CONFIG_FAILED / MANUAL_SMTP_ENVIRONMENT_MISMATCH | Fitxer privat runtime-secrets, SIF_ENV=development i arrel correctes; no duplicar INI. |
| MANUAL_SMTP_QA_NOT_READY | Bústia QA SIF_DEV_SMTP_TEST_RECIPIENT vàlida i coherent amb WEB_DEV_SMTP_MODE / WEB_DEV_SMTP_TEST_RECIPIENT si definits. Sense adreces reals. |
| MANUAL_SMTP_DEV_DISABLED / MANUAL_SMTP_GLOBAL_DISABLED | Autorització existent del cron manual i SMTP general; respectar estat actual. |
| MANUAL_SMTP_SIF_CONNECTION_FAILED / MANUAL_SMTP_WEB_CONNECTION_FAILED / MANUAL_SMTP_DATABASE_MISMATCH | SIF i WEB de l'entorn connectat; sif_dev/web_dev. |
| MANUAL_SMTP_DOCUMENT_ROOT_INVALID | SIF_DOCUMENT_ROOT privat, existent i llegible per PHP CLI, mai public/ ni arrel de l'aplicació. |
| MANUAL_SMTP_PROFILE_* | WEB.params autentificacioPagament vigent i únic; perfil MailConfig Workspace o Comvive existent, no exposar VALOR. |
| MANUAL_SMTP_PHPMAILER_UNAVAILABLE / MANUAL_SMTP_TLS_UNAVAILABLE / MANUAL_SMTP_TRANSPORT_* | Dependència PHPMailer privada PAY i TLS del PHP CLI, SMTP real no verificat. |
| MANUAL_SMTP_LOCK_UNAVAILABLE / MANUAL_SMTP_PRIVATE_REPORT_FAILED | Permisos i custòdia de private/logs; mai chmod públic. |
| MANUAL_SMTP_ALREADY_RUNNING | Una altra execució local té el lock, no és segon enviament. L'informe original no se sobreescriu. |
| MANUAL_SMTP_WORKER_FAILED / MANUAL_SMTP_BACKLOG_FAILED | Revisar informe i log segur del cron; no reexecutar una comanda amb SMTP ambigu. |

El report compta `processed` (SMTP acceptat, no recepció), `wait_document`,
`wait_settlement`, `wait_preparation`, `eligible_due`, `pending`,
`gated_pending`, `inflight`, `failed_existing`. `BATCH_PENDING` indica
que queda lot elegible, `BATCH_DEFERRED` espera legítima,
`BATCH_GATED` notificacions bloquejades pels gates, `BATCH_REVIEW` una
incidència o espera tècnica; una fila SENDING mai es reintenta sola.

## Factura emesa però correus PENDING

Una fila amb NEXT_ATTEMPT_AT NULL és deguda ara si la modalitat està habilitada.
La reserva de correu opcional v3 i resguard v1 és vàlida en el consumidor
existent; no cal reemetre factura ni migrar versions. Amb el PDF preparat
i les autoritzacions ja vigents, el cron processa les files existents.
Si el report indica un gate tancat o el cron no està programat, el codi no
pot fer l'enviament real sense l'autorització/desplegament corresponent.
Cap flag s'activa, no es força una nova entrega ni es modifica la BD.

Validació local: 7 lints PHP WASM; proves només de diagnòstic, plantilla,
supervisor i àlies (40 comprovacions). No hi ha prova E2E amb MySQL/SMTP,
execució real del cron, desplegament o canvi de configuració.
