# Auditoria dels correus enviats des dels workers: botó TPV, transferència i text pla

**Data:** 2026-11-16  
**Decisió aprovada:** [DEC-MAIL-PAGAMENT-CTA-TEXT-2026-11-16-01](../../00-control/01-governanca/DEC-MAIL-PAGAMENT-CTA-TEXT-2026-11-16-01.md)  
**Implementació candidata:** PR #1842, branca `feat/payment-mail-buttons-alt-2026-11-16`  
**Abast verificat:** codi del repositori `main` i correccions candidates sobre `main`. No és una inspecció de la configuració efectiva dels crons, del servidor Comvive ni de correus reals.

## Contracte de presentació

- **Quan un missatge ofereix pagament TPV i transferència:** mostrar dues opcions diferenciades, un botó HTML «Pagar amb targeta» amb l'`href` original complet, i els dos comptes/beneficiaris i referència bancària originals.
- **Quan un missatge només recorda un pagament pendent:** mostrar una crida a l'acció concisa sense afegir comptes ni mètodes no previstos pel missatge original.
- **MIME text/plain:** escriure-hi literalment l'enllaç complet autoritzat, encara que l'HTML mostri el botó; no confiar només en `strip_tags` ni eliminar l'`href`.
- **Quan no hi ha una URL autoritzada o no resta import pendent:** no afegir-ne cap, incloses validacions documentals/novell pendents, denegacions amb retorn encara no disponible, cobraments confirmats, rectificacions, factures i avisos administratius.
- **Seguretat:** conservar identitat del pagador, decisió SIF, TTL/token, domini PAY verificat, estat d'outbox, destinatari i polítiques SMTP. No incloure la URL/token en diagnòstics o registres.

## Matriu de traçabilitat — workers i emissors

| Worker / entrada | Emissor HTML/text | Pot incloure enllaç per pagar? | Estat candidata |
| --- | --- | --- | --- |
| `comvive-usoc-secretary-notifications.php` → `process-usoc-secretary-notifications.php` | `UsocSecretaryNoticeMail` → `DiscountValidationEnrollmentMailComposer` | Sí, aprovat/denegat amb oferta vàlida | Botó + transferència; `text/plain` complet |
| `comvive-discount-evidence-notices.php` → `process-discount-evidence-notices.php` | `DiscountEvidenceNoticeMessageFactory` → compositor compartit; avís històric sense pagament separat | Només en cas habilitat; v1 històric no | Botó + transferència quan aplica |
| `comvive-novice-secretary-notifications.php` → `process-uc111-secretary-outbox.php` | `NoviceSecretaryNotificationTemplate` → compositor compartit | Només si hi ha accés autoritzat i saldo | Botó + transferència quan aplica |
| `comvive-postpayment-denied-mail.php` | `RedsysDeniedPaymentNoticeComposer` → `OriginalPaymentMailTemplate::denied()` | Sí, enllac RETRY autoritzat; si és intern/preview pot faltar | **Corregit**: dos miralls PAY + compositor; text complet |
| `comvive-course-legacy-notice-mail.php` | `NotificationMailComposer` / `CourseLegacyNoticeComposer` | Avisos interns/resguard; plantilla denegada reutilitzada quan correspon | Camí compartit auditat; cap opció nova inventada |
| `comvive-postpayment-course-mail.php` → `process-course-notification-outbox.php` | `OriginalPaymentMailTemplate::course()` | Sí, continuació fraccionada de CURS no-USOC | **Corregit**: botó de continuació; URL completa en `text/plain` |
| `comvive-postpayment-receipt-mail.php` / `run-payment-notifications.php` | `NotificationMailComposer` → `OriginalPaymentMailTemplate::pack/group()` | Rebut ja confirmat, sense nova instrucció de cobrament | No aplica; conservar contingut i PDFs |
| `process-uc002-manual-receipt-notice.php` | `ManualCourseReceiptMailComposer` | Rebut manual confirmat | No aplica |
| `run-refund-notifications.php` | `RefundRegistrationNotificationComposer` | Devolució, no ordre de pagament | No aplica |
| `process-uc090-notifications.php` i `process-uc090-family-notifications.php` | `LateDiscountNotificationMessage` i compositor familiar | Decisió/liquidació de crèdit, sense token de pagament | No aplica |
| `comvive-aeat-incident-mail.php` | `AeatIncidentMailNotifier` | Avís operatiu AEAT | No aplica |
| `process-uc111-secretary-outbox.php` | Mateixa cadena NOVICE | Només si no hi ha validacions pendents | Mateixa presentació SIF |
| `run-document-worker.php`, `comvive-postpayment-pdf.php`, `comvive-postpayment-aeat-worker.php` | PDFs / AEAT, no correu amb opcions de pagament | No | Fora d'abast, sense canvis |

