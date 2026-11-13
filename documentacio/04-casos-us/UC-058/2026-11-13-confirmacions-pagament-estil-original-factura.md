# UC-058 — Correu de confirmació del pagament amb estil original i factura SIF

**Data:** 2026-11-13. **Abast:** PAY/SIF, CURS, PACK, GRUP i rebut multireceptor. **No activa enviaments.**

## Origen contrastat

- CURS: original/web/realitzaPagamentAutomatic.php, original/web/templates/dades/pagaments/dadesComanda.php i original/web/MailSMTPComvive.php.
- PACK: original/web/realitzaPagamentPackAutomatic.php.
- GRUP: original/web/realitzaPagamentGrupAutomatic.php.

L'original tenia salutació «Benvolgut/da», confirmació de matrícula, títol del curs/pack, dades de comanda en requadre blau (#e8ecf5), instruccions del campus i signatura de Departament de Formació PrisMa. El subjecte original incloïa títol, comanda i data, però els missatges del SIF no sempre conserven una data de pagament verificable; no l'inventem.

## Adaptació fiscal

| Tipus | Contingut | Factura |
| --- | --- | --- |
| CURS / USOC alumne | Comanda, títol, import, resultat, número de factura, saldo just després del cobrament, dates del curs si consten congelades i guia general de campus | PDF privat, verificat i només després de CHARGE confirmat, AEAT ACCEPTED i validació del destinatari fiscal |
| PACK | Comanda, títol, import, rebut i referències fiscals autoritzades | Una o diverses factures privades verificades i destinataris fiscalment autoritzats |
| GRUP | Rebut de la comanda al responsable, import i resultat, sense dades dels participants | No adjunta factures individuals de tercers |
| Rebut multireceptor | Comanda, import i factures atribuïbles al destinatari fiscal concret | Fins a 10 PDF verificats; per més documents, consulta pels canals fiscals autoritzats |

## Regles conservades

- SMTP: origen WEB_DEV.params, registre actiu autentificacioPagament i transport privat existent. No es dupliquen ni s'exposen credencials.
- DEV només envia a la bústia de QA configurada. El correu fiscal de CURS pot diferir del correu acadèmic; les instruccions de campus són genèriques.
- No es modifica el claim de PENDING ni els estats SENT, SENDING, FAILED; mai reintentar automàticament un SENDING ambigu.
- Els nous avisos CURS conserven DATAI/DATAF del snapshot validat, si són dates correctes; els replays preserven els camps originals, inclosa l'absència d'aquestes dates.
- No es reconstrueixen els enllaços de pagament criptogràfics de WEB; no es prometen dies d'accés al campus que no s'han verificat.
- Els missatges ja marcats SENT no es tornen a trametre. Cal registrar la revisió de codi desplegada a les evidències d'acceptació.

## FTP PAY-DEV

Publicar el conjunt de fitxers de la PR segons el manifest complet `sif/config/pay-domain-deployment.json`, amb el codi privat de `sif/` a `htdocs/` (fora de `public/`). **No n'hi ha prou amb els cinc fitxers de la correcció només visual.** Comprovar en particular:

1. `src/Service/PrismaPaymentEmailTemplate.php`, `src/Service/PaymentResguardReceiptNotice.php` i `src/Service/PaymentResguardReceiptComposer.php` — tres classes noves.
2. `src/Service/CoursePaymentNotificationService.php`, `src/Service/PackPaymentNotificationService.php`, `src/Service/GroupPaymentNotificationService.php`, `src/Service/NotificationMailComposer.php`, `src/Service/RecipientScopedReceiptMailComposer.php` i `src/Service/PrivatePaymentNotificationWorker.php`.
3. `src/Service/CourseLegacyNoticePolicy.php`, `src/Service/CourseLegacyNoticeOutboxPlanner.php` i `src/Service/CourseLegacyNoticeComposer.php` — paritat de rols CURS i mateixa plantilla corporativa per a Resguard, sense PDF fiscal.
4. `scripts/process-course-notification-outbox.php` — plantilla CURS. Els wrappers existents i els tres scripts de planificació/preflight/SMTP de CURS no han canviat, però els dos darrers requereixen configuració cron específica.

