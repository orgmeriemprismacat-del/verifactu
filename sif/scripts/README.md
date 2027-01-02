## AEAT TEST: nou worker fiscal de lots de 20 (candidat, OFF)

La ruta llegible `scripts/cron/aeat/factures-enviar-registres-aeat-lot20.php` apunta al llançador nou `scripts/comvive-aeat-batch20.php`, no al worker antic. El nou candidat usa `BatchTwentyPolicy`, `BatchXmlCodec`, `BatchResponseParser`, `BatchSoapTransport` i `BatchSerialWorker` per preparar **20 registres/1 SOAP** amb resultats individuals i evidències per intent. `SIF_AEAT_BATCH20_DEV_ENABLED` està OFF per defecte i la ruta de PRODUCCIÓ està prohibida. **No es modifica el cron actual, ni se n'instal·la cap de nou al servidor.** [Decisió](../../00-control/01-governanca/DEC-AEAT-LOT20-2026-11-17-01.md) · [Guia i proves](../../documentacio/07-operacio-i-desplegaments/AEAT-LOT20-DEV-2026-11-17.md).


**Precisió de recompte (18/10/2026):** el runner actual té **32 escenaris explícits i 6 absències de taula generades dinàmicament: 38 casos PHP preparats**. Les xifres anteriors de 31 casos eren un recompte estàtic incomplet, **SUPERAT PER aquest inventari**. La correcció del nombre **no implica haver executat** la suite nativa del nou SHA; es conserven els PASS històrics només per als blobs corresponents.
# Scripts operatius del SIF

## Noms clars per als crons de Comvive (capa compatible)

Per distingir els treballs programats dels diagnòstics, els llançadors amb noms descriptius estan a `sif/scripts/cron/` (destí FTP: `htdocs/scripts/cron/`). Vuit àlies deleguen directament als llançadors originals; quatre àlies (descomptes, USOC, docent novell i PDF) passen a llançadors i motors nous `*-batch.php`. Els processos antics segueixen iguals i es conserven byte per byte; nous i antics comparteixen la cua i les garanties d'idempotència. Mai programar les dues rutes per a la mateixa funció. Les rutes antigues **no es canvien ni s'eliminen**; al panell Comvive se substitueix la ruta d'una tasca existent, **mai s'afegeix un segon cron**. Els informes JSON dels àlies llegibles comparteixen el seu nom base (per exemple, `factures-generar-pdf.php` → `private/logs/factures-generar-pdf-last.json`); els crons antics mantenen els seus noms de log i les proves no s'han d'activar en paral·lel. [Catàleg i instruccions](cron/README.md). Proposta preparada a la PR #1904, sense desplegament ni activació.



## Lots idempotents als cron privats (17/11/2026)

[Decisió aprovada](../../00-control/01-governanca/DEC-SIF-CRON-LOTS-IDEMPOTENTS-2026-11-17-01.md). Sense canviar el minut del cron Comvive, els **nous workers per lots** de **descomptes documentals**, **USOC** i **docent novell** processen fins a **20 notificacions vençudes per invocació**, amb un pressupost de 45 segons abans d'iniciar un nou correu. Els `--dry-run` i les consultes explícites per UUID continuen processant com a màxim una notificació. El **nou worker PDF de lots** processa fins a **10 jobs** immutables; l'antic en segueix processant 1 per execució. Igualment, els tres correus originals continuen en 1 per execució.

Cada avís conserva el seu `UUID_NOTIFICATION`, `IDEMPOTENCY_KEY`, destinatari congelat, `claim` transaccional, revalidació just abans d'SMTP i `complete` confirmat. Només un `SENT` acreditat compta com a `processed`. Si SMTP ha pogut acceptar un missatge però no ha confirmat la resposta, queda en `SENDING` i **no** es torna a enviar automàticament, encara que hi hagi més avisos pendents. Un segon cron reprèn únicament els pendents elegibles; no fa cap reinici de `SENDING` ni `FAILED`.

Recompte al JSON privat: `selected`, `processed`, `not_sent`, `status` i `batch_limit` (aquest últim a la sortida del procés). Cap canvi als flags de Comvive, BD, SMTP ni al cronometratge fiscal. **AEAT segueix serial**, perquè `FlowControlledTransport` exigeix mínim 60 segons entre enviaments; Redsys conserva lot 10.

**Verificació recomanada abans de pujar per FTP:** `php -l` als quatre motors `*-batch.php` i als quatre llançadors nous, `php sif/tests/run-discount-notice-cron-offline.php`, `php sif/tests/run-uc111-secretary-pending-selector-offline.php`, `php sif/tests/run-uc111-secretary-mail-worker-disabled.php` i els controls de les cues documentals. Proves SMTP/MySQL/Comvive reals pendents.

---




> **UC-002 ordinària · recuperació postcommit 26/10, candidata #1331:** `recover-uc002-web-payment.php` conserva `--list` / consulta com a SELECT-only. Amb `UUID_FACTURA --apply`, després de confirmar la projecció WEB, fa una represa idempotent dels resums UC-047 i intents d'outbox UC-058 amb l'`UUID_PAYMENT` ORIGINAL, reutilitzant `Uc002OrdinaryManualReceiptPostcommitRuntime` i els flags privats OFF. No registra un altre CHARGE/F1 ni envia SMTP. [Dossier](../../documentacio/04-casos-us/UC-058/2026-10-26-uc002-ordinary-postcommit-outbox.md). No executat sobre MySQL/DEV (#1239), 503/410 intactes.



## Recuperació UC-023 → UC-047 → UC-058 · candidata conjunta #1331 (26/10)

`recover-uc023-web-family.php` és **l'únic CLI privat** del recorregut: `--list` i consulta ID_INSC continuen inspect-only; `ID_INSC --apply` requereix opt-in i un WEB `sync()` confirmat abans de provar resums UC-047 i outbox UC-058 del mateix rebut SIF. `Uc023FamilyPostcommitRecovery` revalida IDPAG, F1/A, assignació de fons única i import acumulat contra el pagament WEB reconegut; si hi ha incertesa retorna `PENDING_OR_REVIEW`, `retry_payment=false`. **No és un segon recuperador, un reintent bancari o un enviament SMTP.** Codi en PR #1331, no integrat a main ni provat PHP/MySQL/SMTP/DEV (#1239); mantenir 503/410 i flags OFF. [Dossier](../../documentacio/04-casos-us/UC-002/2026-10-26-recuperacio-postcommit-uc023-047-058.md).


Aquesta carpeta conté utilitats executables per preparar, validar i operar fluxos del SIF.

Per a la separació WWW/PAY:

- `preflight-pay-domain.php`: comprova fitxers i variables, sense escriure a BD
  ni contactar el hosting; rebutja un checkout parcial. No certifica un E2E.
- `build-pay-dev-overlay.cjs`: amb Node.js, genera un paquet opcional a
  `.codex-temp/` a partir de les fonts `web/` i `sif/`. No puja ni activa res.
  Es prova amb `web/tests/pay_domain_release_test.cjs`. FileZilla és un possible
  client de transferència, no una dependència del codi.

## Famílies

