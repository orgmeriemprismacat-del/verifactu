# UC-1764 · Verificació de l'accés al pagament CURS i canvi del contacte des d'Intranet

**Estat:** codi preparat en branca / revisió i E2E real **PENDENTS**. **NO** activar PRE o PROD ni interpretar aquesta nota com a autorització de desplegament.

## Decisió funcional
- En obrir `/pagament/`, mantenir **títol, dates, hores, preu, pagat, saldo pendent, condicions i import fraccionat editable**.
- Treure **nom i DNI de l'alumne** del primer formulari, també els camps HTML ocults amb DNI/correu.
- Després d'escollir l'import, botó **«Sol·licita codi d'accés»**; enviar el codi quan es prem, no quan Secretaria crea l'enllaç.
- OTP de 6 dígits, TTL 10 minuts, màxim 5 intents erronis per codi, màxim 4 sol·licituds per hora/inscripció i 60 segons entre enviaments.
- Un codi validat obre sessió PAY de fins a 30 minuts, vinculada a `ID_INSC`, `IDPAG` i identificador/empremta del contacte actual. Cal revalidar abans de cada pas fiscal. El checkout HMAC manté la seva caducitat independent.
- Després de l'OTP, pantalla fiscal existent i Redsys. Si paga un centre autoritzat per Secretaria, **no precargar-hi DNI, domicili ni correu acadèmic de l'alumne**. El centre introdueix i confirma les seves dades fiscals; la verificació de correu **no inventa** un NIF.
- La via actual sense OTP continua disponible amb el flag desactivat; amb el flag actiu els accessos directes al resum fiscal i a Redsys estan protegits al **router PAY del servidor**.
- La funcionalitat actual és **CURS individual**. PACK, GRUP, baixes i altres pagaments tenen altres tokens/polítiques i **no s'han activat** en aquest lot.

## Base de dades
**Únic SQL nou:** `sif/database/migrations/2026_11_14_0001764_payment_access_otp.sql`.
Executar **només a `sif_dev`**, després de revisar les migracions ja aplicades i prendre còpia de seguretat.
Taules additives:
1. `payment_access_contact` — nom i correu alternatiu de Secretaria; fila per versió d'autorització, revocació i operador (no s'edita `WEB.inscripcions.CORREU`).
2. `payment_access_challenge` — destinatari exacte congelat per sol·licitud, hash del codi i de sessió, SMTP i timestamps de verificació.
3. `payment_access_audit` — esdeveniments d'accés i gestió.
**Cap SQL** a `web_dev` ni `intra_dev`: la Intranet usa API HMAC signada de SIF, i SIF consulta WEB amb credencials de lectura existents.
El contacte i els logs de destinatari són dades personals: limitar permisos SQL i aplicar política de retenció. Els cossos i OTP no es registren en logs HTTP ni en outbox.

## Origen i destí SMTP
El botó fa una sol·licitud HTTP que utilitza el perfil **WEB_DEV.params/autentificacioPagament** mitjançant `CoursePaymentLegacySmtpProfile` i `NotificationPhpMailerTransport` que ja existeixen.
**DEV redirigeix sempre al correu QA** de `SIF_DEV_SMTP_TEST_RECIPIENT`. No envia cap OTP a persones reals mentre s'és a DEV. `SENT` = acceptació SMTP, **no** arribada a la bústia.
No s'utilitzen ni es modifiquen els workers postpagament de CURS, PACK/GRUP, AEAT ni el motor `notification_outbox` per als OTP.
No s'envien codis a `resguard.gestio@formacio.prisma.cat`; la còpia de resguard dels **cobraments confirmats** continua com abans.