Aquest inventari identifica **famílies de correu** i punts d'entrada rellevants; no acredita que tots els cron jobs siguin presents/activats al hosting ni que versions històriques fora del repositori hagin estat retirades.

## Defectes observats al codi de main abans d'aquesta candidata

1. El worker de denegacions llegeix `sif/private/checkout-release/templates/dades/pagaments/missatgeTextManeresPagar{,2}.php` i no la plantilla WEB publicada. Aquesta còpia encara ensenyava `[URL_PAGAMENT]` com a text visible i feia servir l'antic llistat.
2. El compositor de denegacions exigia literalment `TRANSFERÈNCIA o INGRÉS BANCARI:` i un `<a>` que mostrava la URL com a text. Si només es substituïa la plantilla, fallava la validació del missatge. S'actualitzen conjuntament el parser, la previsualització sense token i l'`AltBody` per conservar el URL íntegre.
3. El recordatori de pagaments posteriors de CURS mostrava `$continueUrl` íntegra dins de l'HTML. Ara enllaça un botó i manté la URL en text pla.
4. La conversió de l'HTML a text pla del SIF no separava etiquetes `<td>`, `<tr>` i `<table>`. Es millora la llegibilitat dels comptes bancaris, sense alterar-ne el contingut.
5. Les dues còpies PAY de les plantilles no estaven sincronitzades amb la candidata de WEB. S'han actualitzat totes dues i recalculat les dues entrades SHA-256 del manifest de PAY; la resta del manifest queda intacta. Abans d'aquest canvi, les dues entrades indicaven hashes diferents dels blobs actuals de `main`, que no es donen per validades globalment.

## Fitxers de codi de la candidata

- `sif/src/Service/DiscountValidationEnrollmentMailComposer.php` i `sif/templates/mail/discount-validation/payment-instructions.php`.
- `sif/src/Service/OriginalPaymentMailTemplate.php` per als dos circuits d'UC-058/denegacions.
- `sif/private/checkout-release/templates/dades/pagaments/missatgeTextManeresPagar.php` i `missatgeTextManeresPagar2.php`, més dues entrades al `release-manifest.json`.
- `web/app/templates/dades/pagaments/missatgeTextManeresPagar.php` i `missatgeTextManeresPagar2.php`.
- `web/app/inc/PaymentMailAltBody.php`, `web/app/MailSMTP.php` i `MailSMTPComvive.php`.

## Proves regressives preparades

```sh
php sif/tests/run-discount-validation-original-mail-pure.php
php sif/tests/run-uc058-denied-original-mail-no-db.php
php sif/tests/run-uc058-course-mail-balance-payer-no-db.php
php sif/tests/run-payment-mail-worker-template-sync-no-db.php
php web/tests/payment_mail_alt_body_no_db.php
```

Comprovacions dels tests: token complet a l'`href` HTML sense exposar-lo com a text visible, token complet al `text/plain`, compte CaixaBank/BBVA i conceptes conservats, cap URL inventada sense autorització, sincronització WEB↔PAY, dues entrades SHA-256 correctes, hosts PAY permesos i cap duplicació del token a l'alternativa de text.

**Resultats realment acreditats a la branca:** comparació de blobs de les dues plantilles WEB↔mirall PAY idèntics; cada entrada SHA-256 coincideix amb el hash calculat dels continguts nous. **Execució PHP real de la suite sobre el checkout complet: pendent.** No s'ha connectat ni MySQL ni SMTP ni Redsys. No hi ha enviaments reals ni validació visual de Gmail/Outlook/mòbil.

## Desplegament i QA pendent

1. Integració revisada de la PR a `main` (encara no autoritzada), sense assumir cap FTP implícit.
2. Pujar selectivament les plantilles i compositors del SIF/PAY i WEB als seus camins respectius. El manifest s'ha de pujar coherent amb les dues còpies privades.
3. Verificar una notificació USOC/descompte/novell, una denegació CURS/PACK/GRUP i una confirmació de fracció CURS, inspeccionant separadament les parts MIME HTML i text.
4. Comprovar destinataris/còpies, import, referències bancàries i enllaç de pagament de la matrícula real sense executar pagaments duplicats.
5. Verificar les polítiques de QA `SIF_DEV_SMTP_TEST_RECIPIENT` / `WEB_DEV_SMTP_TEST_RECIPIENT`; no obrir SMTP real ni utilitzar adreces d'alumnat de PROD per provar en DEV.
6. Comparar el manifest complet i l'estat dels crons/dependències instal·lats: l'auditoria de codi no certifica tota la release.

**Estats independents:** DOCUMENTAT sí; IMPLEMENTAT en PR sí; PROVAT (PHP/SQL/SMTP) pendent; VERIFICAT al hosting pendent; DESPLEGAT no.