- `preflight-*.php`: comproven prerequisits i bloquejos abans d'activar un flux.
- `preview-*.php`: calculen o mostren una operació sense executar-ne els efectes finals.
- `process-*.php`: executen operacions de negoci controlades.
- `run-*.php`: workers o processos continus/puntuals.
- `reconcile-*.php`: reconciliació entre estats o sistemes.
- `verify-*.php` / `test-*.php`: verificació dirigida i evidència.
- `run-migrations.php`: aplica migracions només per CLI amb `SIF_ENV=development`, `local`, `test` o `preproduction`; `production` queda bloquejat.
- `go-no-go-preproduction.php`: agregador tècnic de preproducció.
- `local-test.ps1`: helper de l'entorn local.

## Regla d'ús

Els scripts no són dreceres per saltar-se els serveis del SIF. Han d'usar les mateixes regles de domini, validacions, transaccions i auditoria que l'API.

## Preflight i GO/NO-GO

Un `GO` tècnic significa que les comprovacions codificades han passat. No equival a:

- autorització de producció;
- homologació AEAT;
- prova de restauració;
- verificació de secrets/configuració reals;
- validació manual de totes les pantalles.

Cada script nou hauria d'indicar entorns admesos, efectes, dependències, sortides i proves associades.

## PAY-DEV · cron privat Redsys a Comvive (09/11/2026)

El formulari del panell Comvive permet seleccionar un fitxer PHP però no ofereix arguments. El llançador privat `scripts/comvive-redsys-queue-cron.php` es desplega a `htdocs/scripts/` (fora de `htdocs/public/`) i delega en el worker **canònic** `process-redsys-callback-queue.php`. No és cap endpoint HTTP i rebutja SAPI diferent de CLI i entorns diferents de `development`.

Per defecte executa el preflight UC-052 de **només lectura**. La sortida es conserva sense canvis a STDOUT i també es registra l'últim resultat (èxit o error) en un JSON privat creat automàticament: `htdocs/private/logs/redsys-preflight-last.json`. El fitxer és fora de `htdocs/public/`, es desa amb permisos `0600` i substitució atòmica, inclou `checked_at_utc`, `ok`, `checks`, `failed` i codis `errors` sanejats; no desa dades de pagament, contrasenyes ni la sortida crua. Si no apareix, comprovar PHP CLI/cron, configuració d'arrencada i permisos de la carpeta `private/`; si no es pot escriure, la CLI indica `REDSYS_PREFLIGHT_RESULT_WRITE_FAILED`. El mode `RUN` **no escriu ni sobreescriu** aquest JSON. Per observar l'execució efectiva de `RUN`, el llançador desa un segon fitxer privat a `htdocs/private/logs/redsys-worker-last.json` abans d'invocar el worker (`status=STARTED`) i el completa al final (`SUCCEEDED`/`FAILED`). Inclou només marques UTC, `mode=RUN`, recomptes agregats `claimed`, `processed`, `retried`, `incidents`, `jasom_not_staged` o un codi/etapa d'error segurs; no grava `DS_ORDER`, dades bancàries, credencials ni STDOUT cru. El fitxer també és atòmic i `0600`. Quan es canvia a `RUN`, el JSON de preflight deixa d'actualitzar-se **per disseny**. Si RUN està seleccionat però falta el flag ENABLED=1, el fitxer mostra `status=BLOCKED`, `error_code=REDSYS_CRON_DISABLED`, sense reclamar cap cobrament. Quan el worker falla abans d'agafar una fila (`WORKER_SETUP`), el JSON mostra també una subfase segura (`WORKER_SETUP_INVOICE`, `WORKER_SETUP_HANDLERS`, `WORKER_SETUP_UC047_WRITER`, `WORKER_SETUP_PROCESSOR` o `WORKER_SETUP_RUNNER`) i, quan està disponible, `setup_error_kind`, `setup_source_file` (nom del PHP sense ruta) i `setup_source_line`. **No s'hi emeten missatges d'excepció, traces, SQL ni secrets.** L'auditoria d'un error a la línia 502 de `RedsysGroupInvoiceService.php` requereix distingir `PARSE_ERROR` i `COMPILE_ERROR` del genèric `PHP_ERROR`. Per això, en `WORKER_SETUP*`, el fitxer privat també inclou `setup_php_version` (només número de versió) i `setup_source_blob_sha` (empremta Git SHA-1 del PHP real carregat dins de `htdocs/src/`). Per al fitxer GRUP de `main` revisat, la referència és `28a03a3f33d00aaa3f76fd5466da0c57c50ed558`. La comprovació de hash només llegeix el fitxer i no provoca cap cobrament. Aquestes dades permeten detectar una dependència no desplegada o un constructor incompatible sense executar cap cobrament de prova. Si no apareix cap worker-last nou, la tasca no està entrant al mode RUN (o falla abans de registrar l'inici): revisar ruta, mode, PHP CLI, el desplegament complet i la sortida d'errors del hosting.

Per activar el processament ordinari cal aprovar la conciliació dels jobs històrics i configurar privadament `SIF_REDSYS_CRON_DEV_MODE=RUN` i `SIF_REDSYS_CRON_DEV_ENABLED=1`. Amb `RUN`, una única tasca cada minut gestiona `QUEUED`, `RETRY` quan venç `AVAILABLE_AT` i la recuperació amb locks de `PROCESSING` obsolets. No reencua `INCIDENT`; aquesta política continua pendent a #1139. Cada lot està limitat a 10 jobs i el worker conserva fencing, auditoria i idempotència.

### Aïllament de handlers Redsys per origen (10/11/2026)

El worker continuava `FAILED / WORKER_SETUP_HANDLERS` quan construïa **tots** els handlers (CURS, PACK, GRUP, REGAL, USOC) abans d'inspeccionar la primera comanda, perquè un defecte de càrrega de `RedsysGroupInvoiceService.php:502` també impedia CURS. La decisió [DEC-UC003-LAZY-REDSYS-DISPATCH-2026-11-10-01](../../00-control/01-governanca/DEC-UC003-LAZY-REDSYS-DISPATCH-2026-11-10-01.md) aprova construir **només el handler seleccionat després del claim**. El nou `RedsysDeferredCallbackDispatcher` registra factories per origen; quan rep un treball congelat i protegit, crea únicament el handler del seu `SOURCE_TYPE`, conserva una instància per origen i reutilitza el `RedsysCallbackDispatcher` canònic per validar el snapshot i invocar la facturació. Cap tipus desconegut fa fallback a CURS. `WITHDRAWN_COURSE_DEBT` continua ocult sense `SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED=1`.

L'única acció de desplegament de codi necessària per a aquesta millora, mantenint el cron Comvive existent, és actualitzar **dos fitxers privats** des de `main` a PAY-DEV: `sif/scripts/process-redsys-callback-queue.php` → `htdocs/scripts/` i `sif/src/Service/RedsysDeferredCallbackDispatcher.php` → `htdocs/src/Service/`. No tocar `public/`, callbacks, `runtime-secrets.ini`, DDL, ni renumerar factures. El processador GRUP conserva el seu error fins que es corregeixi; CURS ja no ha de carregar-lo abans de la seva liquidació. En RUN, els jobs antics continuen elegibles, inclòs `373172386332` si segueix QUEUED; verificar CHARGE/factura i notificacions després de l'execució. Proves locals sense BD: `sif/tests/run-uc003-deferred-handler-dispatch-no-db.php`. Les proves sobre hosting i Redsys real no es dedueixen del merge.

