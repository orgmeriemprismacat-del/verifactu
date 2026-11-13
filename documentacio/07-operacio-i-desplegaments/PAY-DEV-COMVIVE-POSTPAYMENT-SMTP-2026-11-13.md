# PAY-DEV — crons de correus de pagament

> Actualització AEAT multi-entorn: `comvive-postpayment-aeat-worker.php` és ara el mateix llançador sense arguments a DEV, TEST, PRE i PROD. A DEV manté el wrapper existent de proves; a la resta utilitza autoritzacions i logs privats independents. Vegeu `AEAT-COMVIVE-WORKER-MULTIENTORN-2026-11-13.md` abans d'activar cap altre entorn.

13/11/2026 · CURS i PACK/GRUP amb SMTP original de WEB_DEV.params.

## Comandes correctes a Comvive

Totes les tasques utilitzen PHP CLI, sense arguments, periodicitat d'un minut: * * * * *

| Finalitat | Ruta (relativa a htdocs) |
| --- | --- |
| Redsys | scripts/comvive-redsys-queue-cron.php |
| PDF fiscal | scripts/comvive-postpayment-pdf.php |
| AEAT TEST | scripts/comvive-postpayment-aeat-worker.php |
| Correu de pagament CURS | scripts/comvive-postpayment-course-mail.php |
| Rebut de pagament PACK/GRUP | scripts/comvive-postpayment-receipt-mail.php |

IMPORTANT: run-aeat-worker.php sense --send-test no envia res. Comvive PAY-DEV fa servir el nom estable comvive-postpayment-aeat-worker.php, sense arguments. Delega a comvive-postpayment-aeat-test.php, que passa --send-test internament i manté els flags i el log de DEV. No és un llançador de producció. No canviar manualment noms ni eliminar l'original.

Comandes exactes:

    php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-redsys-queue-cron.php > /dev/null
    php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-postpayment-pdf.php > /dev/null
    php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-postpayment-aeat-worker.php > /dev/null
    php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-postpayment-course-mail.php > /dev/null
    php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-postpayment-receipt-mail.php > /dev/null

No programar també run-payment-notifications.php: podria competir amb el cron de PACK/GRUP.

## Configuració privada DEV

    SIF_ENV="development"
    SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED="1"
    SIF_POSTPAYMENT_PDF_DEV_ENABLED="1"
    SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED="0"
    SIF_POSTPAYMENT_RECEIPT_SMTP_DEV_ENABLED="0"
    SIF_DEV_SMTP_TEST_RECIPIENT="<bustia-proves-autoritzada>"

Els dos flags SMTP han de passar a "1" només després de validar la bústia de QA i el perfil de WEB_DEV. En DEV, el loader activa SIF_NOTIFICATION_SMTP_ENABLED únicament amb una bústia de proves vàlida.

## Credencials i destinatari

El SMTP de CURS i PACK/GRUP recupera el mateix perfil original de la taula params de WEB_DEV: TIPUS=autentificacioPagament, amb vigència DATAI/DATAF i un únic VALOR=email|password|nom. Resol CoursePaymentLegacySmtpProfile i exigeix que la BD sigui web_dev, no producció. Transport Comvive original: prisma.cat, port 587, TLS.

No introduir contrasenyes SMTP en SIF_SMTP_* per substituir aquest perfil en DEV. No copiar-les als logs. La identitat del contacte es resol des del SIF/WEB i es comprova amb el hash del recipient. TOTS els enviaments de DEV es redirigeixen a SIF_DEV_SMTP_TEST_RECIPIENT, mai a l'alumne real.

CURS: requireix cobrament CONFIRMED, factura AEAT ACCEPTED, PDF READY privat i verificat. Si no hi ha PDF o AEAT no és ACCEPTED, conserva PENDING o requereix revisió. Les notificacions pròpies del curs no es reclamen pel cron genèric.

PACK: rebuts del pack i adjunts només si el contacte té autorització sobre la factura.
GRUP: rebut al responsable sense adjuntar les factures individuals dels participants.
Altres codis com GIFT, UC049, CURS i les còpies internes històriques queden fora del cron de PACK/GRUP.

Si SMTP és ambigu després de contactar el servidor, mantenir SENDING i resoldre des de incidències; no reintentar automàticament perquè podria duplicar el correu.

## Logs

- private/logs/postpayment-course-mail-last.json
- private/logs/postpayment-receipt-mail-last.json
- private/logs/postpayment-aeat-test-last.json
- private/logs/postpayment-pdf-last.json

La tasca pot finalitzar correctament sense correus nous. Al cron PACK/GRUP, worker_result.processed compta els correus SMTP amb ACK i SENT; al cron de CURS, el camp processed de l'script existent compta registres examinats (no necessàriament correus enviats). Per confirmar lliurament acceptat per SMTP, consultar notification_outbox.STATUS=SENT i el journal d'intents; no equiparar-ho a lliurament final a la bústia.

Consulta de només lectura:

    SELECT TEMPLATE_CODE, STATUS, COUNT(*) AS TOTAL
    FROM notification_outbox
    WHERE TEMPLATE_CODE IN (
      'COURSE_PAYMENT_CONFIRMED',
      'PACK_PAYMENT_CONFIRMED', 'PACK_RECEIPT_CONFIRMED',
      'GROUP_RECEIPT_CONFIRMED', 'RECIPIENT_SCOPED_RECEIPT_CONFIRMED'
    )
    GROUP BY TEMPLATE_CODE, STATUS
    ORDER BY TEMPLATE_CODE, STATUS;

Aquest abast NO inclou els avisos històrics interns de Gestió/Suport/Secretaria ni pagaments denegats: aquests tenen scripts comvive-course-legacy-notice-plan.php i comvive-course-legacy-notice-mail.php amb flags i cutoff independents.

## Proves

S'ha afegit sif/tests/run-uc058-comvive-receipt-mail-scope-no-db.php (perímetre SMTP i estats OFF, sense BD real). Encara s'ha de validar l'enviament real a la bústia QA a Comvive. El codi GitHub no desplega ni crea cap cron ni modifica la BD.
