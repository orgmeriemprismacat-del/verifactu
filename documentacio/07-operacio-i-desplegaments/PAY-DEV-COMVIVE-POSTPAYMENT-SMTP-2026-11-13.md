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

## Reparació 16/11/2026 — correus PACK/GRUP originals, també UC-088 per receptor fiscal

El cobrament de prova `982986993600` va deixar una notificació
`RECIPIENT_SCOPED_RECEIPT_CONFIRMED` amb `CREATED_AT=16:05:01`,
`SENT_AT=16:12:01`. No era la plantilla `PACK_RECEIPT_CONFIRMED`:
`RecipientScopedReceiptMailComposer` enviava «Confirmació del rebut»,
sense la confirmació antiga de matrícula. Els JSON de Comvive revisats a
15:08Z i 15:28Z deien `selected=0/processed=0`, que no certifica cap
enviament ni prova que no hi hagués una fila ajornada per document.

**S'han separat els rols del codi original WEB:**

- **Receptor fiscal confirmat:** conserva `RECIPIENT_SCOPED_RECEIPT_CONFIRMED` i les
  comprovacions de receptor/factura/PDF; ara rep la presentació original
  PACK/GRUP (títol, comanda, data i hora Redsys signades, concepte amb document
  declarat, cursos i dates disponibles, indicacions de campus, saldo només si
  el snapshot permet càlcul exacte i firma completa).
- **Gestió:** correu administratiu propi amb remitent/reply de perfil SMTP
  autoritzat i destinatari original `gestio@prisma.cat`, amb el resum TPV.
- **Resguard:** manté la còpia BCC de la mateixa confirmació i mateix PDF,
  amb l'autorització `SIF_POSTPAYMENT_RESGUARD_NONPROD_ENABLED` per no
  filtrar dades reals des de DEV. NO generar un segon cobrament ni un
  segon correu fiscal competidor.
- **Secretaria:** `secretaria@prisma.cat` només si un estat `M` anterior i
  un saldo completament liquidat es poden acreditar amb el snapshot congelat,
  la quantitat confirmada i imports exactes. En casos no demostrables,
  no fabricar un avís de morositat resolta.
- **Contacte original separat:** quan la compra UC-088 té un receptor fiscal
  diferent, es pot enviar un rebut sense factures de tercers a la persona
  matriculada (PACK amb correu únic de tots els cursos) o responsable GRUP,
  sempre que el contacte estigui congelat en l'intent i sigui inequívoc.

### Activació i recuperació

La nova font és `ConfirmedPaymentExtraMail` i les seves tres plantilles són
`TPV_PAYMENT_GESTIO_CONFIRMED`, `TPV_DEBT_SECRETARIA_CONFIRMED` i
`TPV_ORIGINAL_CONTACT_CONFIRMED`. **No cal cap cron nou:** entren al mateix
`comvive-postpayment-receipt-mail.php` en un batch limitat, amb SMTP de
`WEB_DEV.params.autentificacioPagament`.

La creació d'aquests rols és **OFF per defecte**:

    SIF_POSTPAYMENT_POSITIVE_EXTRA_NOTICES_ENABLED="0"

Després de revisar els missatges sintètics en QA, posar `"1"` únicament
en el runtime de l'entorn aprovat. Les files es creen dins el mateix
COMMIT fiscal **només en la primera liquidació** (`idempotency_reused=false`).
Un SAVEPOINT privat aïlla els avisos opcionals: una fallada de preparació
reverteix només aquestes noves notificacions i deixa una incidència al log,
sense tornar a registrar el CHARGE; si el rollback del SAVEPOINT és incert,
l'operació queda bloquejada per protegir la integritat de la transacció.
Un replay d'un cobrament antic/SENT **no pot encolar una notificació
retroactiva**. No modificar manualment l'outbox ni reenviar el DS_ORDER
de prova. **Aquest productor nou només està habilitat en SIF_ENV=development:** PRE/PROD
no generen aquests tres tipus fins que se'n faci una integració i política
SMTP específiques. DEV continua redirigit exclusivament a QA.

El worker torna a comprovar PDF pendent **cada minut**, no cada cinc.
El log privat `private/logs/postpayment-receipt-mail-last.json` conserva
`selected`, `processed`, `pending`, `deferred`, `inflight` i
`failed_existing` (comptadors, sense destinataris ni PII).
`BATCH_DEFERRED` amb `processed=0` indica correus pendents ajornats;
`BATCH_REVIEW` assenyala `SENDING` ambigu, `FAILED` o error.
`SENT` només acredita ACK SMTP i estat SIF; mai recepció final.

### Comprovació SQL només lectura

```sql
SELECT TEMPLATE_CODE, STATUS, COUNT(*) AS TOTAL,
       MIN(CREATED_AT) AS PRIMERA_CREACIO,
       MAX(SENT_AT) AS DARRER_SMTP_ACK
FROM notification_outbox
WHERE TEMPLATE_CODE IN (
  'PACK_PAYMENT_CONFIRMED', 'PACK_RECEIPT_CONFIRMED',
  'GROUP_RECEIPT_CONFIRMED', 'RECIPIENT_SCOPED_RECEIPT_CONFIRMED',
  'TPV_PAYMENT_GESTIO_CONFIRMED', 'TPV_DEBT_SECRETARIA_CONFIRMED',
  'TPV_ORIGINAL_CONTACT_CONFIRMED'
)
GROUP BY TEMPLATE_CODE, STATUS
ORDER BY TEMPLATE_CODE, STATUS;
```

Prova offline: `php sif/tests/run-uc058-positive-pack-group-original-mail-no-db.php`
i `php sif/tests/run-uc058-comvive-receipt-mail-scope-no-db.php`.
Aquesta revisió és de codi; sense executar Comvive/SMTP, PHP real, MySQL8,
Redsys TEST o comprovar-ne el desplegament per FTP no es pot afirmar
l'enviament real dels nous rols.