Els wrappers comvive-postpayment-course-mail.php i comvive-postpayment-receipt-mail.php i les tasques de Comvive NO canvien.

El manifest canònic `sif/config/pay-domain-deployment.json` inclou ara explícitament `src/Service/PrismaPaymentEmailTemplate.php`: comprovar que el paquet FTP generat contingui aquest fitxer nou, no només els treballadors existents. El test offline ho valida. La publicació al servidor segueix pendent de QA. La carpeta sif/private/checkout-release és la còpia de WEB checkout; no conté aquests workers privats.

## Proves i acceptació pendent

- Executar localment php sif/tests/run-uc058-original-payment-mail-template-no-db.php i php sif/tests/run-uc058-implementation-offline.php.
- Inspeccionar els JSON privats postpayment-course-mail-last.json i postpayment-receipt-mail-last.json; SUCCEEDED amb lot buit no acredita enviament.
- Cobrament nou: comprovar outbox, SENT_AT, nombre d'intents, rebut real a bústia QA i contingut.
- CURS: comprovar parcial, total, dates, PDF fiscal emès i QR, remitent i Reply-To.
- PACK: una factura, diverses factures i aïllament de destinataris.
- GRUP: correcte responsable sense factures ni dades de participants.
- Repetir cron: cap duplicació de SENT, cap replay automàtic de SENDING.

**Estat:** codi preparat en una branca, no executat contra PHP/MySQL real del hosting, SMTP ni FTP; pendent d'acceptació DEV.


## Paritat de destinataris originals: 13/11/2026

El TPV antic enviava per cada pagament acceptat **dos missatges SMTP independents**:
1. Comprador/alumne en CURS i PACK, o responsable en GRUP.
2. Còpia de Gestió a `resguard.gestio@formacio.prisma.cat`.

La liquidació d'una matrícula morosa també podia generar un **tercer avís** a Secretaria. Els cobraments denegats són un circuit diferent: comprador i Resguard, mai factura fiscal d'un cobrament inexistent.

**Canvi de codi nou, només en branca:** PACK `enqueue()` i `enqueueSharedReceipt()`, i GRUP `enqueueSharedReceipt()`, creen una segona `notification_outbox` durant la transacció fiscal. Té clau idempotent separada i `recipient_hash` fix per a Resguard; el mateix worker sense paràmetres `comvive-postpayment-receipt-mail.php` tramita ambdues notificacions i a DEV les redirigeix totes a QA. La còpia de Resguard no conté cap PDF fiscal ni noms de participants; comprova el CHARGE confirmat i el rebut d'origen abans del SMTP. Els rebuts històrics ja emesos no es reenvien ni es generen automàticament des d'un replay.

**CURS:** la còpia de Resguard es tramita mitjançant el circuit existent `COURSE_TPV_RESGUARD`. S'ha limitat la selecció de rols nous als destinataris realment documentats a `original/web/realitzaPagamentAutomatic.php` (no als extras Gestió/Suport que l'original no enviava). Aquest circuit **NO** és part del worker fiscal de curs, i necessita dues tasques Comvive independents sense paràmetres:
- `php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-course-legacy-notice-plan.php > /dev/null`
- `php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-course-legacy-notice-mail.php > /dev/null`

No habilitar les tasques fins a revisar el preflight privat `comvive-course-legacy-notice-preflight.php`, el tall temporal `SIF_COURSE_LEGACY_NOTICES_START_AT`, els opt-ins DEV `SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED` i `SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED`, la compatibilitat `WEB_DEV_SMTP_MODE=redirect` i el correu QA únic. Les credencials continuen sent les de `WEB_DEV.params / autentificacioPagament`. No s'han afegit paràmetres als crons ni s'han enviat correus.

**Condició d'acceptació:** una comanda nova CURS/PACK/GRUP en DEV ha de registrar dues notificacions per rols diferents, `SENT` i dues acceptacions independents de SMTP a QA (sense prometre lliurament final); cap tercera còpia ordinària, cap reenviament de `SENT`/`SENDING`, cap PDF de tercers en la còpia interna. Provar especialment fraccionament, PACK multifactura, GRUP multireceptor i fallades parcials de transport. La identificació fiscal de factura pot ser diferent del contacte acadèmic; el PDF només va al destinatari fiscal validat.

