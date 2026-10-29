> **Continuació vigent en la mateixa #987:** [implementació de cua, comunicació i accés xifrat](2026-10-16-secretaria-implementacio-comunicacio.md). **SUPERADA PER aquesta continuació** la qualificació d'enllaç segur/orquestrador de comunicació com a codi absent. Ara hi ha emissió al correu QA, receptor PAY i regeneració autoritzada; tots continuen en branca i amb gates OFF. El fallback documental UC-020, la fiscalitat i les proves reals no es donen per resolts. Els apartats següents conserven l'evidència dels talls anteriors.

> **SUPERADA PARCIALMENT PER [la ratificació de denegació ordinària/AP](2026-10-16-denegacio-oferta-ordinaria-ap.md)** la descripció anterior de denegació sense repricing/oferta/enllaç. La regla ja existia al llegat; implementació, proves i dependència AP #996 consten al dossier vigent. Aquest document es conserva com a antecedent.

# UC-019 · Completar recorregut de secretaria — preparació DEV (16/10/2026)

**Base real revisada:** `main@b33d94f703ebfa86b2d2e3a61f114433cc859b9c` (#900, #938, #984, #985 integrades).  
**Decisions:** DEC-USOC-JASOM-SALDOS-2026-10-15-01, DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01, DEC-UC019-DESCOMPTE-CONVENI-2026-10-16-01, DEC-UC019-SECRETARIA-DEV-2026-10-16-01 (cutover tècnic proposat).  
**Estat:** Documentat i implementat en branca. NO-GO de PRE/PROD, desplegament i correus; proves MySQL/HTTP pendents.

## Entrada i operativa de secretaria

La pàgina canònica `intranet/alumnes-validar-descomptes.php` ja no depèn del dispatcher `ajax/mostrarMain.php` (restringit a UC-001) ni de `Intranet.php` (fitxer canònic buit). La ruta mostra una cerca per ID_WEB, el nom i curs, la modalitat exacta, estat actual, i la decisió SÍ/NO. La mateixa URL AJAX existent `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` conté exclusivament el proxy segur USOC, sense SMTP ni mutacions fiscals. **Els altres tipus de descompte no s'activen aquí**; conserven el seu front UC-020.

Secretaria consulta/valida la resposta d'afiliació de FEUSOC; el procés administratiu aprova/denega `VALID_DESC` de l'alumne, **no** decideix un finançament nou. Després de validar-se, l'alumne segueix el circuit de pagament corresponent en WEB/PAY, que reconstrueix `USOC_PAYMENT_MODEL` i imports. El botó no tramet enllaç de pagament, correu, factura o cobrament. S'indica sempre la notificació pendent (la ruta legacy estava bloquejada i el seu `Intranet.php` és buit).

## Connexió, idempotència i errors

1. **Pantalla/AJAX:** només `SIF_ENV=development` i `SIF_UC019_SECRETARIA_DEV_ENABLED=1`; per defecte 503. A la intranet també es configura `SIF_USOC_MANAGE_ROLES` amb la mateixa allowlist de gestió SIF. La sessió es revalida a `inc/comprovarSessio.php` contra credencials actuals WEB/INTRANET i es restringeix l'usuari segons els rols vigents, no un camp del POST. CSRF 256 bits per sessió, HTTP POST, ID positiu, `requestId` UUIDv4 generat amb Crypto API, resultat JSON privat i no-store.
2. **Transport intern:** `SifInternalUsocClient` signa el cos JSON, actor, rols, requestId de transport i HMAC. `sif/public/api/usoc/manage.php` exigeix el rol de gestió `SIF_USOC_MANAGE_ROLES`, la flag, el parell físic `sif_dev/web_dev` i els secrets de l'entorn de DEV. PRE/PROD i TEST sense WEB pròpia resten 503.
3. **Dades WEB:** `UsocSecretaryLegacyWriter::inspect` comprova una única inscripció `TIPUS_DESC=4`, `USOC_PAYMENT_MODEL` explícit, `ENTITAT=USOC` per al finançament i `VALID_DESC` en {0,1,2}. No escriu mai una fila amb un descompte diferent. `assertTransactionalWeb` verifica `inscripcions` InnoDB abans de crear journal SIF. `apply` obté row lock i fa CAS `VALID_DESC 0 -> 1/2` sota transacció WEB. Manté `TIPUS_DESC`, pagador, quota, descompte, factures i preus sense modificar; no reclassifica automàticament una denegació.
4. **Journal SIF:** `UsocSecretaryValidationService` fa `begin` REQUESTED / WEB apply / `complete` COMMITTED. Després d'un commit WEB i abans del complete, reintentar amb el **mateix requestId** recupera l'estat a SIF; una altra decisió retorna 409. El frontend conserva el requestId en sessionStorage per actor i inscripció fins a èxit; conserva també després de timeout/409/503. Sense SMTP duplicat.
5. **Respostes:** PREVIEW mostra únicament dades d'inscripció necessàries per secretaria. DECIDE només mostra èxit quan `state=COMMITTED` i els IDs/sentit coincideixen amb la petició. `notificationSent=false` explícit. Si SIF o WEB no respon, la pantalla no afirma validació efectiva.

## Fitxers (sense modificar codi-drive/original)

- `sif/src/Service/UsocSecretaryLegacyWriter.php`, `UsocSecretaryValidationService.php`: nous, API HMAC i journal existents reutilitzats.
- `sif/public/api/usoc/manage.php`: 2 accions privades noves, mateixa autorització + gates DEV/física.
- `intranet/SifInternalUsocClient.php`, `UC019SecretaryAccess.php`, `alumnes-validar-descomptes.php`, `ajax/alumnes/sendMsgValidatCurosDescomptes.php`, `js/uc019-secretaria.js`: UI i proxy estricte. L'endpoint antic 503 incondicional s'ha substituït en **branca**, amb la flag OFF per defecte.
- `sif/tests/run-uc019-secretaria-web-cas-no-db.php`: proves pures preparades de writer/invariants.
- `intranet/tests/uc019-secretaria-boundary.test.cjs`: test estructural de seguretat i dependències.
- `00-control/01-governanca/DEC-UC019-SECRETARIA-DEV-2026-10-16-01.md`: contracte proposat i estat.

## Preflight obligatori abans d'activar un DEV real

- Comprovar `SIF_ENV=development` a INTRA i PAY i les credencials actuals de `web_dev`, `intra_dev`, `sif_dev`, sense cap vincle amb `gestio` ni PRE/PROD.
- Confirmar que `inc/comprovarSessio.php` reconeix la sessió real, que `SIF_USOC_MANAGE_ROLES` està configurat explícitament en ambdós hosts, i que l'HMAC entèn fa servir secrets correctes (fora de Git). Verificar `SIF_INTERNAL_USOC_URL` HTTPS DEV.
- Verificar `usoc_validation_decision` (migració/índex únic de serialització i InnoDB), `inscripcions` InnoDB i `USOC_PAYMENT_MODEL` a `web_dev`. La connexió `SIF_LEGACY_DB` continua **SELECT-only**. Cal una **credencial separada** a PAY-DEV (`SIF_UC019_WEB_WRITE_DSN/USER/PASSWORD`) amb `web_dev` pin i només lectura dels camps imprescindibles més `UPDATE(VALID_DESC)` a `inscripcions`; sense aquests permisos específics, error i cap canvi. No reutilitzar ni ampliar les credencials comunes de checkout.
- Preparar dos registres de prova independents: afiliació normal i curs `ENTITY_FINANCING` amb quote validada i conveni real/sintètic; un tercer amb `VALID_DESC=2` i un model USOC desconegut. Mai fer servir dades personals reals en proves.
- Executar `php -l` dels nous PHP, `php sif/tests/run-uc019-secretaria-web-cas-no-db.php`, `node --check intranet/js/uc019-secretaria.js`, `node intranet/tests/uc019-secretaria-boundary.test.cjs` en checkout complet. El codi només està versionat: el runner complet del commit s'ha de provar sobre els seus bytes reals.
- Executar dues connexions MySQL de DEV, success/denegació, doble clic, 403 CSRF, 401 sessió, 403 rol, 409 conflicte, falta HMAC, timeout post-commit WEB/pre-commit SIF, recàrrega de pàgina, canvi d'actor, càrrega de registre no-USOC, retries d'una sola decisió. Correu automàtic no s'espera ni s'ha d'enviar des del proxy.

## Dependències i tancament

- **PENDENT CODI/OPERACIÓ**: enllaç/avisos de confirmació al sol·licitant, cua/outbox SMTP segura i idempotent, navegació de menú/visibilitat definitiva, revisió de privadesa i rols a DEV. No habilitar PRE/PROD simplement ampliant la flag; una decisió i autorització de cutover noves són obligatòries.
- **#906**: proposta de reintents en JS històric; aquest lot utilitza una pantalla i JS nous, sense tocar el seu fitxer. **#907**: lector read-only de la ruta històrica; no es copia ni s'escriu a BD INTRANET, perquè la nova ruta canònica consulta/actualitza WEB des del SIF sota HMAC i journal. Conservar les fonts amb la seva traçabilitat, no fusionar automàticament #906/#907.
- **#985**: el nou flux no canvia les tarifes ni la quote InnoDB aprovada. **#867** i fiscalitat d'UC-013 encara s'han de conciliar; aquesta PR no emet factures.

**Conclusió:** circuit de secretaria preparat amb vies d'èxit i recuperació de WEB/SIF, **NO completat fins a notificacions/enllaç i evidència d'entorn**, ni operatiu amb flag OFF. Estats: DOCUMENTAT sí · IMPLEMENTAT EN BRANCA sí · PROVES purament estructurals parcials · VERIFICAT A HOSTING no · DESPLEGAT no.

## Tall de verificació estàtica del candidat

S'han executat **18/18 comprovacions estàtiques PASS** llegint els continguts exactes dels fitxers ja publicats a GitHub, incloent-hi comptes WEB separats, HMAC, sessió/CSRF, ordre REQUESTED→WEB→COMMITTED, InnoDB abans de journal, CAS, no-enviament de correu i persistència del requestId. Evidència: [2026-10-16-secretaria-static-boundary.json](../../05-proves-i-evidencies/UC-019/2026-10-16-secretaria-static-boundary.json). Aquestes 18 comprovacions són **predicats de codi**, no `php -l`, no una execució del runner Node versionat ni prova del servei real. Lint, PHP no-DB, Node, MySQL i E2E segueixen pendents d'execució contra aquest head.

## Continuació: notificació de decisió i recuperació d'avís (16/10/2026)

### Producció de notificació a SIF

`UsocSecretaryValidationService` ara invoca `UsocSecretaryNotificationService::enqueueCommitted()` **després** de reconciliar `WEB.VALID_DESC` i `SIF.usoc_validation_decision=COMMITTED`. El productor torna a llegir la inscripció única WEB (model, entitat, IDPAG i email), comprova el journal SIF sota lock d'actor i requestId i encola dins d'una transacció SIF. Usa el `NotificationOutboxRepository` existent, amb clau única estable per inscripció `NOTIFY|UC019|VALIDATION|ID_INSC:<id>`, mai per cada reintent. `USOC_VALIDATION_APPROVED_ALUMNE` o `USOC_VALIDATION_REJECTED_ALUMNE`; sense email, nom, preu, targeta, token ni URL de pagament dins `PAYLOAD_JSON`. Un canvi en destinatari/model/decisió genera conflicte, no un segon avís.

Si falla la cua després d'haver-se confirmat el journal, el navegador conserva el mateix requestId; tornar a cridar `decide` recupera el `COMMITTED` i prova a encolar sense actualitzar novament la BD WEB. La resposta separa `notificationStatus` (PENDING/SENDING/SENT) de `notificationSent=false` i `paymentLinkCreated=false`. La pantalla de consulta mostra també l'estat real d'outbox després d'una recàrrega. `SENT` és evidència de transport i no significa que el destinatari hagi obert el missatge.

### Consumidor privat de comunicacions

`sif/scripts/process-usoc-secretary-notifications.php` és un **nou consumidor exclusiu UC019**, no el worker de pagament `COURSE_PAYMENT_CONFIRMED` ni els altres templates de #902. Només PHP CLI, DEV, sempre **dry-run** sense `--send`. Revalida journal COMMITTED, WEB VALID_DESC/model, hash del destinatari, referències i absència de factura/pagament abans de `NotificationOutboxDeliveryService::claim`. Per enviar a la **bústia de prova**, cal el triple opt-in `SIF_UC019_SECRETARIA_DEV_ENABLED=1`, `SIF_UC019_NOTIFICATION_SMTP_DEV_ENABLED=1` i `--send`, configuració `SIF_DEV_SMTP_TEST_RECIPIENT` més PHPMailer/SIF_SMTP_*; sense la flag/credentials no fa cap SMTP. SENDING ambigu es deixa en revisió, mai es torna a enviar automàticament.

Exemples de diagnòstic, **no executats sobre cap servidor**:
```bash
SIF_ENV=development php sif/scripts/process-usoc-secretary-notifications.php --dry-run
SIF_ENV=development php sif/scripts/process-usoc-secretary-notifications.php --uuid=<UUID> --dry-run
# L'enviament a QA requereix revisió i opt-in explícit, NO fer cron per defecte.
```

### Enllaç de pagament: frontera encara no tancada

L'enllaç es manté com `payment_link_status=PENDING_SECURE_HANDOFF` només si l'afiliació és aprovada. **No es crea ni envia una URL de pagament**, ni s'inventa un bearer sobre IDPAG. El `CourseCheckoutToken` de WEB té TTL 1800 s i és per a la transició immediata entre formularis, no per a un email asíncron. `PaymentLinkService::issue` de SIF necessita primer una `commercial_operation` BILLABLE en estat READY_FOR_PAYMENT/PAYMENT_PENDING, vinculada al pagador i als imports congelats; això passa en un pas separat del checkout i no és una postcondició automàtica de secretaria. La ruta existent `/pagament/<legacy>` incorpora un token AES-CBC antic: no restaurar aquest generador ni emetre un token caduc/insegur només per donar aparença de cas tancat.

**Pendent real** per completar la comunicació d'enllaç: orquestrador de WEB/PAY que emeti un bearer nou **després** de validar l'estat comercial/cotització, amb caducitat, un sol propietari de l'enviament, revocació i reintents segurs. Abans, la notificació de decisió només comunica la resolució i indica que el pagament s'ha de tramitar per canal segur separat. Una denegació mai crea un enllaç.

### Evidència

Prova pura sobre còpies locals **byte-idèntiques** als Git blobs de `UsocSecretaryNotificationPlan.php` SHA `f383a6de77ad8a0728dc0ec2d33623a4b25d14fa` i `run-uc019-secretaria-notification-plan-pure.php` SHA `bd2365c13d7269ab1fb0e865e09105583ed71629`, només substituint el require de l'autoloader per l'excepció SIF mínima i la classe original: **24 PASS / 0 FAIL**, `php -l` PASS. Aquesta prova no executa SQL/SMTP. `sif/tests/run-uc019-secretaria-outbox-no-db.php` preparat però **no executat**. Consumidor CLI, MySQL, permisos, DEV HMAC/HTTP i correus QA **no executats**. Evidència JSON: `documentacio/05-proves-i-evidencies/UC-019/2026-10-16-secretaria-notificacions-evidencia.json`.

**NO-GO funcional complet:** el codi de decisions + outbox està en branca; la notificació física i el lliurament del link segur continuen pendents de verificació/integració. No declarar l'enllaç enviat, el cobrament efectuat ni la UC totalment tancada.
