# Avisos interns de les incidències AEAT — SIF

## Objectiu
Notificar automàticament **suport.informatic@prisma.cat** i **secretaria@prisma.cat** les incidències de comunicació AEAT que requereixen revisió humana, a més de l'assentament persistent d'incidència. No cal esperar una resposta vàlida de l'AEAT per avisar: els casos de lliurament incert, integritat, bloqueig o esgotament de reintents també generen esdeveniments.

**La generació de la factura i la formació del registre fiscal no equivalen a la recepció per l'AEAT.** El correu diferencia el rebuig explícit d'altres errors tècnics i mai no declara acceptat un registre si no hi ha confirmació.

## Integració sense alterar la cadena fiscal

1. `FiscalQueueIncidentRepository::openDetailedWithJournal()` ja crea, dins de la mateixa transacció que la incidència, un `operational_event` de tipus `AEAT_OPERATIONAL_ALERT`, amb `AFTER_HASH`.
2. El nou `AeatIncidentMailNotifier` llegeix **només esdeveniments confirmats**, verifica integritat, UUID de la incidència, cua fiscal i factura, i projecta dues notificacions a `notification_outbox` amb plantilla `AEAT_INCIDENT_ALERT`.
3. La clau única `AEAT_MAIL:<UUID_OPERATIONAL_EVENT>:<DESTINATARI>` impedeix duplicats per execució/reintent. Cada destinatari té estat de lliurament i intents propis a `notification_delivery_attempt`. L'outbox guarda el hash de l'adreça, no el correu en clar.
4. La resolució administrativa `RESOLVE` genera un segon avís a partir de l'acció immutable `sif_incident_action`; es comprova que continua en estat `RESOLVED`, que l'acció conserva el hash original i que hi ha un esdeveniment AEAT original corresponent. La plantilla `AEAT_INCIDENT_RESOLVED` té idempotència per UUID de l'acció i destinatari.
5. L'SMTP s'envia **després del commit**, aprofitant `NotificationPhpMailerTransport` i `NotificationOutboxDeliveryService`. No toca `factura`, `fiscal_queue`, `aeat_submission_attempt`, la cadena hash ni crida l'AEAT.
6. Els incidents `REVIEW`, `DEAD_LETTER`, `AEAT_REJECTED`, `AEAT_ACCEPTED_WITH_ERRORS`, integritat i altres incidències de la cua fiscal ja emeses queden inclosos. Els errors transitoris de `RETRY` sense incidència publicada no originen correus per cada intent.

No es crea una taula fiscal nova: s'utilitza l'outbox existent, amb tramesa separada de les notificacions de compra/pagament.

## Destinataris i contingut

**Destinataris fixos:** suport.informatic@prisma.cat i secretaria@prisma.cat. Un correu per destinatari i esdeveniment (o per acció de resolució); idempotència independent.

**Assumpte inicial:** `[SIF][DEV|TEST|PRE|PROD] Incidència AEAT — Factura A2026/...`.

**Assumpte de resolució:** `[SIF][DEV|TEST|PRE|PROD] Incidència AEAT resolta — Factura A2026/...`.

**Cos:** tipus de l'incident, número visible de factura, UUID de la incidència, ID de cua, codi intern, data de registre, estat actual de la incidència i instrucció de no reenviar sense comprovar abans si l'AEAT l'ha rebut. No s'hi incorporen NIF, adreces de l'alumnat, imports, XML, credencials, dades bancàries ni càrregues SOAP.

**Signatura corporativa:** els avisos inicials i de resolució reutilitzen exactament la signatura HTML original de `OriginalPaymentMailTemplate` (Departament de Formació, contacte, cinc icones socials i text legal), així com el bloc de contacte en text pla. La signatura no es copia ni es manté separadament per a l'AEAT.

El correu és un **avís operatiu**, no una prova de validació ni un justificant de l'AEAT. El tancament administratiu de la incidència **no garanteix l'acceptació de l'AEAT**. El correu de resolució es genera únicament quan existeix una acció `RESOLVE` validada; no es genera per un simple canvi d'estat no documentat. La resolució administrativa/fiscal s'ha de documentar en el circuit d'incidències existent.

## Execució Comvive

Worker privat CLI (sense arguments en execució programada):

```bash
php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-aeat-incident-mail.php
```

Comprovació **només lectura**, sense SMTP ni creació de notificacions:

```bash
php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-aeat-incident-mail.php --dry-run
```

