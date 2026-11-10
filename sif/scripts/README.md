
**Precisió de recompte (18/10/2026):** el runner actual té **32 escenaris explícits i 6 absències de taula generades dinàmicament: 38 casos PHP preparats**. Les xifres anteriors de 31 casos eren un recompte estàtic incomplet, **SUPERAT PER aquest inventari**. La correcció del nombre **no implica haver executat** la suite nativa del nou SHA; es conserven els PASS històrics només per als blobs corresponents.
# Scripts operatius del SIF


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

## UC-014 / UC-049 — QR legal i lliurament fiscal coordinat (10/11/2026)

Per al PDF amb QR, l'ordre nou és **QR tributari (una vegada, al principi de la primera pàgina) → títol/dades de factura**; 35 mm per defecte i llegenda `VERI*FACTU`. Els PDFs ja custodiats no s'esborren ni se sobreescriuen. Cal validar la lectura **dels bytes exactes del PDF final** amb `verify-custodied-pdf-qr.php` i les eines de DEC-DOC-2026-10-12-01, no només el PNG.

### Dues notificacions separades

- `COURSE_PAYMENT_CONFIRMED`: correu curt del cobrament confirmat sense dades fiscals adjuntes; correspon al worker CURS existent `process-course-notification-outbox.php`.
- `COURSE_FISCAL_INVOICE_READY`: correu independent amb **un PDF fiscal amb QR** després de validar `factura.ESTAT_AEAT=ACCEPTED`, ALTA i cua AEAT corresponents, PDF `READY`, CHARGE confirmat i dades fiscals **confirmades al checkout original**, contrastades amb la factura immutable. El correu de cobrament pot seguir `PENDING` o tenir incidència SMTP: **no bloqueja l'obligació de lliurar la factura**. L'adreça fiscal confirmada pot diferir de l'email acadèmic; mai s'envia el PDF a l'alumne pel simple fet de ser pagador. Una notificació per UUID_FACTURA; una factura emesa prèviament o sense prova de confirmació fiscal entra a la via signada UC-049.
- `UC049_FISCAL_INVOICE` (manual): aprovat per operador, també espera acceptació AEAT i document fiscal READY abans de passar a SMTP.
- PACK/REGAL/GRUP mantenen els seus circuits de notificació actuals: aquest lot **no altera** llurs guards d'enviament. La coordinació AEAT global queda fora d'aquest canvi fins a una revisió independent.

### Control des de Comvive sense SSH

Per defecte `scripts/queue-course-fiscal-invoice-mail.php` fa **PREFLIGHT sense mutacions a la BD**, fins i tot si el cron s'invoca sense arguments; només actualitza el fitxer privat de diagnòstic. Exposa comptadors sense identificadors personals. Desa un heartbeat atòmic `0600` consultable per FTP a:

`htdocs/private/logs/course-fiscal-mail-last.json`

Camps: `checked_at_utc`, `mode`, `status`, `scanned`, `eligible`, `queued`, `recipient_review`, `aeat_review`, `pdf_review`, `outbox_pending`, `outbox_sent`, `outbox_sending`, `outbox_failed`, `aeat_queue_pending`, `aeat_queue_review`, `document_job_pending`. `STARTED` sense finalització pot indicar una interrupció; `FAILED` inclou etapa segura. Sense PII, comanda, SQL, credencials o resposta SOAP.

L'activació `SIF_COURSE_FISCAL_INVOICE_AUTO_ENQUEUE=1` està **limitada a SIF_ENV=development** i només encola notificacions, no les envia; després de validació, establir el cron per cada minut i provar amb un CURS de DEV. El lliurament SMTP real és un altre worker, `scripts/run-payment-notifications.php`, amb `SIF_NOTIFICATION_SMTP_ENABLED` i controls UC-058; **la nova plantilla `COURSE_FISCAL_INVOICE_READY` exigeix a més `SIF_COURSE_FISCAL_EMAIL_SMTP_ENABLED=1`**, desactivat per defecte, i en DEV sempre es redirigeix a la bústia QA. **No activar per un merge ni provar sobre pagaments reals sense conciliació.**

Per una factura concreta, l'inspector read-only (quan hi hagi execució CLI amb arguments) és:
`php sif/scripts/inspect-course-fiscal-invoice.php --uuid=UUID_FACTURA`.
Retorna `aeat_delivery_gate`, `pdf_document_status`, `receipt_mail_status`, `fiscal_mail_status` i `next_action_state`, sense exposar receptor ni document. Si no es disposa de CLI al hosting, el heartbeat global FTP permet comprovar el cron, però **no substitueix l'inspector d'una factura**. Un estat `ACCEPTED` no prova que el portal QR ja digui «Factura encontrada»: cal un coteig independent a TEST/PROD.

### Incidències que bloquegen el correu fiscal

