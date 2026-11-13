# UC-058 — Confirmació de pagament original PrisMa + còpia automàtica BCC

**Revisió:** 13/11/2026. **Estat:** proposta implementada en PR #1747, no publicada ni validada amb SMTP real.

## Decisió de funcionament

Cada missatge **de pagament Redsys confirmat** és un únic enviament SMTP fet pel seu **worker de sempre**:

- `To`: contacte autoritzat i confirmat de la compra (CURS/USOC, PACK, responsable GRUP o receptor fiscal de l'operació).
- `BCC`: **`resguard.gestio@formacio.prisma.cat`**, adreça interna fixa i obligatòria de PrisMa.
- Un sol `send()`, `Message-ID`, registre d'outbox i intent de lliurament. La còpia **no** genera un segon worker, una segona factura, un cobrament ni una segona notificació d'outbox.
- `BCC` s'oculta al destinatari principal. La còpia és literal: el mateix assumpte, cos i **adjunts que s'hagin autoritzat per al destinatari principal**. La bústia interna de Resguard ha de tenir accés restringit a Gestió, perquè també custodiarà el PDF fiscal quan l'original l'adjunti.
- Si el destinatari principal és precisament Resguard, es fa servir una sola adreça `To`, sense duplicar-la a `BCC`.
- La política `PaymentResguardCopyPolicy::EMAIL` és única i fixa; no hi ha cap variable opcional de `runtime-secrets` que pugui deixar la còpia en blanc o redirigir-la.

**A DEV:** es conserva la política existent de redirecció a `SIF_DEV_SMTP_TEST_RECIPIENT`. El client i Resguard no reben correu real. Per evitar dos destinataris QA idèntics, s'envia **un sol correu a QA** que mostra el `To` previst i indica el `BCC` que hi haurà en PRE/PROD. Les proves de codi comproven aquesta destinació, però una prova amb QA no acredita el lliurament final a Resguard.

## Circuit i responsables

| Correu original | Worker existent | BCC automàtic |
| --- | --- | --- |
| CURS / USOC alumne — `COURSE_PAYMENT_CONFIRMED` | `scripts/comvive-postpayment-course-mail.php` → `process-course-notification-outbox.php` | `PaymentResguardCopyPolicy::bccForEnvironment()` + PHPMailer `addBCC()` |
| PACK — `PACK_PAYMENT_CONFIRMED` / `PACK_RECEIPT_CONFIRMED` | `scripts/comvive-postpayment-receipt-mail.php` | `PrivatePaymentNotificationWorker` + `NotificationPhpMailerTransport` |
| GRUP — `GROUP_RECEIPT_CONFIRMED` | el mateix worker de rebuts | igual |
| Pagament per receptor — `RECIPIENT_SCOPED_RECEIPT_CONFIRMED` | el mateix worker de rebuts | igual |
| Compra REGAL — `GIFT_PAYMENT_CONFIRMED`, quan el seu circuit estigui actiu | worker privat genèric `run-payment-notifications.php` | mateixa política; no s'activa REGAL per aquesta PR |

Els altres avisos (denegació bancària, morositat liquidada, notificacions acadèmiques) **no són còpies d'un pagament acceptat**. Conserven el seu circuit; no s'ha de programar `comvive-course-legacy-notice-plan.php` ni `comvive-course-legacy-notice-mail.php` per obtenir la còpia de Resguard d'un cobrament. `CourseLegacyNoticePolicy` i el planificador ja no creen cap avís `COURSE_TPV_RESGUARD` de pagament acceptat, perquè ocasionaria duplicats.

## Fiscalitat, SMTP i idempotència

La factura del destinatari principal es valida amb les comprovacions existents de receptor fiscal, estat AEAT i custòdia PDF; aquesta PR no les relaxa. En GRUP, si el missatge al responsable no té dret a factures individuals, tampoc no se n'adjuntaran a la còpia oculta. La bústia Resguard rep únicament el que el worker ja ha autoritzat al destinatari principal.

L'outbox conserva els estats `PENDING`, `SENDING`, `SENT`, `FAILED` i la política de no reenviar un `SENDING` ambigu. L'operació SMTP amb còpia BCC és **una sola**, i una excepció o timeout es concilia com abans, sense fer un segon intent silenciós. `SENT` acredita acceptació SMTP registrada, no lliurament final a cada bústia.

Les credencials SMTP originals continuen a `WEB_DEV.params`, tipus `autentificacioPagament`, per als workers Comvive de CURS i PACK/GRUP. No es copia ni publica cap contrasenya a Git ni es substitueix el transport.

El PACK clàssic tenia un problema addicional: s'encolava la notificació del comprador després del commit fiscal. Ara `RedsysPackInvoiceService` encola **la notificació principal única** dins del callback `beforeCommit` d'`InvoiceService`, sense cap segona outbox de Resguard.

## Fitxers del desplegament PAY/SIF

Comprovar que el manifest `sif/config/pay-domain-deployment.json` inclogui les rutes:

- `src/Service/PaymentResguardCopyPolicy.php` i `src/Service/PrismaPaymentEmailTemplate.php` (nous).
- `scripts/process-course-notification-outbox.php`, `src/Service/PrivatePaymentNotificationWorker.php`, `src/Service/NotificationPhpMailerTransport.php`.
- `src/Service/NotificationMailComposer.php`, `src/Service/RecipientScopedReceiptMailComposer.php`, `src/Service/CoursePaymentNotificationService.php`.
- `src/Service/RedsysPackInvoiceService.php`, `src/Service/CourseLegacyNoticePolicy.php`, `src/Service/CourseLegacyNoticeOutboxPlanner.php`.

No existeixen ja en aquesta PR `PaymentResguardReceiptNotice.php` ni `PaymentResguardReceiptComposer.php`. No cal afegir crons nous ni canviar els wrappers existents. No s'ha desplegat res a servidor.

## Proves abans de fusionar o publicar

1. Executar `php -l` als PHP modificats i `php sif/tests/run-uc058-implementation-offline.php` amb PHP real. El test específic de BCC és `sif/tests/run-uc058-mandatory-resguard-bcc-no-db.php`.
2. A DEV, validar `SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED`, `SIF_POSTPAYMENT_RECEIPT_SMTP_DEV_ENABLED`, la bústia QA i `autentificacioPagament` sense mostrar credencials. Fer proves de CURS complet/parcial, USOC, PACK, GRUP i cobrament per receptor fiscal.
3. En una operació nova, consultar només els registres d'outbox de la comanda (substituir l'ordre):
   ```sql
   SELECT IDEMPOTENCY_KEY, TEMPLATE_CODE, RECIPIENT_TYPE, STATUS, SENT_AT
   FROM notification_outbox
   WHERE CORRELATION_ID = 'REDSYS|123456789012'
   ORDER BY ID;
   ```
   **Esperat:** una sola notificació de confirmació per receptor/operació (i possibles altres avisos legals diferents), **no** una fila específica per a Resguard. El `BCC` és un destinatari SMTP del mateix enviament, no un segon registre.
4. Confirmar en el missatge QA el destinatari principal previst, el `BCC` intern previst i el PDF únicament quan el destinatari fiscal principal està autoritzat. Un segon cron no ha de duplicar `SENT`.
5. Verificar en un entorn SMTP autoritzat amb capturador de destinataris d'envelope que hi ha dos `RCPT TO` (original i Resguard) i un únic `DATA`/Message-ID; en DEV redirect hi ha només QA. També comprovar recipient=Resguard, fallada de connexió, timeout ambigu i outbox `SENDING`.

**NO-GO fins a validar:** encara no s'ha verificat PHP natiu, MySQL/SMTP/Redsys ni el desplegament Comvive en aquesta PR. Els wrappers actuals de correu Comvive són DEV-only: PRE/PROD exigeixen una autorització i una adaptació de desplegament independents. La ruta GRUP legacy sense `SharedReceiptRuntimePolicy` activat no produïa notificacions en el codi revisat; aquest problema preexistent continua bloquejant declarar que *tots* els fluxos GRUP són operatius.