Cal adaptar l'arrel del comandament a cada entorn. El worker no és cap endpoint HTTP. Programar periòdicament amb el cron de Comvive, **independentment** del worker d'enviament AEAT i del publisher dels avisos del panell. No és necessari haver acabat l'enviament d'una factura a l'AEAT per registrar i avisar una incidència de `REVIEW`.

### Resultat privat del cron per FTP (sense CLI visible)

El llançador escriu **obligatòriament abans de carregar el runtime/SMTP**:

`/furanet/sites/pay-dev.prisma.cat/web/htdocs/private/logs/aeat-incident-mail-last.json`

El fitxer no s'ha de confondre amb `postpayment-aeat-test-last.json` (enviament fiscal AEAT) ni amb el resultat de la cua de documents o del correu de cobrament. Es crea al primer cron després del desplegament dels **dos fitxers actualitzats** (`comvive-aeat-incident-mail.php` i `PostPaymentCronResultRecorder.php`), és fora de `public/`, amb permisos `0600` i reemplaçament atòmic. Si no es pot escriure el `STARTED`, el worker **no** llegeix incidències ni envia SMTP.

El JSON inclou `started_at_utc`, `finished_at_utc`, `environment`, `status`, `mode`, `smtp_sent` i `worker_result.mail` amb recomptes de `incidents_checked`, `incidents_queued`, `resolutions_checked`, `resolutions_queued`, `notification_deliveries_checked`, `smtp_ambiguous`, `smtp_accepted_unrecorded`, `failed_pre_send` i `review_required`. **Només `smtp_sent > 0` indica confirmacions d'acceptació per part del servidor SMTP en aquesta execució** (no recepció a la bústia).

Interpretació de `status`:
- `STARTED`: ha iniciat, però no ha escrit el resultat final (possible caiguda).
- `DISABLED`: flag del worker absent o OFF.
- `DRY_RUN`: consulta de prova, cap correu enviat.
- `IDLE_NO_EMAIL`: execució correcta sense incidents per crear ni missatges per enviar.
- `NO_EMAIL_SENT`: hi havia activitat però no consta cap SMTP acceptat.
- `SUCCEEDED`: almenys un SMTP confirmat, sense cap lliurament de resultat desconegut; llegir sempre `smtp_sent`.
- `PARTIAL_DELIVERY`: almenys un SMTP confirmat, però altres notificacions del lot no tenen acceptació confirmada.
- `REVIEW_REQUIRED`: integritat d'esdeveniment, pre-SMTP o SMTP ambigu; no reenviar a cegues.
- `BLOCKED_OR_FAILED`: error abans d'acabar; `worker_result.stage` i `error_code` són codis tancats per investigar.

No es guarden ni el text cru de STDOUT/STDERR, ni els UUID, números de factura, correus dels destinataris, contrasenyes SMTP, SQL, XML AEAT o cadenes de l'excepció. Si el fitxer **no apareix**, revisar la ruta del cron, l'existència del fitxer `PostPaymentCronResultRecorder.php`, el PHP CLI i els permisos de `private/logs/`. La manca d'un fitxer no equival a cap rebuig AEAT.

### Variables privades (totes explícites)

- `SIF_AEAT_INCIDENT_MAIL_ENABLED="1"`: habilita el planejament i l'enviament del worker. Per defecte, no fa cap mutació ni cap SMTP.
- **DEV: autorització específica.** `SIF_AEAT_INCIDENT_MAIL_ENABLED="1"` i `WEB_DEV_SMTP_MODE="redirect"` amb un `WEB_DEV_SMTP_TEST_RECIPIENT` vàlid al runtime privat de **PAY**. És l'única adreça de lliurament dels avisos AEAT en DEV: la mateixa per a les dues notificacions internes. Sense `redirect` o sense bústia vàlida, el worker falla abans de crear un outbox o de contactar SMTP. No admet `mock`, `sink` ni fallback a destinataris originals.
- **DEV: credencials de Secretaria sense secrets duplicats.** El worker consulta `ConnectionFactory::makeLegacy($config)` amb `SIF_LEGACY_DB_*` (connexió read-only a `web_dev`) i reutilitza `DiscountSecretaryLegacySmtpProfile` per llegir l'únic `web_dev.params` actiu amb `TIPUS='autentificacioSecretaria'`, `DATAI/DATAF` vigents. Aquest registre aporta servidor, usuari, contrasenya i nom SMTP; `WEB_DEV_SMTP_TEST_RECIPIENT` només és la destinació QA.
- **No cal `SIF_DEV_SMTP_TEST_RECIPIENT` per a aquest worker AEAT en DEV.** El carregador compartit `load-runtime-secrets.php` encara deriva `SIF_NOTIFICATION_SMTP_ENABLED` de `SIF_DEV_SMTP_TEST_RECIPIENT` per als **altres workers**. Aquest worker utilitza la seva autorització específica + redirecció WEB per no dependre'n. No s'ha relaxat la política global ni cap altre consumidor SMTP.
- **PRE/PROD (sense canvis):** es mantenen `SIF_NOTIFICATION_SMTP_ENABLED="1"`, `SIF_NOTIFICATION_ALLOW_PRODUCTION="1"` i la font de credencials `SIF_SMTP_HOST/PORT/USERNAME/PASSWORD/FROM_EMAIL`; no es reutilitza automàticament `WEB_DEV_*` fora de DEV.

