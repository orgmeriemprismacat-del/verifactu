# UC-014 / UC-058 · Correcció del correu de confirmació CURS (15/11/2026)

## Finalitat i origen verificat

La confirmació CURS manté els imports econòmics, el número de factura, la comanda i la data del cobrament com a dades del rebut signat i de l'outbox immutable. El canvi és exclusivament visual i de recuperació de contingut preexistent a la intenció Redsys.

Fonts del comportament original:
- `original/web/realitzaPagamentAutomatic.php`: el concepte és `$dniTitularPag . ' | ' . $titol`, no el NIF del destinatari fiscal.
- `original/web/templates/dades/pagaments/dadesComanda.php`: requadre de dades amb fons `#e8ecf5`.
- `original/web/MailSMTPComvive.php`: l'avís legal porta `atencio.usuari@formacio.prisma.cat`.

## Decisió

1. `OriginalPaymentMailTemplate::course()` situa la descripció del pagament i el resum de preu/pagat/pendent dins del requadre blau. Distingir l'import d'aquesta operació de l'acumulat. Percentatge en cèntims enters; taules HTML amb CSS inline compatibles amb clients de correu; alternativa de text.
2. `CoursePaymentMailEvidence::forConfirmed()` resol `declared_payer.document` exclusivament des del `SNAPSHOT_JSON` de la intenció Redsys, la mateixa amb `DS_ORDER`, inscripció, destinatari de facturació i cobrament confirmat verificats. El camp `mail_payer_document` només existeix en memòria; no alterar `notification_outbox`, `WEB`, `factura`, `payment_transaction` ni el snapshot.
3. Quan una intenció històrica no té `declared_payer`, mostrar `Matrícula del curs ...`. No inferir mai el DNI des de `confirmed_billing.nif`, `WEB.inscripcions.DNI` ni l'adreça de correu del comprador. Un `declared_payer` existent però malformat bloqueja la preparació del correu.
4. La signatura `OriginalPaymentMailTemplate::signature()` recupera `atencio.usuari@formacio.prisma.cat` per CURS, PACK i GRUP. No canvien els textos ni el model fiscal específic d'USOC, PACK i GRUP.

## Casos de regressió

- CURS parcial: operació 5,00 €, acumulat 36,00 €, total 80,00 €, pendent 44,00 €, barra 45 %.
- CURS complet: últim cobrament i acumulat diferenciats, pendent 0,00 €, barra 100 %.
- USOC: quota d'alumne especial, sense declarar liquidat el curs de l'entitat.
- Payer immutable diferent del destinatari fiscal; intenció històrica sense pagador; document invàlid o procedència incorrecta.
- Formats HTML i text; número de factura i data bancària; signatura compartida i accés al campus inalterats.
- Proves sense BD/SMTP: `run-uc058-course-mail-balance-payer-no-db.php`, `run-uc058-original-course-full-template-no-db.php`, `run-uc058-campus-fractions-original-no-db.php`, `run-uc058-original-corporate-signature-no-db.php`.

## Frontera operativa

No es reenvien notificacions ja enviades, no es fan reintents Redsys, no s'emet cap nova factura i no s'alteren imports. La publicació a PAY-DEV/TEST/PRE/PROD requereix el desplegament normal dels fitxers i la comprovació E2E d'un nou correu. Sense prova SMTP real no es pot afirmar que el nou HTML s'hagi enviat.