**Advertiment:** el cron general processarà també la comanda sandbox `373172386332`, encara `QUEUED` al darrer tall. No activar `RUN` fins decidir el tractament d'aquest job i verificar connexions, PHP CLI, rellotge i desplegament físic. No alterar estats per SQL. [Diagnòstic i runbook UC-003](../../documentacio/04-casos-us/UC-003/24-incidencia-cua-redsys-rellotge-2026-11-09.md).

## UC-052 · Operar la cua asíncrona Redsys (PAY privat)

Les eines següents són **CLI privades** a `sif/scripts/`, mai endpoints del `public/`. No restauren el callback fiscal antic de `original/` o `codi-drive/`.

| Script | Execució i límit |
| --- | --- |
| `preflight-redsys-callback-queue.php` | **Només lectura**. Comprova entorn, extensions, clau Redsys present (sense mostrar-la), dues connexions, sis taules per nom exacte (inclosa la revocació de la intenció) i 37 columnes obligatòries dels lectors d'intent, custòdia signada, notificació i cua, índex únic de notificació, índex de claim ordenat, clau única `DS_ORDER` per a intenció i notificació, clau composta única `DS_ORDER/PAYLOAD_HASH` de custòdia i FKs al mateix esquema. `ok=true` només significa que els seus checks han passat; no demostra càrrega efectiva al hosting, cobrament, factura, AEAT, PDF o SMTP. |
| `verify-redsys-callback-queue-health.php [--stale-after-minutes=15]` | **Només lectura**. Recompte `QUEUED/RETRY/PROCESSING/PROCESSED/INCIDENT`, backlog vençut, bloquejos antics, jobs sense propietari o sense UUID econòmics. L'estat estructural no autoritza reenqueue. |
| `inspect-redsys-callback-queue.php --ds-order=ORDER` | **Només lectura**. Ordre exacte alfanumèric de 4 a 40 caràcters, màxim 50 jobs; no revela signatures, `LAST_ERROR`, `LOCKED_BY`, snapshot fiscal o dades bancàries. `ok=true` = consulta correcta, no pagament confirmat. |
| `process-redsys-callback-queue.php --worker-id=worker-1 --limit=25 [--ds-order=ORDER]` | **Pot efectuar liquidació econòmica SIF**; només executar sota operació autoritzada, amb configuració/BD verificada. Amb `SIF_ENV=production`, requereix a més `SIF_REDSYS_WORKER_ALLOW_PRODUCTION=1`. Aquest README no concedeix l'autorització. |

**Gate de release només codi:** `php sif/tests/run-uc052-release-manifest-contract.php` comprova que el manifest PAY declara les quatre CLI **i** la migració `2026_10_12_000010_add_redsys_intent_revocation.sql`, i rebutja duplicats; **no comprova que el DDL estigui executat** ni construeix o desplega cap paquet. `php sif/tests/run-uc052-release-manifest-no-db.php` valida aquest contracte amb manifests sintètics. **Tests sense BD:** `php sif/tests/run-uc052-health-cli-no-db.php`, `run-uc052-inspect-cli-no-db.php`, `run-uc052-health-config-error-no-db.php`, `run-uc052-preflight-exact-tables-no-db.php` i `run-uc052-worker-cli-errors-no-db.php`. L'evidència del preflight ampliat és a [UC-052 / 24 proves de preflight i 11 de release](../../documentacio/04-casos-us/UC-052/evidencia-revocacio-release-2026-10-17.json).

**Vigència dels tests (18/10/2026):** el preflight actual té set casos negatius nous i els seus 37 camps s'han contrastat estàticament amb el DDL (**37/37 PASS**). La suite PHP nativa del nou SHA és **NO EXECUTAT**; les xifres de 24/24 i 11/11 pertanyen als blobs anteriors i no són una certificació de la release nova. [Evidència del tall actual](../../documentacio/04-casos-us/UC-052/evidencia-lectors-custodia-schema-2026-10-18.json). El cleanup postterminal de #1043 **ja és a main**; la possibilitat de reencuar manualment `INCIDENT` segueix [PENDENT DE DECISIÓ a #1139](https://github.com/orgmeriemprismacat-del/verifactu/issues/1139).

**Tàndem desenvolupament/proves actual (18/10/2026):** [control d'índexs d'identitat amb 15 PASS estàtics](../../documentacio/04-casos-us/UC-052/evidencia-indexos-identitat-2026-10-18.json). Set casos negatius PHP addicionals estan preparats (38 casos totals del runner), **no executats al SHA nou**. Les correccions de worker #1043 i callback/revisió #968 **ja estan a `main`**, mentre GRUP #976 encara és propietat d'una PR separada. Un preflight verd no autoritza cap replay d'`INCIDENT`.

**Recuperació/decisió:** el reaper usa lock per `DS_ORDER` i fencing; la gestió d'incidències a `/api/incidents/manage.php` no reencua automàticament un `INCIDENT`. Abans d'un replay manual cal aprovar actor/rol, custòdia signada, estat bancari, efectes F1/CHARGE ja persistits, locks/CAS, idempotència i journal. Errors del worker postterminal són responsabilitat del front UC-003; ingressos anòmals del front UC-051. **No executar aquí migracions, flags, reprocessaments, cobrament ni proves contra entorns reals sense autorització.**

## Worker AEAT: TEST / PROD

`run-aeat-worker.php` exigeix seleccionar exactament un objectiu:

- `--send-test`: amb `SIF_AEAT_MODE=test` i `SIF_ENV=development`, `test` o `preproduction`.
- `--send-production`: només amb `SIF_ENV=production`, `SIF_AEAT_MODE=production` i porta de release oberta.

No existeix fallback automàtic de TEST a PROD ni selecció per hostname. L'endpoint configurat ha de coincidir exactament amb el canònic del mode.

Abans de producció, executar sempre `preflight-aeat-worker.php`. La seva sortida inclou el mode AEAT actiu i `production_release_gate_ready`, però no exposa el path del fitxer privat, contrasenyes ni contingut del certificat.

La porta productiva és deliberadament doble: el script worker valida l'autorització i `SoapTransport` la revalida. Un preflight verd, per si sol, no obre producció.



## UC-058 · Credencials SMTP originals de pagament CURS (proposta DEV)

> **Actualització 15/11/2026 — abast canviat a la PR #1801:** el planificador i el mailer legacy CURS d'aquest apartat són **només per a avisos positius**. Les referències històriques següents a encolar o enviar denegacions des dels dos crons legacy han quedat **SUPERADES**: el nou `comvive-postpayment-denied-mail.php` és l'únic worker de denegacions CURS/PACK/GRUP. [Decisió vigent](../../00-control/01-governanca/DEC-UC058-WORKER-DENEGATS-2026-11-15-02.md).


