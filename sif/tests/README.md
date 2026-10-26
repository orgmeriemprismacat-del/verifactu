# Proves locals SIF (PHP/MySQL)

> **UC-058 · gate de codi (26/10/2026):** `php sif/tests/run-uc058-implementation-offline.php` agrega 12 scripts per separat, només contractes de font i PDO simulat. Inclou la nova [matriu de propietat de plantilles](Contract/uc058-active-template-coverage-no-db.php) i els contracts UC-047 ja integrats. **Preparat però NO EXECUTAT en PHP** en aquest tall; 23/23 controls de font JS/V8 no substitueixen la prova nativa. [Dossier](../../documentacio/04-casos-us/UC-058/2026-10-26-tancament-implementacio-candidata.md).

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


> **UC-002 ordinària / ACK perdut (candidata #1331):** el contracte estàtic `sif/tests/Contract/uc002-023-047-058-code-wiring-pure.php` comprovarà també que `recover-uc002-web-payment.php` passa per `OrdinaryEnrollmentPaymentProjection::sync` abans de recuperar el mateix rebut original a `Uc002OrdinaryManualReceiptPostcommitRuntime`. El runner existent `run-uc002-web-projection-cli-offline.php` preserva les barreres SELECT-only i de `--apply` però **no ha estat reexecutat** contra aquest HEAD. El nou runner pure de notificació segueix pendent d'execució PHP (#1239); mai executar cap TEST que esborri `sif_dev` o `web_dev`.



## Regressió UC-002/047/058, rebut manual ordinari (candidata #1331)

`php sif/tests/run-uc002-ordinary-postcommit-notice-no-db.php` és un **runner preparat** amb PDO sentinella i callbacks purs. Cobreix flags OFF, ACK de CHARGE original, validació de referència de transferència, import i assignació exactes, un sol receptor, resum UC-047 versionat, replay `SENT` sense SMTP, rebut `SENDING` inconsistent i aïllament d'excepcions postcommit. `php sif/tests/run-uc002-manual-notice-offline.php` incorpora també F1/A ordinària i factura rectificada. `php sif/tests/Contract/uc002-023-047-058-code-wiring-pure.php` comprova el manifest i ordre del consumidor. **Tots tres pendents d'execució PHP nativa** a la fase conjunta #1239; les comprovacions estructurals per lectura de GitHub no són prova funcional ni acreditació de correu.



## Contracte de composició UC-002/023/047/058 (candidata #1331)

`php sif/tests/Contract/uc002-023-047-058-code-wiring-pure.php` és **un contracte només de codi**, sense connexió SQL ni cap efecte econòmic. Quan es reprenguin les proves sota #1239, ha de verificar ruta Intranet→SIF HMAC, recuperació original→resum→outbox, manifest PAY i barreres 503. No autoritza retirar-les. `php sif/tests/run-uc023-family-postcommit-recovery-no-db.php` prepara les regressions PDO fake d'IDPAG/UUID/DECIMAL i els replays. **Execució PHP de tots dos runners ajornada**, no un PASS. La [traça de font actual](../../documentacio/05-proves-i-evidencies/UC-002/2026-10-26-uc023-047-058-wiring-1331-structural.json) només acredita 24 predicats JS/V8 verificats amb els SHA originals.



> **Bases de dades (confirmació 10/10/2026):** [Matriu de bases de dades per entorn](../../documentacio/05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md). PAY = `sif_dev`/`sif_test`/`sif_pre`/`factures`; WEB = `web_dev`/`web_pre`/`gestio`; INTRANET = `intra_dev`/`intra_pre`/`intranet_prisma`. WEB i INTRANET **no tenen un esquema TEST independent confirmat**. Aquesta informació és de nomenclatura, no acredita el desplegament ni la configuració efectiva.

> Les bases de dades `sif_legacy_test` i `sif_legacy_intranet_test` citades més avall són fixtures locals de la suite SIF, **no** bases WEB/INTRANET TEST de l'arquitectura desplegada.

L'entorn instal·lat el 2026-09-17 usa PHP 8.4.25 CLI NTS x64 i MySQL
Community 8.4.10. Els binaris, les dades, les credencials i els logs viuen
exclusivament a `sif/var/`, exclòs de Git. No requereix Composer ni servei
Windows global. MySQL escolta només a `127.0.0.1:3307`, amb MySQL X desactivat.

## Com interpretar aquest README

Les instruccions d'execució són vives. En canvi, els recomptes i execucions datades que apareixen més avall són **evidència històrica del commit/tall indicat** i no s'han d'usar com a resultat de `main` actual.

Per validar un PR o desplegament cal executar la suite/checks sobre el commit objectiu i conservar la nova evidència. No s'ha de traslladar automàticament un “passed” antic a codi posterior.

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



### UC-058 · JSON del rebut després del claim (font, no execució)

`php sif/tests/Contract/uc058-manual-postclaim-json-pure.php` és un contracte **només estructural** que inspecciona la relectura d'outbox després de `claim`, la comparació estricta de les identitats persistents, la revalidació semàntica del JSON per `ManualCourseReceiptMailComposer` i el fail-closed `PRE_SEND_CONFLICT` abans de `send`. La inspecció JS/V8 sobre els blobs GitHub vigents de #1221 és **8/8 PASS estructurals**, no prova PHP. Per #1239, `php -l`, aquest contracte, `run-uc002-manual-notice-offline.php`, el claim real amb MySQL8 i SMTP **NO EXECUTATS**. [Dossier](../../documentacio/04-casos-us/UC-058/2026-10-26-postclaim-json-revalidation.md).

## UC-058 — regressions del replay CURS (candidata #1221)

`Unit/CoursePaymentNotificationContractTest.php` incorpora els cinc casos canònics existents i **tres casos additius** sobre `CoursePaymentNotificationService`: fotografia immutable quan hi ha una fracció posterior, rebuig de canvi en identitat fiscal immutable i rebuig de projecció històrica corrupta. Els cinc mètodes previs són byte-idèntics als de `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`. No s'han canviat servei ni repositori; el test usa dobles PDO sense MySQL/SMTP real.

El contracte de propietat dels consumidors té punt d'entrada independent `php sif/tests/run-uc058-contracts-no-db.php`; `run-tests.php` pot reinicialitzar bases `sif_test*`, i **no** s'ha d'executar com a substitut indiscriminat d'un contracte. El lint PHP i les suites natives/BD del nou HEAD romanen **NO EXECUTATS**, expressament ajornats per [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). No inferir PASS ni preparar cap SMTP real. Comparar sempre SHA, HEAD, resultat i entorn en reprendre l'acceptació conjunta.


## UC-058 · gate de resum postcommit (font preparada, execució ajornada)

`php sif/tests/run-uc058-postcommit-summary-guard-no-db.php` comprovarà amb PDO fals i outbox injectat que una projecció WEB sense resum UC-047 `VERIFIED`, amb `UUID_PAYMENT` divergent o `invoice_count` invàlid, **no encola**; també cobreix l'èxit sintètic tipificat i un resultat de cua inconsistent, sense enviar SMTP ni escriure diners. El runner canvia flags només dins el seu procés i els restaura en acabar; **NO EXECUTAT** en aquest tall per ajornament #1239. Les 24 suites UC-002, MySQL8, HTTP i E2E també segueixen ajornades. No executar la suite destructiva genèrica contra cap BD real.


**UC-058 · ACK UC-023 complet:** el runner `run-uc058-postcommit-summary-guard-no-db.php` inclou negatius de `PROJECTED` sense UUID factura/ID inscripció/import exacte o amb `retry_payment=true`. `php -l` i execució PHP natives continuen expressament **NO EXECUTADES** per #1239; comprovació de fonts/contracte no equival a E2E.


### UC-058 · contenció d'excepcions postcommit (preparada, no executada)

`php sif/tests/run-uc058-postcommit-exception-boundary-no-db.php` és una verificació estàtica de font que revisa separació dels `try/catch` de WEB, UC-047 i UC-058, manté el COMMIT fiscal previ i els fallbacks `PENDING` sense nou CHARGE/F1/SMTP. El test no obre bases de dades ni envia correus, però la seva execució PHP, el lint i les regressions de flux continuen **NO EXECUTATS** per l'ajornament #1239. No usar aquest contracte per declarar el recorregut conjunt GO.


**Regressions UC-058 de correlació fiscal original (sense executar):** `run-uc058-postcommit-summary-guard-no-db.php` cobreix l'absència o canvi de `uuid_payment`, `uuid_factura` o `inscription_id` originals i saldo WEB projectat zero; cap cas negatiu no ha d'encolar ni intentar SMTP. És font versionada, **NO EXECUTADA** per ajornament #1239. No executar la suite destructiva de proves contra entorns reals.


## UC-058 · Guard BEGIN ambigu de la cua manual (26/10/2026)

El cobrament i la factura ja estan confirmats abans de la cua manual. Per tant,
un `beginTransaction()` d'outbox que torna `false` o llança excepció
**no** autoritza cap reintent econòmic. El servei intenta tancar una transacció
que s'hagi pogut obrir malgrat la manca d'ACK i retorna `unavailable`;
si el rollback també falla, la connexió es considera insegura i s'ha de descartar.

Prova sintètica preparada (sense connexió, pagament, WEB o SMTP):

```sh
php sif/tests/run-uc058-manual-notice-begin-no-db.php
```

Inclou `false` sense transacció, `false` amb transacció oberta,
excepció després d'obrir, fallada del rollback i transacció d'un altre
propietari. **No executada** en aquesta revisió; les validacions natives,
MySQL8, SMTP i DEV continuen dins la fase ajornada #1239.
