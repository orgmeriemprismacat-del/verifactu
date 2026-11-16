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

### Variables privades (totes explícites)

- `SIF_AEAT_INCIDENT_MAIL_ENABLED="1"`: habilita el planejament i l'enviament del worker. Per defecte, no fa cap mutació ni cap SMTP.
- `SIF_NOTIFICATION_SMTP_ENABLED="1"`: autoritza l'adaptador SMTP existent. És un **flag**, no la font de credencials.
- **DEV: SMTP de Secretaria sense duplicació de secrets.** El worker consulta via `ConnectionFactory::makeLegacy($config)` la connexió WEB de només lectura definida per `SIF_LEGACY_DB_*`, comprova `DATABASE()=web_dev` i reutilitza `DiscountSecretaryLegacySmtpProfile`. El perfil és l'únic registre actiu de `web_dev.params` amb `TIPUS='autentificacioSecretaria'` i vigència `DATAI/DATAF`. Les credencials SMTP de DEV **no** es llegeixen de `SIF_SMTP_*` ni s'hi aplica fallback. És la mateixa font que els avisos USOC/descomptes.
- **DEV: QA obligatòria.** `SIF_DEV_SMTP_TEST_RECIPIENT` ha de ser vàlid i, si PAY declara `WEB_DEV_SMTP_MODE`, aquest ha de ser `redirect` amb `WEB_DEV_SMTP_TEST_RECIPIENT` coincident. PHPMailer redirigeix **tots dos avisos** a la bústia QA; mai als destinataris de producció. Els flags i la bústia QA continuen al runtime privat de PAY, no a INTRA.
- **PRE/PROD (sense canvis de font):** continuen requerint `SIF_SMTP_HOST`, `SIF_SMTP_PORT`, `SIF_SMTP_USERNAME`, `SIF_SMTP_PASSWORD` i `SIF_SMTP_FROM_EMAIL`, a més de `SIF_NOTIFICATION_ALLOW_PRODUCTION="1"`. No s'ha autoritzat traslladar automàticament credencials des de `web_pre/gestio` a aquests entorns.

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