## Entorn / desplegament
- Afegir **fora del repositori**, al runtime PAY-DEV: `SIF_PAYMENT_ACCESS_OTP_ENABLED=1`, `SIF_PAYMENT_ACCESS_OTP_SECRET` secret aleatori de mínim 32 caràcters (independent de la clau del token checkout), i preservar `UC014_COURSE_CHECKOUT_HMAC_SECRET`.
- `SIF_ENV=development`; comprovar `SIF_LEGACY_DB_DSN` per a WEB-DEV de lectura, `SIF_DB_DSN` per a SIF-DEV, `SIF_DEV_SMTP_TEST_RECIPIENT`, `SIF_NOTIFICATION_SMTP_ENABLED` i el perfil WEB params.
- Habilitar en procés INTRANET-DEV el flag `SIF_PAYMENT_ACCESS_OTP_ENABLED=1`, `SIF_ENV=development`, credencials existents `SIF_INTERNAL_API_*` i permisos actuals de `/facturacio-sif-bloquejar-enllac.php`; no copiar secrets a WEB pública.
- **No desplegar un subset** de fitxers ni només `sif/private/checkout-release`: cal incloure `sif/src/Service/PaymentAccessOtpService.php`, `sif/public/pay-web.php`, `sif/public/api/payment-access/contact.php`, els fitxers WEB PAY (i el mirall privat regenerat) i els 3 fitxers nous i la fitxa Intranet.
- S'ha actualitzat l'inventari `sif/config/pay-domain-deployment.json` i el mirall `sif/private/checkout-release/` amb `release-manifest.json`. Abans de publicar, regenerar i inspeccionar amb `sif/scripts/build-web-pay-ftp.cjs`; el manifest escrit a main no substitueix la verificació física.
- No hi ha cron de Comvive ni worker OTP nou; el botó envia sota demanda.

## Seguretat / proves abans d'activar
- [ ] Revisió `php -l` de totes les classes/endpoints nous i modificats, JS sintaxi, proves unitàries `sif/tests/payment_access_otp_policy_no_db.php`.
- [ ] Comprovar migració en MySQL 8 de `sif_dev`, constraints, índex d'únic contacte actiu i els permisos SQL de la connexió real.
- [ ] HTTP: enllaç vàlid renderitza curs + import sense nom/DNI ocult; un enllaç invàlid o revocat no revela matrícula; `no-store`.
- [ ] Codi al correu QA, codi erroni / 5 intents / 10 min / 60 segons / 4 per hora / sol·licitud duplicada; expiració i origen no autoritzat.
- [ ] URL directe `/confirmarFacturacioAuto/` i `/efectPagAuto/` **sense OTP** dona 403 i no crea intenció Redsys, factura ni cobrament; amb OTP correcte, revisió fiscal i continuació ordinària.
- [ ] Fraccionat: abonar 10€, després segona fracció; límit pendent server-side, no-fraccionat import fix, saldo ja cobrat, callback doble.
- [ ] Centre: Secretaria canvia nom/correu; historial registra antic i nou; OTP antic revocat; centre consulta **només les seves dades fiscals** i el resultat del cobrament no altera les dades acadèmiques.
- [ ] Redirecció DEV a QA registrada separadament del correu previst. No enviar codis en BCC ni a l'alumne quan hi ha contacte alternatiu actiu.
- [ ] Verificar CURS original postpagament, factura, PDF, AEAT `ACCEPTED`/`ACCEPTED_WITH_ERRORS`, correu de l'alumne o contacte fiscal i resguard obligatori; **cap regressió** al worker.
- [ ] Proves de curses: Secretaria revoca durant enviament/validació, token nou, sessions concurrents i missatges SMTP amb resultat ambigu.
- [ ] PACK/GRUP no són coberts per aquesta activació; mantenir regles actuals i preparar adaptació separada.

## Pendents i propietat
- Issue: #1764.
- Aquesta branca no ha executat MySQL real, SMTP, PHP CLI local, tests E2E ni FTP; **no merge ni GO automàtic**.
- Encara s'ha de decidir amb Secretaria el text final del correu i la política de dades fiscals quan un centre paga una factura d'un tercer.
