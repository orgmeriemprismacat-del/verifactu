# DEC-UC020B-CONFIRMACIO-AVISOS-2026-11-09-01

**Data:** 09/11/2026. **Estat:** ACORDADA per a implementació de codi, per la instrucció expressa de la responsable «pues com l'original. mira de solucionar-ho», després de demanar expressament recuperar la confirmació i els correus del codi original. **Límits:** no autoritza desplegament, DDL real, SMTP real a alumnat, permisos o pagaments.

## Fonts verificades
- `original/web/js1619773569/mostrarInscripcions.min.js` i `codi-drive/web-actual/js1619773569/mostrarInscripcions.min.js`: redirecció a `/confirmacio/` amb `window.location.replace` després de registrar la matrícula i enviar imatge.
- `original/web/ajax/enviarInscripcio.php` i `original/web/templates/inscripcions/enviamentInscripcioAmbDescompte.php`: per descomptes documentals 5–8, correu a l'alumne i avisos a Secretaria amb revisió prèvia abans de reservar plaça i donar instruccions de pagament.
- `web/public/ajax/enviarInscripcio.php`: la branca provisional UC020b salta SMTP i el token de confirmació fiscal; `requestSensitiveDiscountPendingEnrollment.php` declara `notificationSent=false`; `mostrarInscripcions.min.js` acabava en modal.
- `web/public/ajax/uc020b-submeter-justificant.php` és l'únic lloc WEB que ja verifica `storage_status=READY` + SHA256 retornat per SIF.

## Decisió funcional
1. El navegador recupera la redirecció després de la pujada confirmada, però ho fa a `/inscripcions/confirmacio-pendent/` de la **WEB del mateix entorn**. No a `/confirmacio/` de PAY, cap formulari TPV o URL fiscal anticipada. Un grant de sessió HTTP-only i curt, creat **després** de READY, és necessari per accedir a aquesta vista; cap requestToken, document, DNI, UUID o saldo es posa a la URL.
2. La pàgina informa de matrícula pendent, document custodiat i revisió per Secretaria; no afirma una plaça reservada, pagament, factura, descompte aprovat ni enviament de correu no confirmat. Es prohibeixen botons de pagament abans de `VALID_DESC=1` i de la resta de controls fiscals.
3. Es recuperen tres avisos de l'original: alumne, resguard Secretaria i còpia inscripcions; text genèric sense tipus 5–8 ni justificants. Adreces de Secretaria vigents `inscripcions@formacio.prisma.cat` i `resguard.secretaria@formacio.prisma.cat`. Credencials del missatge curt segons la configuració ja vigent `params.autentificacioInscripcioCopiaInscripcionsFormacio`, i `params.autentificacioInscripcio` per als altres dos; cap secret al repo.
4. Els avisos només es poden preparar **després** de `READY` amb hash confirmat, amb outbox WEB MySQL8 de clau única `ID_INSC + RECIPIENT_KIND`. El `SENT` només marca acceptació SMTP, no lliurament final. Enviament ambigu queda `REVIEW_REQUIRED` o `SENDING` i **mai es repeteix automàticament**, per evitar duplicats. Una incidència de SMTP no anul·la el rebut de custòdia ni reactiva cap matrícula.
5. WEB-DEV conserva `WEB_DEV_SMTP_MODE=mock/sink/redirect`. El mode `redirect` redirigeix els tres correus exclusivament a `WEB_DEV_SMTP_TEST_RECIPIENT`; no es lliuren a alumnat real des de DEV. `mock` no envia i mai informa de correu lliurat. Cap flag d'enviament real de PROD queda activat per aquest canvi.
6. La migració additiva `web/database/migrations/2026_11_09_uc020b_document_ready_notifications.sql` només prepara la taula; aplicar-la a `web_dev` exigeix validació operativa i accés phpMyAdmin. L'absència de la taula no pot fer afirmar que no existeix el document ja custodiat. Les notificacions a casos existents requereixen recuperació autoritzada, no alta nova.

## Alternatives rebutjades
- Reutilitzar el token UC107/fiscal o la ruta `/confirmacio/` de PAY: són per a un altre estat i podrien oferir pagament abans d'aprovar.
- Recuperar correus pre-INSERT de l'original tal qual: es podria notificar una matrícula no confirmada o duplicar enviaments després d'errors.
- Adjuntar els documents o identificar al subject/assumpte la categoria sensible: risc de privadesa.
- Fer SMTP sense journal durable o reintentar automàticament després de timeout: risc de doble correu.

## Traçabilitat
Complementa `DEC-UC020B-PROVA-DOCUMENTAL-MATRICULA-2026-11-03-01` i `DEC-WEB-INSCRIPCIONS-SMTP-FORMACIO-2026-11-04-01`. Supera **només** la finalització modal-sense-correu del nou flux UC020b; les barreres comercials/UC116 segueixen intactes.

**Estat operatiu:** codi en desenvolupament; MySQL8/FTP/SMTP/navegador/Secretaria reals pendents. Cap autorització de PRE/PROD, factura, plaça, pagament ni classificació fiscal.

## Aclariment aprovat 11/11/2026 — SUPERADA PARCIALMENT la restricció de l'apartat 3

La responsable ha demanat expressament recuperar **al cos del correu individual a l'alumne i al resguard autoritzat de Secretaria** l'explicació del tipus de descompte documental 5–8 que figurava a `original/web/ajax/enviarInscripcio.php`. Per tant, l'expressió «text genèric sense tipus 5–8» de la regla 3 **queda SUPERADA PARCIALMENT PER** [DEC-UC020B-CORREU-MOTIU-DOCUMENTAL-2026-11-11-01](DEC-UC020B-CORREU-MOTIU-DOCUMENTAL-2026-11-11-01.md), exclusivament per aquests dos cossos de correu. La categoria continua exclosa de l'assumpte, de la còpia administrativa `INSCRIPCIONS`, de la pàgina de confirmació, dels adjunts i de tota URL. Les altres barreres de `READY`, outbox, DEV redirect i pagaments es conserven. Enviament real amb motiu potencialment sensible **PENDENT VALIDACIÓ DE PRIVADESA**; el merge de codi no n'autoritza el desplegament.