**Reutilització del runtime WEB ja existent (sense duplicar credencials):** `web/app/inc/WebRuntimeSecrets.php` i `web/private/config/web-runtime-bootstrap.php` ja gestionen `WEB_DEV_SMTP_MODE` (`mock`, `sink`, `redirect`) i `WEB_DEV_SMTP_TEST_RECIPIENT` per al procés WEB. El carregador privat de PAY/SIF (`sif/config/load-runtime-secrets.php`) ja accepta aquestes dues claus `WEB_*` al seu propi runtime, però no les dades `WEB_DB_*`; els processos WEB i PAY no comparteixen automàticament l'entorn PHP. No s'inclou ni es copia mai el bootstrap HTTP de WEB dins d'un cron PAY.

Si aquestes claus WEB estan presents a PAY, el worker privat de les set notificacions CURS **respecta l'aïllament original**: `mock` i `sink` no poden activar SMTP remot; `redirect` només és compatible quan la bústia QA existent WEB coincideix amb `SIF_DEV_SMTP_TEST_RECIPIENT`. Si no estan definides al runtime PAY, es manté la política SIF existent, sense imposar una configuració WEB nova. El preflight retorna `web_runtime_mail_mode` i `web_runtime_qa_compatible`, sense exposar cap adreça. **No introduïm variables noves per a l'usuari/contrasenya SMTP**: l'autenticació continua llegint el perfil vigent `web_dev.params.autentificacioPagament` mitjançant `SIF_LEGACY_DB_*` (accés només lectura i base correcta).

La compatibilitat de modes WEB serveix per evitar contradiccions quan PAY disposa d'aquesta configuració; no substitueix l'idempotència de l'outbox, el gate SIF ni el cutoff. El correu fiscal canònic `COURSE_PAYMENT_CONFIRMED` continua sent independent i no canvia de runtime en aquesta PR.



**Origen auditat:** `original/web/realitzaPagamentAutomatic.php` llegeix `WEB.params` amb `TIPUS='autentificacioPagament'`, `DATAI<=CURRENT_TIMESTAMP` i `DATAF` buit o futur. `VALOR` es compon de `username|password|nomFrom`. `MailSMTPComvive` utilitza host `prisma.cat`, port `587` i TLS. Aquest identificador **no és** `autentificacioInscripcio` ni `autentificacioInscripcioCopiaInscripcionsFormacio`.

**A PAY-DEV:** `CoursePaymentLegacySmtpProfile` utilitza l'accés canònic `SIF_LEGACY_DB_*` ja disponible, verifica que `DATABASE()=web_dev` i recupera una sola fila activa `params`, de manera estrictament read-only. El mailer CURS pren aquesta configuració abans del claim SMTP, sense duplicar password en `runtime-secrets.ini`. En absència o amb diversos registres actius, **no envia**, i no torna a un altre compte. El QA continua redirigit exclusivament a `SIF_DEV_SMTP_TEST_RECIPIENT`.

El preflight `comvive-postpayment-pipeline-inspect.php` mostrarà `smtp.smtp_credentials_source=WEB_PARAMS_AUTENTIFICACIO_PAGAMENT`, `smtp_settings_present=true|false` i `smtp_transport_verified=false`: `true` només vol dir que el registre actiu té estructura coherent, no que el servidor SMTP l'hagi acceptat. No s'imprimeixen usuari, contrasenya, remitent o `VALOR`. **Cal verificar que `web_dev.params` contingui aquest registre** abans de l'enviament de prova; la connexió a `web_dev` per si sola no ho acredita. PRE/PROD mantenen les variables SMTP vigents.

**Avisos múltiples de l'original implementats en branca:** el comprador conserva `COURSE_PAYMENT_CONFIRMED` amb el PDF fiscal únic. A més es preparen *separadament* `COURSE_TPV_GESTIO`, `COURSE_TPV_SUPORT`, `COURSE_TPV_RESGUARD` i, quan una matrícula `M` queda pagada del tot, `COURSE_TPV_MOROSITAT` a Secretaria. Per pagament denegat signat, sense CHARGE, es preparen `COURSE_TPV_DENEGAT_GESTIO`, `COURSE_TPV_DENEGAT_RESGUARD` i `COURSE_TPV_DENEGAT_COMPRADOR`. Els avisos tècnics de depuració anteriors no es recuperen; no s'imprimeixen DNI ni dades bancàries als logs.

**Comvive sense SSH (tres eines CLI privades, fora de `public/`):**

- **Primer, sense activar cap enviament:** `sif/scripts/comvive-course-legacy-notice-preflight.php` → `htdocs/scripts/`. No requereix arguments, no envia SMTP i no modifica ni `notification_outbox` ni cap taula. Escriu `htdocs/private/logs/course-legacy-notice-preflight-last.json` amb `diagnostic_version`, comprovació de sintaxi de deu fitxers PHP desplegats (inclòs el transport SMTP), comprovació de la llibreria PHPMailer privada, inventari de vuit taules SIF **i de les columnes necessàries de cada taula** (una taula incompleta no dona `READY`), si el perfil `web_dev.params.autentificacioPagament` està vigent i únic, si la bústia QA és vàlida i si les flags/cutoff estan configurades. **No publica cap correu, usuari o contrasenya SMTP.** També separa `ready` (prerequisits de desplegament), `qa_enqueue_gates_ready` (planificador autoritzat) i `qa_send_gates_ready` (SMTP QA autoritzat); una cua prèviament preparada no obliga a mantenir `SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED=1` per enviar-la. Cap d'aquests flags certifica acceptació SMTP. El resultat `PREFLIGHT_READY_NO_SEND` no demostra un enviament real ni n'autoritza cap.

