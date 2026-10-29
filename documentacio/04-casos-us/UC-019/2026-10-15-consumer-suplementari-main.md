# UC-019 — Reconciliació selectiva de notificacions de pagament (15/10/2026)

**Estat:** CANDIDATA OPEN/DRAFT; no provada amb MySQL ni SMTP real; no desplegada.
**Base revisada:** main d3a7f647770f2b9995502af99eb3f537f4d0399d. **Origen:** PR #841, conservada sense merge.

## Propietat única del transport

Main ja té el runner de CURS (sif/scripts/process-course-notification-outbox.php) i el vendor PHPMailer SIF. Aquestes dues peces **es conserven**. El nou runner privat **només consumeix** PACK_PAYMENT_CONFIRMED, PACK_RECEIPT_CONFIRMED i GIFT_PAYMENT_CONFIRMED. No pot reclamar COURSE_PAYMENT_CONFIRMED. Els correus de reserva/bescanvi de REGAL continuen sent responsabilitat de WEB/API signada; cap cutover nou.

No modifica els productors de GRUP, USOC o TALLER, ni presenta aquests canals com a notificacions executables.

## Front de persistència i recuperació

Es conserven les taules i serveis d'outbox de main. El consumer comprova el hash del destinatari contra la BD WEB/legacy i el pagament SIF CHARGE/CONFIRMED vinculat per DS_ORDER. Per a compra REGAL requereix una factura fiscal referenciada. Un adjunt PDF només surt de factura_documents PDF READY, custòdia privada i hash SHA-256 verificat.

El claim canònic precedeix SMTP; SENT només després de l'acceptació del servidor. Timeout, caiguda després de SMTP 250 o persistència fallida mantenen l'enviament ambigu SENDING: mai reintentar automàticament. Document no READY: continuar PENDING i ajornar cinc minuts amb horari Europe/Madrid. Reencua administrativa només quan tots els intents previs són FAILED/PRE_SEND_CONFLICT inequívocament anteriors al handoff. Conciliació manual de SMTP acceptat amb evidència externa no envia un segon missatge.

## Compatibilitat main i DEV

S'utilitzen els secrets vigents SIF_SMTP_HOST, SIF_SMTP_PORT, SIF_SMTP_ENCRYPTION, SIF_SMTP_USERNAME, SIF_SMTP_PASSWORD, SIF_SMTP_FROM_EMAIL, SIF_SMTP_FROM_NAME, SIF_SMTP_REPLY_TO. Reutilitzar sif/vendor/phpmailer/src ja integrat. En DEV, destinatari obligatori SIF_DEV_SMTP_TEST_RECIPIENT: si manca, transport bloquejat; en TEST, SMTP real prohibit. Cal --send-real i SIF_NOTIFICATION_SMTP_ENABLED=1 per activar qualsevol transport; PRE/PROD requereixen també SIF_NOTIFICATION_ALLOW_PRODUCTION=1. Per defecte, dry-run sense modificació d'outbox ni correu.

SIF_DB_* i SIF_LEGACY_DB_* són credencials independents per entorn. Set fitxers de runtime nous consten en el manifest FTP main preservat, sif/config/pay-domain-deployment.json. No hi ha secrets, flags activats ni cron instal·lat.

## Proves i gates de GO

- Executar php sif/tests/run-uc019-supplemental-pure.php: comprovació estructural sense BD, xarxa o SMTP.
- Executar php sif/tests/run-payment-notification-tests.php en sif_test* local estrictament aïllada, amb pdo_mysql i mbstring. El test harness esborra dades del sif_test*, MAI dades DEV/PRE/PROD.
- Proves amb transport fake: dos workers, dos PDO, timeout, acceptació abans de caiguda, PDF pendent→READY, emblema de cobrament PACK, compra REGAL diferenciada, dry-run, reintents i conciliació. No envia cap correu real.
- Verificar generador FTP main, scripts/build-pay-dev-overlay.cjs, sense publicar el paquet.
- Prova E2E PAY→outbox→PDF→SMTP capturat en DEV/TEST, amb una sola propietat per plantilla i cap correu a alumnes reals.
- Pendència independent i important: RedsysGiftInvoiceService::issueSnapshot executa issueInvoice abans de giftNotifications->enqueue. Cal garantir recuperació idempotent del productor quan hi hagi factura però encara no outbox; el consumer no resol aquest interval per si sol.

**NO-GO merge/FTP/SMTP PRE/PROD** fins a evidències d'execució i paritat. GitHub Actions no ha acreditat tests MySQL mentre retorni failure amb steps=[]; documentar-ho com a bloqueig d'infraestructura, no com a PASS.