`AEAT_PENDING` / `WAIT_AEAT`: esperar i reavaluar; `ACCEPTED_WITH_ERRORS` / `REVIEW`: revisió humana; `REJECTED` / `DEAD_LETTER`: incidència fiscal; `WAIT_DOCUMENT`: revisar worker PDF/custòdia; `recipient_review`: no adjuntar a un receptor diferent, tramitar UC-049; `SENDING`/SMTP incert: **no** reenviar automàticament. Els terminis legals d'expedició/lliurament exigeixen una contingència fiscal independent; no convertir aquest gate operatiu en retenció indefinida.

Decisió: [DEC-UC014-049-QR-DELIVERY-2026-11-10-01](../../00-control/01-governanca/DEC-UC014-049-QR-DELIVERY-2026-11-10-01.md). Codi **preparat**, MySQL/AEAT/Comvive/SMTP **NO VERIFICATS**, cap FTP ni cron activats.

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

Comvive → «Ejecutar un archivo PHP» → `htdocs/scripts/comvive-course-notice-recovery.php`, **execució puntual** en mode INSPECT. Recollir el resultat per FTP a `htdocs/private/logs/course-notice-recovery-last.json` (privat, `0600`). `READY_TO_ENQUEUE` vol dir prova completa i sense cap notificació anterior; `BLOCKED` indica una font inconsistent; `EXISTING_NOTICE_REQUIRES_REVIEW` prohibeix reenviar. El fitxer no conté l'email, snapshots, claus ni missatges d'error interns. **Diagnòstic de versions:** el mateix INSPECT comprova `source_parity` (`MATCH` / `MISMATCH_OR_MISSING`) dels quatre PHP indispensables de notificació/recovery, fent servir hashes Git blob coneguts de `main`. Si manca una font o la còpia FTP és antiga, retorna `RECOVERY_DEPLOYMENT_VERSION_MISMATCH` i es bloqueja **abans d'obrir les connexions de BD**, inclòs `APPLY`. És la prova per diferenciar un error antic retingut a `INCIDENT` d'un productor encara sense desplegar. Si el JSON no conté `source_parity`, la versió del mateix llançador també és anterior a aquesta millora. La comprovació només llegeix codi privat i no el publica al JSON.

Només després d'avaluar la inspecció i autoritzar una **inserció postcommit limitada a l'outbox** canviar a `MODE="APPLY"` i `ENABLED="1"`, executar la tasca i retornar a `INSPECT/0`. `ENQUEUED` vol dir que s'ha creat un registre `PENDING` una única vegada, **no** que s'hagi enviat el correu. `EXISTING_NOTICE_REQUIRES_REVIEW` és un no-op per evitar duplicats. No modificar la cua Redsys, no fer INSERT/UPDATE SQL manual ni provocar un nou cobrament. L'operador ha d'inspeccionar després l'outbox i qualificar el worker SMTP UC-058 de forma separada. Les incidències `errors_verifactu` continuen obertes per conciliació; el recuperador no les tanca.

És una utilitat **específica DEV**, amb doble flag, llista de comandes explícita, <=5 comandes per execució, només casos simples d'un cobrament, un enllaç fiscal i cap saldo inicial. Casos fraccionats/acumulats, preus contradictoris, assignacions múltiples o altres moviments queden bloquejats i necessiten un procés de conciliació específic. Les proves a `sif/tests/run-uc058-course-notice-recovery-no-db.php` no són E2E. [Decisió](../../00-control/01-governanca/DEC-UC058-POSTCOMMIT-NOTICE-RECOVERY-2026-11-10-01.md).

## UC-058 — worker CURS i inspecció privada (codi integrat; transport OFF)

**Tall de codi:** `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`. `process-course-notification-outbox.php [UUID] [--dry-run]` té consulta read-only dels estats terminals, retorn `NOT_DUE_YET` per PENDING futur, i lots limitats a 20 registres. `--dry-run` valida només destinatari i plantilla; **no** valida de manera funcional el CHARGE ni autoritza SMTP. El consum real només és possible amb els opt-ins d'entorn específics, SMTP i CHARGE/CONFIRMED + vincle fiscal coherents abans i després del claim. Un enviament dubtós queda `SENDING` per revisió, sense reenviament automàtic.

`inspect-notification-outbox.php` és un CLI **privat de només lectura** (fila de cua i fins a cinc intents, sense revelar el missatge ni destinatari). Les dues rutes d'inspector ja estan declarades exactament una vegada a `sif/config/pay-domain-deployment.json` de main. La presència al manifest no acredita desplegament o permisos de hosting. El rebut manual UC-002/023 usa una via separada en HOLD; `SAVE_SEND` de notes/acord no és notificació UC-058.

**Decisions de lot i replay:** `DEC-UC058-BATCH-PRECLAIM-2026-10-16-01` i `DEC-UC058-HISTORICAL-RECEIPT-2026-10-16-02`, registrades a la candidata #1221; la descripció històrica dels primers desplegaments està **SUPERADA PER** aquesta revalidació. Validacions PHP/Node, MySQL8, SMTP i E2E **NO EXECUTADES** per ajornament #1239. Sense activar flags, SMTP, cron, FTP ni canviar 503/410.
