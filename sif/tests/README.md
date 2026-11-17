# Proves locals SIF (PHP/MySQL)

## UC-015 / UC-058 · Correu de PACK amb registre AEAT (17/11/2026)

- `php sif/tests/run-pack-mail-aeat-gate-no-db.php`: prova amb PDO sintètic els estats AEAT iguals que CURS, dues factures vinculades, duplicats idempotents, absència de factura, errors de lectura, i la connexió als dos compositors PACK i al worker SMTP.
- La política aïllada s'ha comprovat localment amb PHP 8.4 (23 assercions); la suite de la branca completa, el MySQL8, la conciliació real AEAT TEST, el PDF i l'enviament SMTP QA **no estan acreditats**. [Decisió](../../00-control/01-governanca/DEC-SIF-PACK-MAIL-AEAT-GATE-2026-11-17-01.md).

## UC-014 · Continuïtat del destinatari fiscal entre fraccions (16/11/2026)

- `php sif/tests/run-uc014-billing-continuity-no-db.php`: prova canvis de NIF/IDOtro, nom, domicili, adreça, CP i població entre fraccions d'una mateixa matrícula. Canvi només d'email no canvia el destinatari fiscal.
- `php sif/tests/run-uc014-pay-billing-check-no-db.php`: client PAY HMAC sense xarxa, contrast de l'endpoint esperat, èxit només amb comprovació SIF explícita, resposta 409 d'alerta, 503 fail-closed i IDPAG invàlid.
- `php sif/tests/run-uc014-second-fraction-recipient-no-db.php`: contracte d'assignació de factura existent a **un únic receptor per CHARGE**. No anul·la el nou guard de **continuïtat de CURS**.
- `sif/database/diagnostics/2026_11_16_uc014_second_fraction_incident_readonly.sql` i [runbook PAY-DEV](../../documentacio/07-operacio-i-desplegaments/PAY-DEV-UC014-SEGONA-FRACCIO-INCIDENT-2026-11-16.md): ordre bancària aprovada però pendent de conciliació, sense reintents de cobrament.
- **38/38 casos PHP natius PASS** amb PHP 8.4.24 en fixtures aïllades i blobs GitHub exactes (11 assignació a F1, 13 continuïtat fiscal, 5 client HMAC PAY i 9 recorregut SIF amb PDO sintètic). `php -l` PASS als fitxers de test i serveis nous exercitats. [Evidència i límits](../../documentacio/05-proves-i-evidencies/UC-014/2026-11-16-fiscal-continuity-38-php-tests.json). Encara falten MySQL8 real, HTTP/HMAC a PAY-DEV, frontend, OTP, concorrència, FTP i reprocessament auditat del mateix DS_ORDER.

## UC-014 · Segona fracció signada amb F1 anterior completa (16/11/2026)

- **PHP, sense BD:** `php sif/tests/run-uc014-second-fraction-recipient-no-db.php` comprova un nou cobrament sobre F1 antiga ja cobrada (sense imputacions històriques), cobrament mixt amb mateix/diferent receptor, integritat de l'ALTA, prova absent, duplicats i IDOtro. **11/11 casos PHP natius PASS** en una fixture local aïllada PHP 8.4.24, amb blobs exactes de guard/test/autoload/UC087/excepció, PDO sintètic i catàleg de països substituït per stub ES/FR/DE; no acredita MySQL/HTTP ni checkout complet. [Evidència exacta](../../documentacio/05-proves-i-evidencies/UC-014/2026-11-16-segona-fraccio-recipient-native.json).
- **MySQL, només SELECT:** `sif/database/diagnostics/2026_11_16_uc014_second_fraction_incident_readonly.sql` investiga DS_ORDER 837771993415, cua INCIDENT i F1 A2026/2942, sense tocar diners ni AEAT.
- **Runbook:** [incidència real, guard per rebut i recuperació segura](../../documentacio/07-operacio-i-desplegaments/PAY-DEV-UC014-SEGONA-FRACCIO-INCIDENT-2026-11-16.md). Un INCIDENT no es reprocessa amb el cron normal i la PR no ho modifica.

## UC-1764 · Auditoria de codi temporal, diagnòstic BD i revalidació (16/11/2026)

- **Node, sense BD:** `node sif/tests/run-uc1764-audit-schema-contract-no-db.cjs` inspecciona la migració, els 46 camps, el diccionari, la consulta SQL read-only i el contracte d'events OTP (`OTP_CODE_REJECTED`, `OTP_ATTEMPTS_EXHAUSTED`, `OTP_CODE_EXPIRED`, `OTP_REQUEST_RATE_LIMITED` i `OTP_SMTP_UNCERTAIN`). **Encara no executat com a test Node del repositori**; 18 comprovacions equivalents sobre els continguts llegits a GitHub s'han satisfet estàticament.
- **PHP, sense BD:** `php sif/tests/payment_access_otp_policy_no_db.php` continua sent el test existent de firma/TTL/entorn; la seva execució real no està acreditada en aquesta revisió.
- **MySQL, només lectura:** `sif/database/diagnostics/2026_11_16_uc1764_payment_access_schema_readonly.sql`, a phpMyAdmin de `sif_dev`: 3 taules, 46 columnes, 8 índexs, 9 CHECKs i 1 FK. **No executat al servidor ni requereix ROOT/performance_schema.**
- **E2E pendents:** PHP real de PAY-DEV, SMTP QA, 403 pre-OTP, sessions/cookies, 5 errors, revocació, fraccionament/Redsys sandbox i resguard. No fer càrrecs LIVE de diagnòstic.
- [Estat verificat, límits i correspondència amb main](../../documentacio/04-casos-us/UC-1764/03-revalidacio-main-esquema-i-auditoria-2026-11-16.md).


