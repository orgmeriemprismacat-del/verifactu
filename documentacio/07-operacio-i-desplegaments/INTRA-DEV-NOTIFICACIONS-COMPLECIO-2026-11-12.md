# INTRA DEV · Notificacions: productors i proves locals — 12/11/2026

**Candidata #1691**, reconciliada inicialment amb `main@eacb2202a` i, després de publicar,
amb `main@05f5698ae` (#1719). Desenvolupament en branca;
sense fusió, desplegament, DDL live, secret configurat, flags o cron operatius.
[Encàrrec i límits](../../00-control/01-governanca/EXEC-INTRA-NOTIFICACIONS-CONTINUACIO-2026-11-12-01.md).

## Recorregut implementat

1. **WEB:** `web/app/inc/LegacyWebErrorLogger.php` conserva el diagnòstic original
   i crida `WebErrorNotificationLogger` per a nous `Error`/`Exception`. Els
   `Warning` i l'històric anterior no s'importen. Els codis numèrics es conserven;
   el detall lliure d'excepció només es representa com `RUNTIME_ERROR`.
2. **INTRANET:** `app/inc/missatgesError.php` i les fallades 5xx del shell
   `IntranetDevAccess` criden `IntranetErrorNotificationLogger`. No es canvia la
   resposta original ni s'envien correus des dels nous adaptadors.
3. Cada canal guarda un registre privat append-only a
   `private/notifications/errors.jsonl`, amb bloqueig, ID persistent, severitat,
   codi i data UTC. Si la captura falla, s'emet un diagnòstic neutre al log del
   servidor i continua la resposta original. Sense MySQL ni xarxa en aquest pas.
4. **WEB → INTRANET:** feed de només lectura a
   `https://web-dev.prisma.cat/ajax/errorNotificationsFeed.php`, POST signat amb
   HMAC SHA-256 de propòsit propi, data màxim ±90 s, límits de petició/resposta,
   host/entorn HTTPS DEV fixos. La petició només conté stream, offset i límit;
   mai destinataris. Un replay de lectura dins la finestra no té efectes d'escriptura.
5. `intranet/cli/sync-application-error-notificacions.php` importa el registre
   INTRANET i, si està habilitat, el WEB. Publica amb `NotificacionsService`,
   audiència actual d'`apartats` i `intra_dev` verificada; confirma el cursor
   després dels upserts. Una fallada reintenta els mateixos IDs. Un procés per
   origen, checkpoint atòmic, màxim 20 pàgines de 50 registres per execució.
6. **SIF:** manté el feed i el consumidor existents
   `cli/sync-sif-notificacions.php`. SIF continua sent la font de resolució de
   les incidències; llegir o descartar un avís no les resol.
7. Campana, `/notificacions/` i API comproven permisos vigents. La UI permet
   lectura, descart i «Mostrar més». Una resposta de polling antiga no pot
   restaurar una lectura anterior; un 401/403 neteja la safata visible.

Els correus existents de `web/app/inc/missatgesError.php` i els transports SMTP
no s'han modificat. No es declara cobertura universal de tots els logs o errors
fatals de PHP: es cobreixen exactament els hooks enumerats. Els fitxers antics i
bústies no es processen, i no es concedeixen retrospectivament avisos a rols nous.

## Correccions descobertes amb proves

- El bootstrap `app/inc/comprovarSessio.php` defineix `$root`. En els dos AJAX
  de notificacions canviava l'arrel del consumidor i provocava un include
  inexistent `app/app/NotificacionsService.php`. Ara s'executa en un àmbit local
  aïllat; el test HTTP executa el bootstrap real amb una sessió sintètica.
- La consulta directa AJAX revalida també els rols actuals de BD i les
  exclusions històriques (10/11/12/72), coherents amb la visibilitat d'aquest
  apartat. No depèn d'una còpia de rols guardada al navegador.
- `INTRANET_ALLOWED_ORIGINS` es pot carregar des del runtime privat: la seva
  absència feia que les mutacions POST DEV fossin rebutjades encara amb CSRF.
- S'han reconciliat els cinc conflictes amb main preservant l'històric de
  decisions, l'històric de descomptes, els seus ancestres de menú i les pantalles
  de pagaments/descomptes dins del shell compartit.

## Fitxers i dependències

INTRANET: shell, menú, `NotificacionsService`, `NotificationAudienceResolver`,
els AJAX, fragment, JS/CSS i migració d'apartat de la #1691, més:

- `app/ApplicationErrorNotificationJournal.php`
- `app/ApplicationErrorNotificationImporter.php`
- `app/ApplicationErrorNotificationFeedProtocol.php`
- `app/IntranetErrorNotificationLogger.php`
- `app/WebErrorNotificationClient.php`
- `app/IntranetErrorNotificationProducer.php`
- `app/inc/missatgesError.php`
- `app/IntranetRuntimeEnvironment.php`
- `cli/sync-application-error-notificacions.php`

WEB, sobre la release actual i conservant `PrismaWebLayout`/`WebRuntimeSecrets`:

- `app/inc/LegacyWebErrorLogger.php`
- `app/inc/WebErrorNotificationLogger.php`
- `app/inc/ApplicationErrorNotificationJournal.php`
- `app/inc/ApplicationErrorNotificationFeedProtocol.php`
- `public/ajax/errorNotificationsFeed.php`

Journal canònic a INTRANET i protocol canònic a WEB: les còpies portables són
dependències byte-idèntiques, verificades pel runner. Cap dependència executable
apunta a l'altre host, `codi-drive/` o `original/`. No pujar tests o exemples amb
credencials reals al públic. Només `public/` és DocumentRoot.

## Aplicació pendent a DEV

1. Verificar els rols reals i la fila única `/notificacions/` amb els diagnòstics
   del 11/11. Les dues taules, `ORIGEN_UPDATED_AT` i índexs ja s'havien confirmat
   existents: **no repetir els CREATE**. La migració de menú opcional no s'ha
   executat; no concedeix permisos sense el seu preflight.
2. Revisar/desplegar els fitxers i dependències del mateix candidat als canals
   correctes. PHP 8.4, mysqli, cURL i fsync; rellotges alineats. Per al servidor
   WEB, garantir que `public/.htaccess` permet el fitxer existent del feed sense
   que caigui al front controller; mantenir només el DocumentRoot públic.
3. En ambdós canals, `private/` ha de ser privat, local i escrivible pel PHP
   del servei. El codi crea `notifications/` amb 0700 i el registre amb 0600.
   El cron INTRANET ha de poder llegir/escriure el seu journal i els cursors,
   amb el mateix compte o permisos revisats. No s'accepten symlinks als fitxers.
4. Revisar les plantilles OFF:
   `intranet/config/notifications.runtime.example.ini` i
   `web/config/error-notifications.runtime.example.ini`. Fer servir una clau
   aleatòria dedicada de 32 bytes, representada per 64 hex minúscules, compartida
   només pels dos runtimes privats; no enganxar-la al xat/GitHub ni reutilitzar
   claus SIF, recuperació UC107 o SMTP.
5. Per a una prova restringida de captura: flags propis de captura WEB i INTRA.
   Per importar: `INTRA_ERROR_NOTIFICATIONS_SYNC_ENABLED`, base esperada
   `intra_dev`, i si correspon `INTRA_ERROR_NOTIFICATIONS_WEB_SYNC_ENABLED` més
   `WEB_ERROR_NOTIFICATIONS_FEED_ENABLED`. Per mostrar: flag existent
   `INTRA_NOTIFICACIONS_ENABLED`. Són independents; tots segueixen OFF als exemples.
6. Executar el consumidor privat amb PHP CLI i verificar un avís sintètic,
   replay, rol revocat, llegir/descartar i públic correcte. Només després
   configurar un cron privat segons el servei. SIF conserva els seus switches i
   HMAC separats. Aquest treball no ha programat cap cron ni activat cap flag.

**Operació del registre:** límit 64 MiB per canal. No hi ha rotació, purga o
reimportació automàtiques. Una falta d'espai, fitxer incomplet, canvi de stream
o cursor corrupte requereix inspecció privada i reconciliació; no eliminar ni
reiniciar el cursor per fer desaparèixer l'error. Cada lot ja publicat pot
repetir-se amb el mateix ID sense duplicar l'avís. Els permisos d'escriptura a
les taules de notificacions són necessaris per al compte del consumidor; no
s'ha canviat cap grant del hosting.

## Proves executades i límits

PHP CLI **8.4.24**, MySQL **8.4.13** en contenidor descartable i Chromium local;
només dades sintètiques. [Instruccions reproduïbles](../../intranet/tests/notifications/README.md).

| Prova | Resultat |
| --- | --- |
| Journal, recuperació després de fallada, concurrència de fitxer, cursors i protocol HMAC | 40 comprovacions PASS |
| Hooks WEB i INTRANET | 2 fixtures byte-idèntiques PASS; OFF, prod refusada, minimització i continuïtat del diagnòstic/resposta |
| Integració MySQL real | 26 comprovacions PASS: audiència, recipients, idempotència, rollback, revocació, SIF i upserts concurrents |
| Consumidor CLI real amb MySQL | 7 comprovacions PASS: captura, checkpoint, reintent i gates OFF/BD incorrecta |
| HTTP local amb API i bootstrap reals | 26 comprovacions PASS: sessió, expiració, rols, CSRF, origen, paginació i feed signat |
| Chromium | 12 comprovacions PASS: safata, XSS com a text, més avisos, lectura/descart, cursa de refresc, mòbil i revocació |
| Notificacions existents | runners de servei (26), productor (18), bridge SIF (16), projecció, cursor i shell (34) PASS |
| Reconciliació del shell | historial/menú (41), menú de pagaments (22), contracte visual (34) PASS |
| Diagnòstic WEB existent | `legacy_web_error_logger_test.php` PASS |

Dos controls estàtics heretats continuen fallant **igual que a
`main@eacb2202a`**: `test-access-manager-shared-shell.php` (1 comprovació literal
obsoleta de la crida `tree`) i `test-dev-validar-descomptes-entry.php` (11
expectatives de la disposició anterior de descomptes). Contrast reproduït;
no s'han canviat aquests tests ni el comportament de descomptes per ocultar-los.

L'HTTP local adapta les metadades HTTPS i la sessió està sembrada amb una
credencial sintètica. **No acredita** el TLS, Apache/rewrite, login corporatiu,
permisos/fitxers del hosting, HMAC real WEB/SIF, entrega SMTP, FTP o desplegament.
La prova SIF real entre hosts continua pendent; el seu projector s'ha provat
localment, sense connectar a PAY-DEV.

## Última reconciliació de main

La incorporació de #1719 preserva íntegrament la reparació de la cua de
descomptes; només el registre de decisions requeria conciliació manual.
El runtime de notificacions és byte-idèntic al candidat provat. Reexecutats
els runners offline de notificacions, la nova regressió de bootstrap de la
cua (51 comprovacions) i les taules DOM de descomptes (93 comprovacions), PASS.
No s’ha modificat la seva política, dades ni desplegament.
