# DEC-UC058-CORREU-IMMEDIAT-DENEGAT-2026-11-15-01 — Avís immediat de pagament bancari denegat

> **SUPERADA PER [DEC-UC058-WORKER-DENEGATS-2026-11-15-02](DEC-UC058-WORKER-DENEGATS-2026-11-15-02.md).** La responsable ha aprovat expressament separar els avisos negatius en un worker únic CURS/PACK/GRUP. La implementació post-ACK descrita a continuació és **històrica**, s'ha retirat de la PR #1801, no és el comportament acordat ni s'ha desplegat. Es conserva només per traçabilitat.

**Data:** 15/11/2026
**Estat:** ACORDADA funcionalment per la responsable («quan el pagament registra un error ... enviar un correu directament a l'alumne i a resguard.gestio@formacio.prisma.cat»).
**Relació:** complementa `DEC-UC058-LEGACY-SMTP-I-AVISOS-2026-11-10-01` i manté la prohibició de fer SMTP dins la transacció bancària o abans de respondre Redsys. La petició de missatge immediat preval, dins el perímetre acotat, sobre la periodicitat de correu per cron.
**Abast implementat en la candidata:** només `SOURCE_TYPE=CURS`, PAY-DEV, resultat bancari final, signat, coherents `DS_ORDER` / `IDPAG` / import, amb absència de `CHARGE` i factura. Destinataris immediats: comprador congelat `inscription.CORREU` i `resguard.gestio@formacio.prisma.cat`. Gestió manté la seva notificació independent mitjançant el cron actual.

## Raonament i alternatives

No s'accepta posar `MailSMTPComvive()`, `mail()` o `PHPMailer::send()` dins de `RedsysCallbackService::receiveAuthorizedCallbackInTransaction()`: Redsys no ha d'esperar el transport SMTP; una incidència SMTP no ha de desfer/duplicar el registre bancari ni comportar un segon càrrec.

**Implementació seleccionada:** `callback.php` conserva la custòdia de signatura, la transacció idempotent i el seu ACK JSON. Un cop s'ha alliberat el lock bancari i `JsonResponse::send()` ha respost, només si PHP-FPM disposa de `fastcgi_finish_request()`, es continua en el mateix procés en segon pla de la resposta HTTP. Un servei dedicat:
1. Reconsulta `sif_dev` la denegació definitiva i signada, amb import original, `SOURCE_TYPE='CURS'`, sense `CHARGE` ni enllaç fiscal.
2. Encola **abans d'SMTP**, en una transacció independent, dues notificacions amb les claus idempotents de les plantilles ja aprovades.
3. Resol el perfil SMTP original de `web_dev.params.autentificacioPagament` en lectura, amb redirecció DEV obligatòria a `SIF_DEV_SMTP_TEST_RECIPIENT`.
4. Invoca `PrivatePaymentNotificationWorker::processOne()` individualment per UUID amb `claim` / `SENDING` / `SENT` / `notification_delivery_attempt`. Dos enviaments independents; un error en un no impedeix provar l'altre.
5. Manté els dos crons Comvive d'UC-058 com a recuperació quan el procés HTTP mor després de l'ACK, PHP-FPM no té fastcgi_finish_request, l'outbox no s'ha pogut preparar o l'SMTP estava desactivat. Mai reenvia automàticament `SENDING` ambigu o `SENT`.

Un error HTTP, formulari, 503, signatura invàlida, una autorització no confirmada, `REVIEW`, una còpia de callback o un codi bancari intermedi **no és una denegació bancària definitiva** i no ha de generar «pagament denegat» a l'alumne. Els resultats definitius admesos en aquesta primera implementació són `0101–0299`, `9754` i `9915`, delimitats també a la candidata #1774. La resta requereix classificació bancària independent abans d'ampliar el correu.

## Activació i límits

La candidata no activa cap flag i no envia cap SMTP real. El post-ACK només funciona a PAY-DEV amb `SIF_ENV=development`, `SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED=1`, `SIF_COURSE_LEGACY_NOTICES_START_AT` vàlida i no anterior a notificacions antigues potencialment enviades. Per l'intent d'enviament cal, a més, `SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED=1`, `SIF_NOTIFICATION_SMTP_ENABLED=1`, perfil `web_dev.params` coherent i bústia QA compatible amb la política WEB. En DEV **cap missatge arriba directament al correu real de l'alumne**, per la redirecció obligatòria a QA.

Sense prova del cron i sense un registre `SENT` més recepció a QA, no es pot afirmar correu enviat. No existeix una garantia absoluta d'entrega amb SMTP; `SENDING` ambigu exigeix conciliació humana. No s'aplica encara a PACK/GRUP/REGAL ni a PRE/PROD.

**Estat separat:** DECISIÓ ACORDADA; DOCUMENTAT i IMPLEMENTAT EN BRANCA #1801; verificacions estàtiques preparades; PHP, MySQL8, FastCGI real, SMTP, E2E, desplegament i lliurament a bústia no acreditats. No autoritza operar Redsys ni alterar dades comercials/fiscals.

## Traçabilitat

- `sif/public/api/redsys/callback.php` — dispatch post-ACK segur.
- `sif/src/Service/RedsysDeniedImmediateNotice.php` — preparació de SMTP i dispatch.
- `sif/src/Service/CourseLegacyNoticeOutboxPlanner.php` — encolament per una sola comanda.
- `sif/src/Service/CourseLegacyNoticePolicy.php`, `CourseLegacyNoticeComposer.php` — classificació terminal i guard pre-SMTP.
- `sif/tests/run-uc058-denied-postack-wiring-no-db.php` — regressió estructural sense effects.
- `documentacio/04-casos-us/UC-058/2026-11-15-auditoria-correus-pagament-denegat.md` — diagnosi, consulta SQL i operació Comvive.