**Estat:** implementat en branca; NO desplegat, NO prova SMTP/DB real, NO GO PROD/PRE.

## Verificació per DS_ORDER a phpMyAdmin

El resultat real s'ha de verificar a `sif_dev.notification_outbox`, no pel nombre de correus que sembla mostrar la pàgina web. Per a una comanda nova, substituir només la referència a la consulta **de lectura**:

```sql
SELECT IDEMPOTENCY_KEY, TEMPLATE_CODE, RECIPIENT_TYPE,
       STATUS, CREATED_AT, SENT_AT, UUID_PAYMENT
FROM notification_outbox
WHERE CORRELATION_ID = 'REDSYS|123456789012'
ORDER BY ID;
```

**Esperat per comanda nova:**
- CURS/USOC: `COURSE_PAYMENT_CONFIRMED` + `COURSE_TPV_RESGUARD`, i només si escau `COURSE_TPV_MOROSITAT`.
- PACK: `PACK_PAYMENT_CONFIRMED` **o** `PACK_RECEIPT_CONFIRMED` + `PAYMENT_RESGUARD_RECEIPT`.
- GRUP: `GROUP_RECEIPT_CONFIRMED` + `PAYMENT_RESGUARD_RECEIPT`.
- Pagament per receptor: `RECIPIENT_SCOPED_RECEIPT_CONFIRMED` + `PAYMENT_RESGUARD_RECEIPT`.

Els `STATUS='PENDING'` indiquen que encara falta el worker, i `SENDING` requereix conciliació manual, no reenviament. `SENT` només significa SMTP acceptat + estat enregistrat; comprovar a més **els dos missatges diferenciats** a QA, i que només el correu fiscal autoritzat porti PDF.

Els treballadors `comvive-postpayment-course-mail.php`, `comvive-postpayment-receipt-mail.php` i `comvive-course-legacy-notice-mail.php` són actualment **DEV-only**. Per tant, aquestes comprovacions preparen una prova DEV, no impliquen pas que la còpia estigui habilitada a PRE/PROD. Fer el desplegament i l'autorització d'aquests entorns per separat després de l'acceptació.

**Criteri de configuració:** no s'introdueix una nova clau `SIF_PAYMENT_RESGUARD_EMAIL`. El correu intern és un destinatari obligatori i únic en codi (`PaymentResguardReceiptNotice::EMAIL`), compartit també pel `CourseLegacyNoticePolicy`. Així no es pot perdre la còpia per una variable absent o mal escrita. En DEV el transport substitueix el destinatari extern per la bústia QA, sense modificar la identitat de l'outbox.

## Bloqueig específic GRUP legacy — NO-GO abans de fusionar

La revisió de `RedsysGroupInvoiceService::issueOrRegisterPayment()` ha detectat una diferència de rutes:
- Si `SharedReceiptRuntimePolicy::enabled()` és cert, el worker nou crida `atomicGroupNotification()` dins la transacció i es creen les dues notificacions de GRUP.
- Si la política està desactivada, els camins `issueInvoice()` i `registerFollowUpPayment()` **no creen** la notificació de comprador/responsable ni la còpia de Resguard. No s'ha de declarar paritat global ni activar nous pagaments GRUP per aquest camí sense una implementació aprovada i validada.
- La política `SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1` és explícita i només DEV/TEST; no habilita automàticament PRE/PROD.

Un segon punt detectat s'ha corregit en aquesta PR: `RedsysPackInvoiceService` feia `PackPaymentNotificationService::enqueue()` després del commit en el camí clàssic. Ara comprador + Resguard s'encolen dins `InvoiceService::issueInvoice(..., $beforeCommit)` juntament amb la traçabilitat econòmica. El camí PACK compartit ja tenia callback transaccional.

**Fins a completar els punts anteriors i executar les proves en servidor**, el codi està preparat com a candidata de QA per CURS i PACK i per al GRUP compartit/recepció per receptor; no és una autorització per activar tots els escenaris GRUP ni enviar en PRE/PROD.