## UC-058/111 · SELECT del ledger i vinculació al journal (27/10/2026)

`php sif/tests/run-uc058-uc111-journal-membership-no-db.php` verifica `prepare/execute/fetchColumn` silenciosos del journal i els estats `00000/02000`; la regressió `run-uc058-outbox-pdo-guards-no-db.php` també comprova error de `fetch()` del ledger. Amb PHP 8.4.24 local s'han executat **9/9** casos de journal amb el test versionat exacte i mètode real copiat en una classe reduïda, i **22/22** de helpers exactes del ledger en fixture local. **Cap** dels dos resultats és execució de les classes completes. Les tres mutacions negatives fan fallar els probes. Gate offline: **21 suites preparades, NO executades en checkout complet**. [Dossier](../../documentacio/04-casos-us/UC-058/2026-10-27-shared-delivery-journal-silent-fetch.md) · [Evidència](../../documentacio/05-proves-i-evidencies/UC-058/2026-10-27-shared-delivery-journal-silent-fetch.json). MySQL8, concurrència, SMTP, HTTP i DEV pendents a #1239; PR UC-111 #1109 requereix reconciliació.

## UC-058 · Regressió real de productor outbox i idempotència (27/10/2026)

`SIF_ENV=local php sif/tests/run-uc058-outbox-enqueue-idempotency-no-db.php` s'ha executat amb PHP 8.4.24 sobre **cinc fitxers idèntics als blobs GitHub**: **25/25 PASS**, PDO sintètic, sense MySQL, SMTP, HTTP ni diners. Prova consultes que fallen silenciosament, duplicats SQLSTATE 23000, identitat immutable post-`INSERT`, UUID, `fetch` sense fila versus error i normalització de camps; inclou dues variants d'outbox compartit amb UC-111 (sense provar el seu journal). **5 mutacions negatives** detectades i restauració SHA verificada. Gate `run-uc058-implementation-offline.php`: **20 suites preparades, NO executades sobre checkout complet**. [Dossier](../../documentacio/04-casos-us/UC-058/2026-10-27-enqueue-idempotency-silent-pdo.md), [evidència exacta](../../documentacio/05-proves-i-evidencies/UC-058/2026-10-27-enqueue-idempotency-native-php84.json). Resta acceptació #1239.

## UC-058 · Ledger central: ACK de SELECT, ATTEMPT_NO i INSERT/UPDATE (27/10/2026)

`php sif/tests/run-uc058-outbox-pdo-guards-no-db.php` exercita per reflexió el servei real `NotificationOutboxDeliveryService` amb PDO sintètic; rebutja `prepare/execute=false`, comptadors invàlids i actualitzacions de zero/múltiples files. Està inclòs al gate `run-uc058-implementation-offline.php`, ara **19 suites preparades**. La prova versionada **no s'ha executat sobre checkout complet**: localment s'han executat **21/21 assercions dels mètodes exactes en una classe reduïda**, amb FNV concordant amb GitHub, i 3 mutacions negatives. Cap MySQL/SMTP/HTTP/DEV. [Dossier](../../documentacio/04-casos-us/UC-058/2026-10-27-core-outbox-pdo-ack-guards.md), [evidència](../../documentacio/05-proves-i-evidencies/UC-058/2026-10-27-core-outbox-pdo-ack-guards.json), [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).

## UC-058 · SELECT i WAIT_DOCUMENT del worker privat (27/10/2026)

`php sif/tests/run-uc058-private-read-silent-pdo-no-db.php` conté **12 escenaris de PDO fals** per detectar `prepare/execute/fetchAll` fallits, distingir lot buit i UUID inexistent reals, i exigir una sola fila actualitzada en ajornar documents fiscals (`WAIT_DOCUMENT`). El test usa dobles per compositor, claim i transport, sense SMTP. `run-uc058-implementation-offline.php` inclou ara **18 suites preparades**; el gate complet del checkout **NO executat**. Només s'han executat 12 proves sobre fragments reduïts del worker i 12 comprovacions estructurals dels fitxers GitHub, no les 18 suites. [Dossier](../../documentacio/04-casos-us/UC-058/2026-10-27-private-worker-pdo-select-fail-closed.md), [evidència](../../documentacio/05-proves-i-evidencies/UC-058/2026-10-27-private-worker-silent-pdo-entry-fences.json). MySQL8/SMTP/HTTP/DEV pendents #1239.

## UC-058 · Historial i auditoria fail-closed davant d'errors SQL silenciosos (27/10/2026)

