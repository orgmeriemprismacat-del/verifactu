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

Copiar els següents fitxers de la carpeta sif/ a htdocs/ (fora de public/):

1. src/Service/PrismaPaymentEmailTemplate.php — nou.
2. src/Service/CoursePaymentNotificationService.php.
3. src/Service/NotificationMailComposer.php.
4. src/Service/RecipientScopedReceiptMailComposer.php.
5. scripts/process-course-notification-outbox.php.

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
