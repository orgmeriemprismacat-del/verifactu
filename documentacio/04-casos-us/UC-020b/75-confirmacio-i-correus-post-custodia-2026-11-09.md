# UC-020b · Recuperació de la confirmació i dels correus de l'original (09/11/2026)

## Problema verificat

Al WEB-DEV la matrícula documental 125316 queda en `SIF_OPERATION_STAGED`. Després de pujar i verificar el document, el navegador només obria el modal «Document rebut per revisar» i no navegava. No s'havia rebut cap correu perquè el writer UC020b retorna `mail_sent=false` i la resposta `notificationSent=false`: no estava connectat al mailer original.

A `original/web/js1619773569/mostrarInscripcions.min.js` (2252–2303) es feia `window.location.replace(urlConf)` en acabar; el correu es gestionava en `original/web/ajax/enviarInscripcio.php` (358–400 i 466–505), amb la plantilla `original/web/templates/inscripcions/enviamentInscripcioAmbDescompte.php`: el document es revisava abans de reservar plaça i oferir pagament. Les credencials WEB vigents es llegeixen de `params.autentificacioInscripcioCopiaInscripcionsFormacio` per inscripcions, i `params.autentificacioInscripcio` per Secretaria/alumne.

## Implementació

1. `web/public/ajax/uc020b-submeter-justificant.php` continua exigint `STORAGE_STATUS=READY` i SHA-256 exacte en SIF. **Només després d'aquesta comprovació** activa el circuit de tres avisos i concedeix una sessió breu (30 minuts) per a la pàgina WEB de confirmació. Qualsevol error de notificació o de sessió no converteix el document en no rebut.
2. `web/app/inc/Uc020bPendingConfirmationSession.php`: sessió pròpia `PRISMA_UC020B`, cookie Secure/HttpOnly/SameSite i Path restringit, sense `requestToken`, dades personals ni token de pagament. La pàgina `web/public/pagina_confirmacio_descompte_pendent.php` denega accés sense sessió i declara **pendent de verificació**; no informa d'import pagable, reserva, factura o descompte aprovat.
3. `web/public/.htaccess` ruteja `/inscripcions/confirmacio-pendent/` per WEB-DEV abans del wildcard d'inscripcions. `web/public/js1619773569/mostrarInscripcions.min.js` redirigeix a aquesta ruta exacta amb `PrismaPay.webUrl()` després del segon ACK; el flux ordinari amb token UC107 continua anant a PAY `/confirmacio/`. Si la sessió no s'ha pogut crear, conserva el modal existent.
4. `web/app/inc/Uc020bDocumentReadyNotifier.php`: valida el rebut WEB original i l'estat `VALID_DESC=0`, i crea 3 entrades idempotents: `STUDENT` (alumne), `SECRETARIA` (resguard.secretaria@formacio.prisma.cat) i `INSCRIPCIONS` (inscripcions@formacio.prisma.cat). Les tres es poden reclamar només una vegada amb CAS. No incorpora el tipus documental 5–8, justificants, DNI ni URL de pagament en el correu.
5. Per a `INSCRIPCIONS` reutilitza el remitent `inscripcions@formacio.prisma.cat` i `params.autentificacioInscripcioCopiaInscripcionsFormacio`; per a `STUDENT` i `SECRETARIA`, `params.autentificacioInscripcio`. `MailSMTPComvive` manté l'aïllament DEV: `mock` sense enviament, `redirect` a la bústia `WEB_DEV_SMTP_TEST_RECIPIENT`, `sink` a loopback. L'acceptació SMTP no prova lliurament final.
6. `web/database/migrations/2026_11_09_uc020b_document_ready_notifications.sql` crea l'outbox privat de 3 destinataris per matrícula (PK composta `ID_INSC,RECIPIENT_KIND`). `SENDING`/ `REVIEW_REQUIRED` bloquegen reintents automàtics davant resultats incerts. No s'envia cap correu abans de la confirmació de custòdia.

## Desplegament i dependències (Comvive, sense Bash)

**WEB-DEV** (camins relatius a `htdocs/`):
- `public/.htaccess`
- `public/pagina_inscripcions.php` (versió JS actualitzada)
- `public/pagina_confirmacio_descompte_pendent.php`
- `public/js1619773569/mostrarInscripcions.min.js`
- `public/ajax/uc020b-submeter-justificant.php`
- `app/inc/Uc020bPendingConfirmationSession.php`
- `app/inc/Uc020bDocumentReadyNotifier.php`

El manifest de code release `sif/config/pay-domain-deployment.json` incorpora els tres nous components WEB i evita ometre'ls en una publicació completa.

**Migració manual via phpMyAdmin:** revisar i aplicar la migració només a `web_dev` amb permisos d'administració; comprovar taula InnoDB i unicitat abans de prova. La migració no és una ordre d'enviament SMTP. Les peticions que ja hagin confirmat `READY` abans del desplegament no enviaran retroactivament correus; cal recuperar-les per procés de Secretaria, mai fent una matrícula nova.

**Prova DEV:** conservar `WEB_DEV_SMTP_MODE` conegut. Amb `mock`, cap correu real arribarà (3 registres `MOCKED`). Amb `redirect`, els tres destinataris lògics es redirigeixen a la mateixa bústia de prova, mai a l'alumne real. No mostrar SMTP credentials, tokens ni adjunts al navegador o als logs.

**Proves requerides**: `node web/tests/uc020b_original_confirmation_mail_contract.test.cjs`, `php -l` dels PHP modificats, prova HTTP d'un sol cas idempotent en WEB-DEV; verificació de les files `SENT`/`MOCKED` i del POST-redirect-GET sense PAY; cap enviament de correu real a alumnat sense aprovació. Les proves del servidor i la migració encara no s'han executat des del repo.

## Reconciliació de notificacions (només SELECT)

```sql
SELECT ID_INSC,RECIPIENT_KIND,STATUS,ATTEMPTED_AT,ACCEPTED_AT,LAST_ERROR_CODE
FROM web_dev.uc020b_document_ready_notification
WHERE ID_INSC=125316
ORDER BY RECIPIENT_KIND;
```

`SENDING` indica resultat de SMTP possiblement incert: **no passar-lo a PENDING ni reenviar-lo sense contrastar el registre de la bústia de proves**. `SENT` indica només acceptació SMTP; `MOCKED` no ha enviat res. Si no hi ha files perquè el codi s'ha desplegat després de l'ACK original, no executar una inscripció nova per generar-les.

**Decisió:** `DEC-UC020B-CONFIRMACIO-AVISOS-2026-11-09-01`, complementa `DEC-UC020B-PROVA-DOCUMENTAL-MATRICULA-2026-11-03-01`.

**Estat:** implementat en branca; pendent de lint/proves dirigides, CI, MySQL8, SMTP real, publicació FTP i verificació funcional. No és GO per activar pagament, reserva ni producció.