El `--dry-run` verifica els esdeveniments i projecta el pla **sense consultar el perfil SMTP ni provar la connexió**. Un resultat `READY` no demostra credencials vàlides ni lliurament. Si el perfil WEB no és accessible o hi ha diverses files actives, l'execució real falla abans de crear/modificar notificacions; no enviar a un compte alternatiu.

L'habilitació del correu no activa l'enviament fiscal a producció, ni anul·la cap preflight o release gate de l'AEAT.

## Falles, reintents i recuperació

- **Error anterior a l'SMTP:** `FAILED_PRE_SEND`, enregistrat en `notification_outbox` i `notification_delivery_attempt`. La recuperació requereix una decisió explícita.
- **Timeout o fallada durant l'SMTP:** `SENDING` / `AMBIGUOUS_REVIEW`; pot haver estat acceptat externament. **No reenviar automàticament**, reconciliar amb evidència.
- **Confirmació SMTP:** `SENT` significa lliurat al servidor SMTP, no pas obert o rebut a la bústia.
- **Reexecució del cron:** no genera un segon correu per a la mateixa clau. L'esdeveniment fiscal i la incidència no es modifiquen.
- **Falla del propi worker abans de tenir una base de dades operativa:** cap outbox dependent de la BD no pot oferir garantia d'avís. Cal vigilar externament l'error de cron/monitoratge de Comvive i els diagnòstics privats de worker AEAT. Una alerta real de fallada de BD necessita un monitor independent. No confondre aquest cas amb una incidència `REVIEW` persistida.

El mecanisme d'avisos de la intranet `AeatOperationalAlertPublisher` continua independent: ni la publicació al panell és un correu ni l'enviament del correu altera la publicació al panell.

## Proves exigides abans d'activar

1. `php sif/tests/run-aeat-incident-email-no-db.php` (polítiques i idempotència, sense xarxa).
2. En MySQL 8 de DEV, simular un `AEAT_REJECTED` amb esdeveniment real: dues files outbox independents i factura/incident correctament correlacionats.
3. Tornar a executar el cron: zero files noves i zero correus duplicats.
4. Simular `REVIEW` sense cap validació AEAT: avís correcte sense atribuir acceptació o rebuig falsos.
5. Simular `RETRY` transitori sense esdeveniment: cap correu. Verificar `DEAD_LETTER` i `FISCAL_PAYLOAD_CONFLICT`.
6. Comprovar a DEV el redireccionament a la bústia QA; no s'envien missatges a les dues bústies de producció.
7. Provocar un error SMTP després del claim: l'outbox queda `SENDING` i l'operador ha de reconciliar-lo; no es reenvia.
8. Verificar que una incidència o esdeveniment amb hash o UUID inconsistent impedeix el correu i queda pendent de revisió.
9. Resoldre una incidència amb una acció `RESOLVE` legítima: dues notificacions addicionals `AEAT_INCIDENT_RESOLVED`, amb referència a l'acció i sense afirmar acceptació fiscal. Reexecutar i comprovar que no es dupliquen.
10. Reobrir una incidència abans de la tramesa del correu de resolució: no enviar un avís de resolució obsolet; revisar la notificació pendent.
11. Verificar els cron exit codes i documentar captura del mail, fila outbox, intent de lliurament i referències de l'incident original.

## Abast pendent

Un canvi d'estat de la incidència sense acció `RESOLVE` íntegra no es considera una resolució notificable. La vigilància quan falla completament la connexió del worker/cron a la BD requereix un sistema extern de monitoratge, independent de la base de dades.