`SIF_ENV=local php sif/tests/run-uc058-operator-transaction-fences-no-db.php` cobreix ara **25/25 casos PASS natius de PHP 8.4.24** amb PDO sintètic, inclosos `execute()===false`, `fetchColumn()===false` i `rowCount()===0` a l'historial, auditoria i conciliació SMTP. Tres mutacions negatives del codi han activat els errors esperats; els **18/18 casos del CLI aïllat** també passen. [Dossier i evidència](../../documentacio/04-casos-us/UC-058/2026-10-27-retry-silent-pdo-audit.md). El gate de **17 suites segueix sense executar-se sobre un checkout complet** i no hi ha MySQL8/SMTP/HTTP/DEV verificats (#1239).

## UC-058 · ACK transaccional de requeue/conciliació (27/10/2026)

`php sif/tests/run-uc058-operator-transaction-fences-no-db.php` conté regressions amb PDO fals per al reintent pre-SMTP i la conciliació manual d'acceptació: `BEGIN` fals/amb excepció després d'obrir transacció, `COMMIT` fals/amb excepció, camí confirmat i UUID no canònics rebutjats abans de SQL. Cap correu, BD ni cobrament real. El CLI valida també l'UUID de `--attempt` i evita canvis d'estat en modes contradictoris. `php sif/tests/run-uc058-implementation-offline.php` inclou **17 suites preparades**; encara **no executades sobre checkout complet de la candidata #1331**. L'acceptació conjunta MySQL8/HTTP/SMTP/DEV continua a [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). No activar flags ni merge/deploy per aquestes verificacions de codi.

## UC-006 — baixa econòmica i recuperació (27/10/2026)

`php sif/tests/run-uc006-cancellation-replay-no-db.php` executa 23 mètodes de
validador/replay amb repositori real i doble PDO; no obre BD ni certifica locks
MySQL. `php sif/tests/run-uc006-tests.php` exigeix una BD MySQL local descartable
`sif_test*`, aplica migracions i buida dades mitjançant els guards existents.
Inclou ara casos/replay i auditoria composta amb HTTP local.