- `sif/scripts/comvive-course-legacy-notice-plan.php` → `htdocs/scripts/`. Requereix `SIF_COURSE_LEGACY_NOTICES_START_AT="YYYY-MM-DD HH:MM:SS"`, en el rellotge **DATETIME del MySQL SIF** (no assumir l'hora Europe/Madrid: a DEV s'ha observat desfasament d'una hora), fixat per l'operador **després de desactivar qualsevol emissor original paral·lel** de la mateixa comanda. No escollir una hora antiga ni activar el planificador sense haver confirmat el tall real. Sense `SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED=1` és `INSPECT` (només lectura) i no crea outbox. Quan s'autoritzi `=1`, fa encolament idempotent d'un lot màxim de 20 rebuts acceptats i 20 denegats, en transaccions separades per comanda. L'escaneig identifica **tots els rols que faltin** d'una comanda (inclosa Secretaria per morositat liquidada), no només l'absència de Gestió; si hi ha un encolament parcial antic es recuperen els rols pendents revalidant cada clau, sense tornar a enviar els ja marcats `SENT`/`SENDING`. Les comandes completes deixen de consumir el límit d'escaneig. Si hi ha qualsevol candidat contradictori es retorna `REVIEW_REQUIRED` amb codi d'eixida `1`; no és una execució reeixida. No necessita cap cron AEAT ni PDF per preparar avisos interns de cobrament ja confirmat.
- `sif/scripts/comvive-course-legacy-notice-mail.php` → `htdocs/scripts/`. Requereix explícitament `SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED=1`, `SIF_NOTIFICATION_SMTP_ENABLED=1`, un cutoff calendàric vàlid i una bústia QA vàlida. Abans de SMTP es tornen a comprovar els `CREATED_AT` de la intenció i de la notificació fiscal canònica contra aquest cutoff, a més de la signatura/CHARGE/factura, per evitar recuperar avisos antics. Utilitza el compte actiu a `web_dev.params.autentificacioPagament` i només les 7 plantilles CURS internes/denegades; no selecciona `COURSE_PAYMENT_CONFIRMED` ni PACK/GRUP/REGAL. Els destinataris SMTP **reals** en DEV són exclusivament `SIF_DEV_SMTP_TEST_RECIPIENT` encara que al missatge hi hagi una adreça original fiscal/acadèmica. No s'executa si falla la lectura de la font SMTP.
- El llançador `PostPaymentCronResultRecorder` desa evidència privada `htdocs/private/logs/course-legacy-notice-plan-last.json` i `course-legacy-notice-mail-last.json`. Mostra estat/codificació d'error i recomptes sanejats, **no** correus, DNI, contrasenyes, import ni payload Redsys.
- La consulta `comvive-postpayment-pipeline-inspect.php` inclou `legacy_internal_mail.message_count` i `legacy_internal_mail.statuses` per cada DS_ORDER, i `configs.cron.course_legacy_notice_*_enabled`. Si hi ha avisos `SENDING` o `FAILED`, cal revisió manual del transport, no forçar un reintent o duplicar la plantilla.
- Les proves de la branca són `php sif/tests/run-uc058-implementation-offline.php`, que inclou `run-uc058-legacy-web-params-smtp-no-db.php`, `run-uc058-course-legacy-notice-{policy,planner,composer}-no-db.php` i `run-uc058-course-legacy-preflight-static-no-db.php` i `run-uc058-course-legacy-inspector-signed-denial-no-db.php`. Cal executar-les amb PHP CLI del repositori. **No s'han executat** en aquesta revisió, ni en MySQL8 ni al hosting. El test d'acceptació SMTP real només es pot autoritzar quan el perfil BD i els destinataris de QA són correctes; cal revisar la plantilla abans d'enviar.


### Seqüència de prova dels correus CURS en PAY-DEV, sense enviaments a alumnes

1. **Preparació sense SMTP:** desplegar aquesta branca exclusivament a PAY-DEV, comprovar que el callback antic de WEB no torna a enviar els mateixos avisos en paral·lel i fixar una data de tall real a `SIF_COURSE_LEGACY_NOTICES_START_AT` **segons el rellotge DATETIME de MySQL SIF**, posterior als pagaments que ja es podrien haver notificat. No intentar recuperar per aquesta via correus històrics.
2. **Preflight:** deixar les dues flags `SIF_COURSE_LEGACY_NOTICE_*_DEV_ENABLED` a `0`; executar només `comvive-course-legacy-notice-preflight.php` al gestor de tasques privat de Comvive i revisar `private/logs/course-legacy-notice-preflight-last.json`. Cal `ready=true` amb perfil `web_dev.params` únic, columnes SIF, PHPMailer i bústia QA. Això no connecta SMTP.
3. **Primer encolament controlat:** habilitar temporalment només `SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED=1`; executar una vegada `comvive-course-legacy-notice-plan.php`, comprovar `course-legacy-notice-plan-last.json` amb `ok=true` i cap `review`. Es pot desactivar aquesta flag immediatament; les notificacions ja encolades romanen `PENDING`.
4. **SMTP exclusivament a QA:** amb `SIF_NOTIFICATION_SMTP_ENABLED=1`, `SIF_DEV_SMTP_TEST_RECIPIENT` verificat, `SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED=1` i, si el mode WEB està configurat en PAY, `WEB_DEV_SMTP_MODE=redirect` amb la mateixa bústia QA, executar una vegada `comvive-course-legacy-notice-mail.php`; revisar `course-legacy-notice-mail-last.json`, l'outbox i la recepció de proves. En DEV **cap destinatari real** rep aquests correus. Un `SENDING` ambigu és revisió humana; mai reintentar-lo automàticament.
5. **Correu fiscal del comprador:** és independent i està governat per `SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED`, AEAT TEST `ACCEPTED` i PDF privat `READY`. No canviar-ne el text o l'enviament per activar els avisos interns/denegats.

Si el preflight dona `REVIEW_REQUIRED`, la font SMTP no es pot llegir, l'emissor antic segueix actiu o qualsevol plantilla no està validada, **no activar l'enviament**. Aquest procediment exigeix executar el cron al hosting; un commit a GitHub per si sol no envia correus.

Prova sense xarxa/BD real: `php sif/tests/run-uc058-legacy-web-params-smtp-no-db.php`. [Decisió i traçabilitat](../../00-control/01-governanca/DEC-UC058-LEGACY-SMTP-I-AVISOS-2026-11-10-01.md). **Implementat en branca; FTP, WEB_DEV.params i SMTP QA no verificats.**

> **Actualització 16/11/2026 — paritat de presentació:** el worker negatiu es manté independent, però els correus de denegació CURS/PACK/GRUP han de sortir del nou mètode `OriginalPaymentMailTemplate::denied()`, amb firma original PrisMa, assumpte sense els rols interns i la primera línia DEV `Prova DEV · destinatari original previst: <email>`. El registre de transport i els controls de Redsys no canvien. Executar el test `php sif/tests/run-uc058-denied-original-mail-no-db.php` abans de la publicació FTP. **No enviar per QA com a prova real fins que les plantilles estiguin revisades; no repetir `SENDING` amb resultat SMTP incert.**

> **16/11/2026 — correcció aprovada de paritat original:** els emails de denegació tornen a incloure **els dos IBAN i beneficiaris originals** mitjançant les plantilles locals del checkout i un **enllaç nou PAY** validat per `IDPAG`, saldo i revocacions: AES/HMAC `/pagament/#` per CURS, `gp2` `/pagaments/#` per PACK/GRUP. No reutilitzar el codi d'exemple de l'assumpte. Cal desplegar també `src/Service/RedsysDeniedPaymentRetryLink.php` amb el manifest PAY i els templates/codec WEB ja inclosos. Abans d'autoritzar SMTP QA: provar els enllaços reals al browser i executar `php sif/tests/run-uc058-denied-retry-link-no-db.php` i `run-uc058-denied-original-mail-no-db.php`. `SENDING` ambigu no es reenvia.

## UC-058 · Nou cron únic de pagaments denegats CURS, PACK i GRUP (15/11/2026)

> **16/11/2026 — UC014, reintent de CURS després de KO bancari:** el cron de correu negatiu és independent del checkout. Una denegació definitiva no genera factura ni CHARGE i, després de verificar l'única notificació signada i l'absència de conciliacions, el nou servei `SignedDeniedCourseIntentRetirement` pot tancar l'intent anterior i deixar que el **nou POST PAY** generi una comanda diferent. Només SIF DEV, sense canviar el callback o l'API de Redsys; necessita la migració **existent** `redsys_verified_intent_retirement` i els dos serveis al manifest PAY. Proves: `php sif/tests/run-uc014-signed-denial-retry-offline.php`. L'error `No podem preparar aquest pagament... referència 9ee6b0cb3319e596` correspon a `pagina_efectuar_pagament_automatic.php`: buscar al log privat `UC014_SIF_COURSE_CHECKOUT_FAILED trace=9ee6b0cb3319e596 phase=... reason=...` i, si hi ha `UC014_SIF_INTENT_HTTP_REJECTED`, correlacionar pel temps i request ID. No registrar tokens d'accés, NIF ni detalls fiscals. Si `reason=SIF_API_TRANSPORT_FAILED` o la petició no arriba al SIF, no declarar resolt el problema amb la jubilació. En absència de migració o de prova signada, continuar fail-closed; no manipular a mà `STATUS` ni `UUID_INTENT`.


**Codi preparat a la PR #1801, no desplegat ni executat a PAY-DEV.** El callback Redsys no envia SMTP; el nou CLI `sif/scripts/comvive-postpayment-denied-mail.php` reconcilia els KO finals signats contra `redsys_signed_callback_evidence`, crea tres notificacions a l'outbox per comanda i les processa amb el mateix registre d'intents SMTP que els workers positius, però amb un scope **exclusiu** de nou codis de denegació.

L'execució proposada a Comvive (cada minut, pendent de la configuració real) és:

```bash
php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-postpayment-denied-mail.php > /dev/null
```

**Portes independents a DEV:** `SIF_PAYMENT_DENIED_NOTICE_ENQUEUE_DEV_ENABLED=1` per generar les notificacions, `SIF_PAYMENT_DENIED_NOTICE_SMTP_DEV_ENABLED=1` per enviar; ambdós en `0` per defecte. Requereix `SIF_ENV=development`, `SIF_COURSE_LEGACY_NOTICES_START_AT` fixada segons el rellotge MySQL després d'aturar notificadors originals, `SIF_NOTIFICATION_SMTP_ENABLED=1`, `SIF_DEV_SMTP_TEST_RECIPIENT` i perfil `web_dev.params.autentificacioPagament` vàlids per transmetre exclusivament a QA. El runner no modifica cap CHARGE, factura, AEAT, inscripció ni Redsys. Els correus no s'envien a alumnes reals de DEV.

La selecció és **CURS + PACK + GRUP** i fa un màxim de 20 candidats per lot amb revalidació pre-SMTP; encolament idempotent de Gestió + Resguard + alumne/comprador (CURS, PACK) o responsable (GRUP). Els errors tècnics, resultat incert, resposta bancària intermèdia, signatura invàlida o duplicats amb estat `SENT/SENDING` queden fora de la reemissió automàtica.

**Comprovacions obligatòries:** proves `sif/tests/run-uc058-denied-payment-policy-no-db.php` i `run-uc058-denied-worker-contract-no-db.php`, gate UC-058, PHP lint, manifest de PAY, prova MySQL amb KO signat i repetit dels tres tipus, `notification_outbox` per rol, `notification_delivery_attempt`, `SENT` i recepció a QA. Inspeccionar els registres privats del cron via `PostPaymentCronResultRecorder`. No activar PRE/PROD amb aquest wrapper DEV-only.

[Contracte, comparativa amb correus originals, bretxes positives i SQL de diagnòstic](../../documentacio/04-casos-us/UC-058/2026-11-15-auditoria-correus-pagament-denegat.md).

## Comvive: ni preflight ni readiness escriuen JSON (11/11/2026)

**Diagnòstic de cron sense dependències:** si `aeat-preflight-last.json` i `postpayment-aeat-readiness-last.json` no es generen tot i tenir les classes desplegades, cal distingir si el PHP s'ha executat, si el cron usa el SAPI `cli`, si és una versió compatible i si el procés pot escriure a `private/logs`. El preflight original rebutja `PHP_SAPI !== 'cli'` abans de crear cap log i omet el log DEV si `SIF_ENV` no es carrega. No es pot deduir un rebuig d'AEAT d'aquesta absència.

Pujar per FTP **només** `scripts/comvive-aeat-cron-bootstrap-diagnose.php` a `htdocs/scripts/` de PAY-DEV i executar-lo com a tasca PHP puntual **sense arguments**; no és un endpoint HTTP. El fitxer no carrega ni mostra configuracions, no toca BD, AEAT ni SMTP; informa de `sapi`, `php_version`, ubicació del script, fitxers presents, existència de l'INI privat i permisos del registre. Desa `private/logs/aeat-cron-bootstrap-last.json`; si el subdirectori de logs és inaccessible però `private/` és escrivible, desa `private/aeat-cron-bootstrap-last.json`; i sempre imprimeix un JSON a stdout. Si no hi ha ni informe ni stdout, revisar la tasca, la ruta seleccionada i els errors del panell. Retirar aquest diagnòstic temporal després de resoldre-ho. Contracte sense BD: `php sif/tests/run-aeat-cron-bootstrap-probe-no-db.php`.

## UC-058 · Desbloqueig del diagnòstic AEAT/PDF/correu (11/11/2026)

**Evidència dels JSON reals de 10/11:** els DS_ORDER `375760856418` i `622133539556` tenen pagaments `CONFIRMED` i factures `A2026/002923` i `A2026/002922` emeses. Les cues AEAT/PDF consten `PENDING` amb **zero intents**; els correus fiscals `PENDING` esperen AEAT `ACCEPTED` i PDF `READY`. `postpayment-aeat-test-last.json` indicava `BLOCKED_OR_FAILED/status=UNKNOWN`: no és una resposta de l'AEAT, sinó manca de diagnòstic d'execució.

**Nou Comvive sense arguments, sempre només lectura:** executar `sif/scripts/comvive-postpayment-aeat-readiness.php` a `htdocs/scripts/` en PAY-DEV amb mode AEAT TEST. Desa `htdocs/private/logs/postpayment-aeat-readiness-last.json` sense obrir xarxa AEAT ni reclamar cua. Distingeix `configuration_failed_checks`, `schema_ready`, `schema_failed_checks`, `alerts`, capçalera de cua i `error_stage`. En particular, la inspecció de `MigrationRunner` que executa l'AEAT compara *totes* les migracions i columnes del SIF, no només `AeatPreflight::ready`; si hi ha una diferència, **cal reparar la migració de forma auditada abans d'autoritzar l'enviament**. Cap SQL automàtic ni canvi de hash.

**Report dels executors:** `run-aeat-worker.php` conserva les mateixes comprovacions i `SerialWorker::runOnce()`, però en una excepció posterior a preflight imprimeix únicament la fase `TRANSPORT_SETUP`, `SIF_DATABASE`, `SCHEMA_AUDIT`, `INVOICE_TYPE_SCOPE`, `SERIAL_WORKER_SETUP` o `QUEUE_PROCESS` i un `reason` sanejat. `run-document-worker.php` informa `PRIVATE_STORAGE`, `RENDERER_SETUP` o `DOCUMENT_QUEUE` en lloc de mostrar camins privats de l'excepció. `PostPaymentCronResultRecorder` conserva aquests codis sense SMTP, PDF, XML o altres secrets; el registre `SUCCEEDED` no és prova d'acceptació fiscal/remesa a destinatari.

**Inspector conjunt:** `comvive-postpayment-pipeline-inspect.php` ara mostra `configs.cron.aeat_test_dev_enabled`, `pdf_dev_enabled`, `course_fiscal_smtp_dev_enabled`, i cada factura té `first_unfinished_stage` i `next_steps` més específics. Si la flag és OFF no s'ha d'atribuir `PENDING` amb zero intents a una denegació AEAT/SMTP. No s'activa cap flag amb el merge.

**Ordre:** desplegar fitxers/manifest, executar el nou preflight i l'inspector sense enviaments, revisar per què no s'executa l'AEAT TEST, comprovar/desbloquejar el worker PDF independent, i **només després** provar el correu fiscal redirigit a QA. No repetir Redsys, `issueInvoice`, cap F1 ni un SMTP `SENDING` ambigu. Tests offline de font: `php sif/tests/run-uc058-postpayment-aeat-diagnostic-no-db.php` i suite `run-uc058-implementation-offline.php`; proves natives de DEV/Comvive pendents.

## PAY-DEV · circuit complet després del cobrament: AEAT TEST, PDF/QR i SMTP QA (10/11/2026)

**Tres cues independents, cap reemissió fiscal.** El SIF emet factura i encola AEAT/PDF, però els workers `run-aeat-worker.php --send-test`, `run-document-worker.php` i `process-course-notification-outbox.php` s'han d'executar per separat. Ni `ESTAT_FACTURA=ISSUED` ni `notification_outbox=PENDING` són prova de PDF generat, de registre AEAT acceptat o de correu enviat. Les factures DEV `A2026/002923` i `A2026/002922` estaven `ISSUED` amb AEAT PENDING, 0 documents i avisos PENDING.

- **Diagnòstic únic:** `scripts/comvive-postpayment-pipeline-inspect.php` → `htdocs/scripts/`. Només PHP CLI, sense arguments, lectura de les dues comandes de `SIF_UC058_COURSE_RECOVERY_DEV_ORDERS`, resultat privat `htdocs/private/logs/postpayment-pipeline-last.json`. Mostra per factura `fiscal_queue`, `document_job`, `factura_documents`, `notification_outbox` i les dependències AEAT/PDF/SMTP en booleans o estats. No executa cap worker i no pot confirmar la programació del cron.
- **Cron AEAT TEST:** `scripts/comvive-postpayment-aeat-test.php` → `htdocs/scripts/`; per defecte OFF fins `SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED=1`. DEVelopment-only, no arguments, delega al worker AEAT amb `--send-test` fix, preflight, certificat, endpoint TEST i control de flux canònics. Mai AEAT producció.
- **Cron PDF:** `scripts/comvive-postpayment-pdf.php` → `htdocs/scripts/`; per defecte OFF fins `SIF_POSTPAYMENT_PDF_DEV_ENABLED=1`. Delegació a `run-document-worker.php` per a `document_job` due, fora de webroot, custòdia immutable. No invoca `issueInvoice`.
- **Cron correu QA:** `scripts/comvive-postpayment-course-mail.php` → `htdocs/scripts/`; per defecte OFF fins `SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED=1`. Exigeix `SIF_DEV_SMTP_TEST_RECIPIENT` i `SIF_NOTIFICATION_SMTP_ENABLED=1`, mai envia a l'alumne real en DEV.
- **Telemetry** de cada worker a `htdocs/private/logs/postpayment-{aeat-test,pdf,course-mail}-last.json`, sense credencials, dades bancàries, PII, payload SOAP ni contingut del PDF. `SUCCEEDED` només confirma una execució canònica, no implica que un rebut concret estigui ACCEPTED/READY/SENT; comprovar-ho a l'inspector/BD.

**Correcció SMTP CURS:** l'avís no intenta SMTP fins `factura.ESTAT_AEAT=ACCEPTED` i PDF original únic `READY` amb fitxer privat hash-verificat. Si falta AEAT o PDF, torna `WAIT_AEAT` / `WAIT_PDF` i deixa el missatge PENDING sense claim. Si AEAT és rebutjada, amb errors o en revisió, torna `REVIEW_AEAT` i no envia. Abans i després de reclamar l'avís verifica email de facturació congelat contra l'ALTA/factura (guard UC049), la identitat del CHARGE i el PDF. Adjunta el PDF com `application/pdf`; no el reconstrueix ni usa fitxers de WEB. La prova independent que el QR real del PDF es descodifica continua pendent fins executar la matriu `DEC-PDF-QR-FINAL-2026-10-12`.

**Procediment de desplegament i activació:** [PAY-DEV tres pipelines](../../documentacio/07-operacio-i-desplegaments/PAY-DEV-POSTPAYMENT-AEAT-PDF-SMTP-2026-11-10.md). No activar cap de les tres flags sense validar prèviament els estats de les cues, el certificat AEAT TEST i la custòdia PDF. Cap de les flags s'activa en fusionar codi. Test local no-destructiu versionat `sif/tests/run-uc014-postpayment-pipeline-offline.php`; no confondre proves offline amb SQL/SMTP/AEAT/cron reals.

## UC-058 · Destinatari de la confirmació de pagament CURS (10/11/2026)

**Autoritat:** el correu de `confirmed_billing.email` validat en el formulari PAY, no `WEB.inscripcions.CORREU`. El productor `CoursePaymentNotificationService` i el consumidor `process-course-notification-outbox.php` comparteixen `CoursePaymentBillingRecipient` i el hash SHA-256 de la intenció Redsys immutable. El correu es rellegeix contra `redsys_payment_intent` per `DS_ORDER + SOURCE_TYPE + SOURCE_ID + IDPAG` abans i després de reclamar la notificació; no hi ha fallback a WEB ni acceptació d'email lliure en el CLI. Els avisos històrics `PENDING` amb marcador `LEGACY_INSCRIPTION_EMAIL_HASH` es bloquegen per revisió per evitar enviar una factura al destinatari acadèmic equivocat. Les plantilles i els modes SMTP/DEV es conserven; el camp `RECIPIENT_TYPE=ALUMNE` és només compatibilitat del tipus de plantilla, no la font del correu.

**Incidències actuals:** dos CURS de DEV amb `CONFIRMED/ISSUED` però cua `INCIDENT` per manca de `inscription.CORREU` congelat. Aquest canvi no en reintenta Redsys, no reemeten factures i no envia correu per si sol. Cal preparar una conciliació postcommit específica de `notification_outbox` i de l'incident, amb verificació fiscal, idempotència i auditoria. [Decisió](../../00-control/01-governanca/DEC-UC058-PAY-BILLING-EMAIL-2026-11-10-01.md), [dossier](../../documentacio/04-casos-us/UC-058/2026-11-10-correu-facturacio-confirmacio-pagament.md).

## Recuperació puntual de notificacions CURS amb F1 ja emesa (10/11/2026)

**NO reprocessar els jobs Redsys en `INCIDENT`.** Dos cobraments de PAY-DEV estan confirmats a `payment_transaction` i amb factures `ISSUED`, però sense `notification_outbox` perquè el productor antigament buscava `inscription.CORREU`. El recuperador privat inspecciona la font correcta `confirmed_billing.email` i només pot crear un outbox PENDING per un únic CHARGE/factura original. No toca el banc, la cua, la factura, l'AEAT, el PDF o SMTP.

Per Comvive sense SSH, desplegar:
- `sif/scripts/comvive-course-notice-recovery.php` → `htdocs/scripts/`
- `sif/src/Service/CoursePaymentPostcommitNoticeRecovery.php` → `htdocs/src/Service/`

Al `htdocs/private/config/runtime-secrets.ini` de PAY-DEV, sense canviar el cron Redsys habitual:

```ini
SIF_UC058_COURSE_RECOVERY_DEV_ORDERS="375760856418,622133539556"
SIF_UC058_COURSE_RECOVERY_DEV_MODE="INSPECT"
SIF_UC058_COURSE_RECOVERY_DEV_ENABLED="0"
```

Comvive → «Ejecutar un archivo PHP» → `htdocs/scripts/comvive-course-notice-recovery.php`, **execució puntual** en mode INSPECT. Recollir el resultat per FTP a `htdocs/private/logs/course-notice-recovery-last.json` (privat, `0600`). `READY_TO_ENQUEUE` vol dir prova completa i sense cap notificació anterior; `BLOCKED` indica una font inconsistent; `EXISTING_NOTICE_REQUIRES_REVIEW` prohibeix reenviar. 

**Actualització diagnòstic d'arrencada (10/11):** un JSON amb `RECOVERY_STARTUP_FAILED` sense `source_parity` i `results=[]` no permet distingir si falla `config/sif.php`, el `SIF_ENV`, la llista `SIF_UC058_COURSE_RECOVERY_DEV_ORDERS`, el fitxer privat, la càrrega de PHP o les connexions de BD. La nova versió de `comvive-course-notice-recovery.php` escriu `diagnostic_version=UC058_RECOVERY_STARTUP_V2`, `startup_stage` i `error_code` segur, i booleans `configuration.sif_environment_development`, `runtime_secrets_loaded`, `mode_explicit` i `orders_configured` quan s'arriben a comprovar. **Mai no inventa `environment=development` o `mode=INSPECT` abans de validar-los**. Codis: `RECOVERY_CONFIG_LOAD_FAILED`, `RECOVERY_DEV_ENV_NOT_CONFIRMED`, `RECOVERY_ORDERS_NOT_CONFIGURED`, `RECOVERY_ORDER_LIST_INVALID`, `RECOVERY_PRIVATE_LOG_UNAVAILABLE`, `RECOVERY_DEPLOYMENT_VERSION_MISMATCH`, `RECOVERY_AUTOLOAD_FAILED`, `RECOVERY_SIF_DB_UNAVAILABLE`, `RECOVERY_WEB_DB_UNAVAILABLE`. Cap valor del fitxer INI, credencial, excepció, SQL ni email és exposat. Aquest canvi no fa cap recuperació per si mateix. Si falta `diagnostic_version`, actualitzar el mateix llançador per FTP.
El fitxer no conté l'email, snapshots, claus ni missatges d'error interns. **Diagnòstic de versions:** el mateix INSPECT comprova `source_parity` (`MATCH` / `MISMATCH_OR_MISSING`) dels quatre PHP indispensables de notificació/recovery, fent servir hashes Git blob coneguts de `main`. Si manca una font o la còpia FTP és antiga, retorna `RECOVERY_DEPLOYMENT_VERSION_MISMATCH` i es bloqueja **abans d'obrir les connexions de BD**, inclòs `APPLY`. És la prova per diferenciar un error antic retingut a `INCIDENT` d'un productor encara sense desplegar. Si el JSON no conté `source_parity`, la versió del mateix llançador també és anterior a aquesta millora. La comprovació només llegeix codi privat i no el publica al JSON.

Només després d'avaluar la inspecció i autoritzar una **inserció postcommit limitada a l'outbox** canviar a `MODE="APPLY"` i `ENABLED="1"`, executar la tasca i retornar a `INSPECT/0`. `ENQUEUED` vol dir que s'ha creat un registre `PENDING` una única vegada, **no** que s'hagi enviat el correu. `EXISTING_NOTICE_REQUIRES_REVIEW` és un no-op per evitar duplicats. No modificar la cua Redsys, no fer INSERT/UPDATE SQL manual ni provocar un nou cobrament. L'operador ha d'inspeccionar després l'outbox i qualificar el worker SMTP UC-058 de forma separada. Les incidències `errors_verifactu` continuen obertes per conciliació; el recuperador no les tanca.

És una utilitat **específica DEV**, amb doble flag, llista de comandes explícita, <=5 comandes per execució, només casos simples d'un cobrament, un enllaç fiscal i cap saldo inicial. Casos fraccionats/acumulats, preus contradictoris, assignacions múltiples o altres moviments queden bloquejats i necessiten un procés de conciliació específic. Les proves a `sif/tests/run-uc058-course-notice-recovery-no-db.php` no són E2E. [Decisió](../../00-control/01-governanca/DEC-UC058-POSTCOMMIT-NOTICE-RECOVERY-2026-11-10-01.md).

## UC-058 — worker CURS i inspecció privada (codi integrat; transport OFF)

**Tall de codi:** `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`. `process-course-notification-outbox.php [UUID] [--dry-run]` té consulta read-only dels estats terminals, retorn `NOT_DUE_YET` per PENDING futur, i lots limitats a 20 registres. `--dry-run` valida només destinatari i plantilla; **no** valida de manera funcional el CHARGE ni autoritza SMTP. El consum real només és possible amb els opt-ins d'entorn específics, SMTP i CHARGE/CONFIRMED + vincle fiscal coherents abans i després del claim. Un enviament dubtós queda `SENDING` per revisió, sense reenviament automàtic.

`inspect-notification-outbox.php` és un CLI **privat de només lectura** (fila de cua i fins a cinc intents, sense revelar el missatge ni destinatari). Les dues rutes d'inspector ja estan declarades exactament una vegada a `sif/config/pay-domain-deployment.json` de main. La presència al manifest no acredita desplegament o permisos de hosting. El rebut manual UC-002/023 usa una via separada en HOLD; `SAVE_SEND` de notes/acord no és notificació UC-058.

**Decisions de lot i replay:** `DEC-UC058-BATCH-PRECLAIM-2026-10-16-01` i `DEC-UC058-HISTORICAL-RECEIPT-2026-10-16-02`, registrades a la candidata #1221; la descripció històrica dels primers desplegaments està **SUPERADA PER** aquesta revalidació. Validacions PHP/Node, MySQL8, SMTP i E2E **NO EXECUTADES** per ajornament #1239. Sense activar flags, SMTP, cron, FTP ni canviar 503/410.


### Subcarpetes dels àlies Comvive (2027-01-01)
Les rutes canòniques estan agrupades en `pagaments/`, `factures/`, `correus/`, `devolucions/`, `aeat/`, `supervisio/` i `proves/` a `scripts/cron/`. Vegeu [inventari i ordre FTP](cron/README.md). Els àlies plans continuen compatibles amb els mateixos informes, sense duplicar tasques ni activar cap flag. Els propietaris de migració privats no canvien.