**Tall final de compleció: 184 PASS / 0 FAIL.** A més del SIF local, la suite
requereix les BDs acadèmiques sintètiques locals `sif_test_uc006_web`,
`sif_test_uc006_moodle` i `sif_test_uc006_moodle_previous`, amb grants de l'usuari
de proves. Comprova el client Intranet real amb HMAC/cURL, WEB, els dos campus,
recuperació i dos processos concurrents. Els subprocessos han d'heretar les
mateixes extensions PHP (`PHPRC` si s'usa un php.ini privat).

La frontera HTTP d'Intranet es prova amb
`php intranet/tests/uc006-endpoint-http-test.php` (23/23) i la UI amb
`node intranet/tests/uc006-cancellation-browser.test.cjs` (5/5, Playwright/Chromium).
[Reproducció, configuració i límits](../../documentacio/04-casos-us/UC-006/16-complecio-implementacio-2026-10-27.md).
El tall anterior 154/18 es conserva a l'auditoria històrica; no és l'estat final.

UC-029a: `php sif/tests/run-uc029a-tests.php` executa 12 fitxers amb lock MySQL i processos aïllats, incloent HTTP local. Requereix BD local dedicada `sif_test*` i restaura fixtures. [Resultats i límits del 27/10/2026](../../documentacio/05-proves-i-evidencies/UC-029a/2026-10-27-complet.md).

**UC-088 completada localment (27/10/2026):** [acceptació i límits](../../documentacio/04-casos-us/UC-088/21-completitud-implementacio-2026-10-27.md). Els runners `run-uc088-*-mysql.php` cobreixen persistència, intents, scope, callback real amb MAC sintètica, notificacions, HTTP local i concurrència multiprocés; usen únicament MySQL `sif_test*`. Els contracts purs/estàtics es descobreixen amb `run-uc088-*-no-db.php` i `run-uc088-*-static.cjs`; el checkout té proves PHP i JS a `web/tests/uc088_recipient_*`. La CI UC-088 executa tots aquests grups. Les proves activen/restauren el flag només dins les fixtures; les plantilles romanen OFF.

## UC-082 — conciliació, panell i resolucions (27/10/2026)

`php sif/tests/run-uc082-mysql.php` executa comparació, permisos, reparació UC047,
recuperació després del commit WEB, verificació i adaptadors HTTP/CLI reals.
Requereix `SIF_ENV=test`, MySQL 8.4 local amb DSN explícit de `sif_test`,
PHP 8.4 amb PDO MySQL/mbstring i permisos per crear/eliminar únicament les
fixtures efímeres amb sufix aleatori. No buida `sif_test` ni carrega migracions
sobre dades d'aplicació. `node sif/tests/uc082-panel.test.cjs` comprova la
interfície amb DOM/fetch simulats. [Contracte i evidència](../../documentacio/04-casos-us/UC-082/README.md).
## UC-076 — consumidor real i proves locals d'Intranet (26/10/2026)

`php intranet/tests/test-uc076-subsanation-workflow.php` des de l'arrel executa
el consumidor Intranet contra `FiscalSubsanationWorkflow`, l'aprovador i el
writer SIF reals amb SQLite en memòria: 38 comprovacions de contracte i errors.
No carrega `TestDatabase::fresh`, migracions, HTTP ni BD d'aplicació.
Els altres runners cobreixen permisos, CSRF, origen, sessió local i DOM/fetch;
[ordres, resultats i límits](../../documentacio/05-proves-i-evidencies/UC-076/2026-10-26-intranet/README.md).

## UC-076 — comprovació acotada sense BD (26/10/2026)

**Implementació posterior:** `php sif/tests/run-uc076-implementation.php` executa
el workflow i l'executor reals amb una fixture SQLite `:memory:`; requereix
`pdo_sqlite`, DOM/XML i PHP 8. No carrega migracions d'aplicació ni connecta a
MySQL. Les transaccions, FK i claus úniques són SQLite; s'omet FOR UPDATE i
els locks nominals són sintètics. No acredita locks/concurrència de MySQL.
[Fonts, resultats i recuperació](../../documentacio/05-proves-i-evidencies/UC-076/2026-10-26-implementation/README.md).

`php sif/tests/run-uc076-offline.php` executa una allowlist de proves PHP i
contractes estàtics; no carrega configuració operativa, no invoca `TestDatabase`
ni executa migracions, workers, HTTP o AEAT. Requereix PHP 8 amb DOM/XML.
Inclou errors de BEGIN/COMMIT/rollback simulats; no és una prova de durabilitat
o concurrència MySQL. [Tall, resultats i límits](../../documentacio/05-proves-i-evidencies/UC-076/2026-10-26/README.md).


> **Bases de dades (confirmació 10/10/2026):** [Matriu de bases de dades per entorn](../../documentacio/05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md). PAY = `sif_dev`/`sif_test`/`sif_pre`/`factures`; WEB = `web_dev`/`web_pre`/`gestio`; INTRANET = `intra_dev`/`intra_pre`/`intranet_prisma`. WEB i INTRANET **no tenen un esquema TEST independent confirmat**. Aquesta informació és de nomenclatura, no acredita el desplegament ni la configuració efectiva.

> Les bases de dades `sif_legacy_test` i `sif_legacy_intranet_test` citades més avall són fixtures locals de la suite SIF, **no** bases WEB/INTRANET TEST de l'arquitectura desplegada.

L'entorn instal·lat el 2026-09-17 usa PHP 8.4.25 CLI NTS x64 i MySQL
Community 8.4.10. Els binaris, les dades, les credencials i els logs viuen
exclusivament a `sif/var/`, exclòs de Git. No requereix Composer ni servei
Windows global. MySQL escolta només a `127.0.0.1:3307`, amb MySQL X desactivat.

## Com interpretar aquest README

Les instruccions d'execució són vives. En canvi, els recomptes i execucions datades que apareixen més avall són **evidència històrica del commit/tall indicat** i no s'han d'usar com a resultat de `main` actual.

Per validar un PR o desplegament cal executar la suite/checks sobre el commit objectiu i conservar la nova evidència. No s'ha de traslladar automàticament un “passed” antic a codi posterior.

## UC-088: contractes natius i comprovacions estàtiques

El workflow `uc088-shared-worker-failclosed.yml` descobreix tots els runners
`run-uc088-*-no-db.php` i `run-uc088-*-static.cjs`, també els nous que es vagin
afegint. Un job separat executa `run-uc088-*-mysql.php` sobre una instància
MySQL 8.4 sintètica i prescindible. Amb PHP 8.4 i Node 24 disponibles, els
contractes sense BD es poden executar des de l'arrel
del repositori amb Bash:

```bash
for test_file in sif/tests/run-uc088-*-no-db.php; do
  php -l "$test_file" && php -d date.timezone=Europe/Madrid "$test_file" || exit 1
done
for test_file in sif/tests/run-uc088-*-static.cjs; do
  node "$test_file" || exit 1
done
```

Els runners PHP exerceixen els serveis reals amb dades sintètiques i, quan
cal, dobles de PDO. Els runners JavaScript contrasten contractes del codi
font; no substitueixen l'execució PHP. Aquest grup no connecta a MySQL,
Redsys ni AEAT, i no acredita concurrència ni desplegament. Les proves amb
MySQL es mantenen separades i requereixen l'entorn `sif_test*` aïllat i les
proteccions descrites més avall.

## Execució en aquest ordinador

Des de l'arrel del repositori, amb PowerShell:

```powershell
./sif/scripts/local-test.ps1 -Action Start     # només si MySQL està aturat
./sif/scripts/local-test.ps1 -Action Migrate
./sif/scripts/local-test.ps1 -Action Test
./sif/scripts/local-test.ps1 -Action Preflight
./sif/scripts/local-test.ps1 -Action GoNoGo
./sif/scripts/local-test.ps1 -Action Stop      # atura únicament aquesta instància
```

El helper carrega `sif/var/test-env.json` i restaura les variables del procés
quan acaba. `Test`, `Migrate`, `Preflight` i `GoNoGo` retornen el codi de sortida
PHP. No s'ha afegit PHP al PATH global: el helper usa el binari local.

`Test` buida les 63 taules de negoci/control de **sif_test** en el tall documentat i conserva el ledger de
migracions. No s'ha d'executar contra dades a conservar. Exigeix `SIF_ENV=test`,
nom `sif_test` o `sif_test_*`, i comprova també el nom real de la connexió.
Un lock MySQL impedeix dues suites simultànies a la mateixa BD.

`Preflight` comprova infraestructura SIF i l'esquema complet. `GoNoGo` inclou
legacy i Redsys, però el seu `GO` només és tècnic: sempre retorna
`scope=technical_preflight_only` i `production_authorized=false`. No executa
la suite ni acredita les portes G1..G7, permisos, restauració o homologació.
Les BD `sif_legacy_test` i `sif_legacy_intranet_test` poden romandre buides per a la suite general: no s'inventen dades de negoci ni claus Redsys per fer passar comprovacions. Els scripts UC-004 que llegeixen dades llegades requereixen, en canvi, fixtures sintètiques o una preproducció controlada amb les taules necessàries.

## Reproducció en un altre entorn

Descarregar els paquets oficials:

- [PHP per a Windows](https://www.php.net/downloads.php?os=windows&version=8.4).
- [MySQL Community 8.4](https://dev.mysql.com/downloads/mysql/8.4.html).

PHP necessita `pdo_mysql`, `openssl` i `mbstring`; configurar
`date.timezone=Europe/Madrid`. Crear una instància MySQL 8 aïllada i les BD
`sif_test`, `sif_legacy_test` i `sif_legacy_intranet_test` amb `utf8mb4_unicode_ci`. L'usuari de tests té
privilegis només sobre aquestes BD; no és un usuari operatiu de producció.

Configurar variables d'entorn (o el JSON local del helper Windows):

```text
SIF_ENV=test
SIF_DB_DSN=mysql:host=127.0.0.1;port=3307;dbname=sif_test;charset=utf8mb4
SIF_DB_USER=sif_test
SIF_DB_PASSWORD=<secret local>
SIF_LEGACY_DB_DSN=mysql:host=127.0.0.1;port=3307;dbname=sif_legacy_test;charset=utf8mb4
SIF_LEGACY_DB_USER=sif_test
SIF_LEGACY_DB_PASSWORD=<secret local>
SIF_LEGACY_INTRANET_DB_DSN=mysql:host=127.0.0.1;port=3307;dbname=sif_legacy_intranet_test;charset=utf8mb4
SIF_LEGACY_INTRANET_DB_USER=sif_test
SIF_LEGACY_INTRANET_DB_PASSWORD=<secret local>
```

Amb PHP al PATH, els comandaments portables són:

```text
php sif/scripts/run-migrations.php
php sif/tests/run-tests.php
php sif/scripts/preflight-sif.php
php sif/scripts/go-no-go-preproduction.php
```

Per UC-004, la branca d'auditoria incorpora també el flux CLI segur basat en dades autoritatives:

```text
php sif/scripts/preflight-invoice-before-payment-from-legacy.php
php sif/scripts/preview-invoice-before-payment-from-legacy.php --inscriptions=11,12 --entity-id=7 --created-by=usuari
php sif/scripts/process-invoice-before-payment-from-legacy.php --inscriptions=11,12 --entity-id=7 --created-by=usuari --expected-fingerprint=<sha256>
```

El segon pas només prepara el payload i el fingerprint. El tercer torna a llegir les dues BDs llegades i **no emet** si el fingerprint ha canviat. Tots tres scripts refusen `SIF_ENV=production` en aquest tall.

## Migracions i recuperació

`MigrationRunner` és compartit entre script, tests i preflight. Aplica SQL
ordenat i registra nom/SHA-256 només quan el fitxer acaba correctament.
Una migració aplicada canviada o absent bloqueja l'execució; crear migracions
additives per evolucionar un esquema ja desplegat. El preflight contrasta
cada hash, les 63 taules esperades en el tall documentat i les columnes declarades en CREATE/ADD COLUMN.
No és una comparació completa de tipus, índexs, triggers o grants.

El conjunt vigent en el tall documentat, després del reforç UC-004 del 2026-09-29, conté onze fitxers de migració: s'ordenen pel
nom complet, no pel sufix numèric (hi ha sufixos repetits en dates diferents).
`.gitattributes` fixa LF per a aquests SQL. Això evita que el checkout de
Windows canviï els bytes i invalidi els hashes del ledger; la comprovació
SHA-256 continua sent estricta, sense ignorar diferències de contingut.

`MigrationInfrastructureTest` executa les migracions reals, comprova que la
reexecució conserva dades, detecta hashes/taules/columnes alterats, verifica
la neteja de dades i el restabliment de foreign keys, i rebutja una segona
suite o l'entorn productiu abans de buidar la BD. Les proves de preflight i
go/no-go executen també els CLI amb `PHP_BINARY`, validen JSON i codis de
sortida i comproven que un `NO-GO` no s'amaga darrere de la presència dels
fitxers. No envien peticions a Redsys ni a AEAT.

MySQL fa commits implícits de DDL. Una fallada parcial no es desfà amb
ROLLBACK: no manipular el ledger per simular èxit. En aquesta instància
prescindible, després del primer error 1064 de `ROW_NUMBER`, s'ha recreat
únicament `sif_test` i s'han tornat a aplicar les sis migracions. En una BD
amb dades cal recuperació revisada/restauració abans de reintentar.

La correcció de quoting de `ROW_NUMBER` a 000005 precedeix la seva primera
aplicació completa local. Un altre entorn que ja en tingui un hash registrat
no l'acceptarà silenciosament: cal revisar la seva situació explícitament.

Les proves actuals combinen tests executables i comprovacions estàtiques.
El smoke de concurrència existent és seqüencial; una suite verda no acredita
concurrència real multiprocés, integració dels canals, restauració ni AEAT.

## Evidència local

Els logs d'execució es conserven a `sif/var/evidence/`, fora de Git. Els
fitxers amb prefix `2026-09-23-` documenten la represa sobre el codi integrat,
inclosa una instal·lació de les nou migracions en una BD temporal buida i la
seva reexecució. La BD temporal s'elimina després de la comprovació.
Una prova anterior no valida canvis de codi posteriors: contrastar sempre
el manifest de hashes de l'execució amb els fitxers que es volen desplegar.

### Execució completa del 2026-09-24

Els fitxers `sif/var/evidence/2026-09-24-infra-*` documenten aquella validació:
deu migracions en instal·lació buida i reexecució idempotent, 62 taules de model,
lint de 328 PHP i **378 passed, 0 failed** a la suite completa. El manifest no
presenta canvis de fonts durant aquella execució.

**Aquesta evidència és anterior als canvis UC-004 del 2026-09-29 i no els valida.**
La branca afegeix una onzena migració (`2026_09_29_000009_guard_uc004_inscription_coverage.sql`),
la taula `invoice_before_payment_coverage`, el repositori `InvoiceBeforePaymentCoverageRepository`,
un backfill de factures SIF `EMESA_ABANS_COBRAMENT=1` des de `fact_rels INSCRIPCIO/ORIGIN`
i amplia `InvoiceBeforePaymentServiceTest`. L'esquema esperat passa a 63 taules. Aquell tall requeria tornar a executar `Migrate`, `Test` i `Preflight` en una BD `sif_test` aïllada
i conservar un manifest/evidència nou.

`Preflight` retorna exit 0. `GoNoGo` retorna exit 1/NO-GO per la clau Redsys
absent i les taules legacy `inscripcions`, `curs`, `regal` i `respGrups` absents.
Les proves AEAT fan servir dobles de transport; no s'ha enviat res a serveis
externs. La validació local no substitueix les portes de producció.


## Comprovació consolidada després dels merges del 08/10/2026

GitHub Actions no està disponible. El commit actual de main requereix evidència nova:
les execucions històriques no certifiquen els canvis recents.

Validador estàtic (no connecta a la BD):

```powershell
./sif/var/runtime/php/php.exe sif/scripts/validate-consolidated-main.php
```

Amb les dades locals exclusivament de prova configurades a `sif/var/test-env.json`,
el validador complet utilitza el helper Windows existent:

```powershell
./sif/scripts/local-test.ps1 -Action ValidateConsolidated
```

Aquest segon comandament executa la suite general, que reinicialitza
la BD local de proves `sif_test*`. Les proteccions existents exigeixen
`SIF_ENV=test`, localhost i el nom explícit de BD de test.

El validador també invalida el resultat si es modifica algun PHP, una migració
SQL, un exemple de configuració o el helper local mentre s'executen les proves,
si apareix o desapareix algun d'aquests fitxers, o si canvia el commit de Git.
Verifica que l'informe JSON s'hagi desat íntegrament, amb permisos restringits
quan el sistema de fitxers ho permet. Un resultat invalidat **no acredita**
la versió analitzada, encara que el runner MySQL retorni codi 0.

Els resultats queden a `sif/var/evidence/consolidated-*.json`
(fora de Git), amb els hashes de les fonts, les comprovacions de sintaxi i,
només quan s'executa la suite, el resultat dels tests de CURS, PACK, GRUP,
REGAL i USOC. Ni una validació estàtica ni una suite local satisfactòria
equivalen a preproducció validada o autorització de desplegament.

## Emissió → cua → worker → PDF READY: matriu local real

`php sif/tests/run-pdf-worker-e2e.php /ruta/privada/nova`

Requereix una BD MySQL local exclusiva `sif_test_pdf_qr_<dígits>` amb
`SIF_ENV=test` i les variables de connexió de tests. **Reinicialitza les
dades d'aquesta BD a cada cas**; no utilitzar una BD compartida. El directori
de sortida ha de ser nou, amb el pare existent, i fora de `public/`.

Emet dades sintètiques mitjançant els serveis reals: F1, R1-I, R1-S i F1
de 100 línies, amb tFPDF i Dompdf. Comprova el job creat durant l'emissió,
`COMPLETED`, document `READY`, hash generat/BD/rellegit i absència de treball
nou o factures noves en repetir el worker. Conserva `e2e-results.json`,
PDFs i `manifest.json`; aquest últim es passa localment a
`sif/scripts/verify-custodied-pdf-qr.php` per a lectura òptica independent.
El runner de generació no declara PASS òptic pel seu compte. No accedeix
al hosting ni envia dades a AEAT. Evidència inicial completa:
`documentacio/05-proves-i-evidencies/2026-10-14-pdf-worker-sql-e2e.json`.

## Aïllament del carregador (UC-044, 26/10/2026)

`run-tests.php` conserva el guard d'entorn/BD, les migracions i el lock global.
Executa seqüencialment cada fitxer `*Test.php` en un procés PHP independent
mitjançant `run-test-file.php`. El worker verifica la BD de test i que la
connexió del pare encara sigui propietària del lock, abans de carregar el fitxer.
No s'executen dos fitxers simultàniament sobre la mateixa BD.

Un error de càrrega, constructor, sintaxi, redeclaració fatal o sortida prematura
continua sent una fallada i fa retornar exit 1, però permet obtenir els resultats
dels altres fitxers. Un fitxer amb càrrega parcial no s'executa com si estigués
complet. El pare només accepta recomptes estructurats d'un worker finalitzat;
la sortida d'un test no decideix els recomptes. Un fitxer interromput compta com
una fallada de procés; els seus recomptes incomplets no s'afegeixen al total.

Els dobles compartits entre fitxers han de declarar `require_once` explícit
(o residir a `Support/` amb autoload). El filtre de classes evita executar dues
vegades els tests d'un fitxer inclòs com a dependència d'un altre.

`php sif/tests/run-test-runner-no-db.php` executa 12 contractes del carregador
amb bootstrap/BD sintètics en subprocessos; no connecta a MySQL. Aquesta prova
no substitueix l'execució completa amb una BD aïllada. La comparació amb main
instrumentat utilitza el mateix carregador i les mateixes fixtures d'infraestructura.

## UC-036 — MySQL i circuit PDF/HTTP signat local (27/10/2026)

`php sif/tests/run-uc036-documents-mysql.php` i
`php sif/tests/run-uc036-signed-download-mysql-http.php` exigeixen una BD local
exclusiva `sif_test_uc036*` i `SIF_ENV=test`; reinicialitzen les fixtures sota lock.
El segon necessita GD, Poppler i zbarimg: genera un PDF fiscal amb el worker i
verifica òpticament els bytes descarregats de l'endpoint HTTP amb HMAC real.
[Configuració, resultats i límits](../../documentacio/04-casos-us/UC-036/2026-10-27-mysql-http-pdf.md).

## UC-029 — alta de saldo monetari (27/10/2026)

`php sif/tests/run-uc029-tests.php --unit` valida el builder sense BD.
`php sif/tests/run-uc029-tests.php` requereix la BD sintètica SIF test segura;
neteja fixtures amb TestDatabase i usa el lock compartit amb la suite global.
Inclou creació/reintents, auditoria, separació de lots de factura, rollback i
regressions de compensació/rebuts. `--extended` afegeix la classe bancària UC002;
consultar els errors preexistents a l'[evidència del tall](../../documentacio/05-proves-i-evidencies/UC-029/2026-10-27.md).
No executar aquests tests contra dades operatives.

### Compleció UC029 — circuit d’alta i revisió

El runner focal ara també prova `CreditCreationWorkflow`, API HTTP signada,
client Intranet real, CLI real i dues confirmacions simultànies amb connexions
MySQL independents. `node intranet/tests/credit-creation.browser.cjs` prova el
formulari real en Chromium, amb transport simulat; es pot indicar `CHROMIUM_PATH`.
`php sif/tests/run-uc029-upstream.php` reprodueix la regressió dirigida dels
consumidors canònics de baixa/canvi/USOC; les sis fallades heretades d’aquest tall
es distingeixen del runner focal, segons l’evidència de compleció.

El procés CLI ja no admet alta genèrica: preview amb proves i consentiment,
confirmació amb `case_id`/hash i recuperació utilitzen el mateix journal que UI/API.
Veure [contracte i configuració](../../documentacio/04-casos-us/UC-029/02-implementacio-completa-2026-10-27.md).

## UC-058 — Postclaim compartit i consumidor per receptor (27/10/2026)

La candidata [#1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331) conserva els contractes i les regressions d'UC-002/023/047/058 (rebut manual ordinari, primera fracció, ACK original i recuperació de 100 rebuts com a màxim). El gate offline `php sif/tests/run-uc058-implementation-offline.php` conté **13 suites sense MySQL ni SMTP**, inclosa `run-uc058-supplemental-postclaim-json-no-db.php`: compara objectes JSON amb ordre de claus variable però amb camps, tipus i llistes estrictes, i exigeix equivalència de l'HTML després del claim. El contracte `Contract/uc058-active-template-coverage-no-db.php` inclou el consumidor de rebut per receptor fiscal UC-088 sense duplicar el worker i manté fora el transport de l'UC-020b sense aprovació.

Les validacions natives del checkout complet, MySQL8, HTTP, concurrència, SMTP, Redsys i DEV són independents i continuen pendents d'acceptació conjunta (#1239). Els controls acotats i els documents històrics estan versionats als dossiers UC-058 i UC-002 de la PR, i la branca d'arxiu anterior conserva les anotacions detallades d'implementació. No activar flags ni suprimir els 503/410 per un PASS de font.


## UC-058 — Rebut manual postclaim i resum UC-047 exacte (27/10/2026)

La [PR #1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331) incorpora `sif/tests/run-uc058-manual-postclaim-state-no-db.php`: **10 casos purs** (només `SENDING` és enviable després del claim) i **3 controls de font** (ordre de relectura/compositor/SMTP, retorn sense `complete(false)`, preservació dels guards preexistents). El `run-uc058-postcommit-summary-guard-no-db.php` rebutja `invoice_count=2`, `-1` i `1.0`, a més dels valors incorrectes ja coberts. L'ACK `VERIFIED` ha de representar exactament una factura original.

Comanda del gate preparat:
```sh
php sif/tests/run-uc058-implementation-offline.php
```
**14 suites actuals**, sense MySQL/SMTP. **No executat encara sobre el checkout complet**, malgrat 34 + 10 assercions PHP de mètodes extrets i comprovats contra els blobs GitHub, executades amb PHP 8.4.24 en fixtures aïllades (no equivalen a aquest gate). Els recomptes anteriors de 12/13 suites són fotografies històriques. [Dossier i evidència](../../documentacio/04-casos-us/UC-058/2026-10-27-manual-postclaim-one-invoice-guards.md). MySQL8/HTTP/concurrència/SMTP/DEV continuen ajornats a #1239. No activar flags, DDL, FTP o SMTP real.


## UC-058 · Gate de 15 suites i entrades privades sense SQL ni SMTP (27/10/2026)

La candidata [#1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331) incorpora `run-uc058-notification-uuid-scope-no-db.php` per provar el predicat únic `PrivatePaymentNotificationWorker::validNotificationUuid()` en els tres modes del CLI privat (consulta/enviament, requeue pre-SMTP, reconciliació de missatge acceptat). Rebutja UUID malformats **abans** de SELECT i manté els UUID v4 generats al SIF; el consumidor manual conserva el seu validador privat.

La prova també comprova, amb un PDO sintètic que prohibeix consultes, que invocar `processOne(..., sendReal=true)` o `runBatch(..., sendReal=true)` sense transport configurat falla *abans* de consultar/claim/crear l'intent. Els errors de preparació de correu no poden introduir un `FAILED_PRE_SEND` per absència total de transport.

**Runner de referència (15 suites preparades):** `php sif/tests/run-uc058-implementation-offline.php`. El test nou prepara 37 assercions, però **NO s'ha executat nativament sobre un checkout complet**. Executats fora del checkout en PHP 8.4.24: 17/17 casos del mètode exacte (FNV1a32 `e585ad63`) i 3/3 de la frontera d'entrada reproduïda amb PDO fals, amb `php -l` de les fixtures localment. Els totals 12/13/14 anteriors queden superats en nombre de scripts, **no en proves acreditades**.

[Contracte i evidències](../../documentacio/04-casos-us/UC-058/2026-10-27-uuid-transport-preclaim-guards.md). No executar tests MySQL destructius fora de BDs descartables; no habilitar SMTP ni flags per un PASS local de font. Les proves conjuntes d'entorn segueixen [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).

## UC-007 · consolidació de consulta del 28/10/2026

**Continuació de compleció:** [proves canòniques noves d'Intranet](../../documentacio/05-proves-i-evidencies/UC-007/2026-10-28-complecio/README.md): 68 proxy, 55 controller, 25 adapter, 19 Tag i 41 preflight, tots PASS en fixtures sense BD/HTTP/navegador. No substitueixen les suites/documentals ajornades #444/#1376/#696 ni se sumen als PASS anteriors com si s'haguessin reexecutat. La regressió del lector històric i dos tests antics de comptatge estan preparats, NO EXECUTATS. `Uc007IntranetBoundaryTest` continua al harness però mira codi-drive; no acredita la nova entrada canònica. [Integració a main verificada, sense reexecució de proves](../../documentacio/04-casos-us/UC-007/2026-10-28-integracio-main.md).

Proves noves acotades, sense MySQL ni xarxa:

    php sif/tests/run-uc007-query-criteria-no-db.php
    php sif/tests/run-uc007-query-preflight-no-db.php
    php sif/tests/run-uc007-query-errors-no-db.php

El primer runner executa la classe unitària del validador i una frontera del servei amb PDO sentinella. El segon comprova configuració/esquema amb doubles i el CLI en fixtures locals; no carrega configuració efectiva ni declara preparació de MySQL quan falta pdo_mysql. El tercer comprova la resposta d'error de l'endpoint amb dependències sintètiques, sense HTTP/HMAC real. Les suites existents ajornades #444/#1376 i crash #696 no formen part d'aquestes ordres.

[Resultats exactes, SHA i exclusions](../../documentacio/05-proves-i-evidencies/UC-007/2026-10-28/results.json) i [dossier del primer lot](../../documentacio/04-casos-us/UC-007/2026-10-28-auditoria-consolidacio.md). Un PASS local d'aquest lot no acredita tota la UC, hosting o desplegament.

Preflight preparat per a una comprovació posterior amb configuració autoritzada:

    php sif/scripts/preflight-invoice-query.php --help

L'ajuda no carrega config/BD. Sense arguments, el CLI inventaria la configuració i metadades SQL de l'entorn configurat; no s'ha executat contra cap BD real en aquest lot. No modifica flags ni aprova desplegament.
