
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

## Comvive PAY-DEV: tasca PHP sense arguments (09/11/2026)

El formulari Furanet de Comvive ofereix `Ejecutar un archivo PHP` i escollir el fitxer amb un navegador de carpetes, sense camp fiable d'arguments CLI. La topologia confirmada és plana: des de l'arrel FTP `/furanet/sites/pay-dev.prisma.cat/web/`, el fitxer privat seleccionable un cop desplegat és `htdocs/scripts/comvive-redsys-callback-cron.php` (mai `htdocs/public/`).

**No programar directament `process-redsys-callback-queue.php`: exigeix `--worker-id`.** L'adaptador privat:

- exigeix `PHP_SAPI=cli` i entorn `SIF_ENV=development`;
- per defecte `SIF_REDSYS_CRON_DEV_MODE=PREFLIGHT`: preflight existent, només lectura, sense moviments econòmics;
- `TARGET` exigeix `SIF_REDSYS_CRON_DEV_ENABLED=1` i `SIF_REDSYS_CRON_DEV_DS_ORDER=<ordre-validada>`: worker de **només un** DS_ORDER i `--limit=1`;
- `ALL` exigeix `SIF_REDSYS_CRON_DEV_ENABLED=1` i DS_ORDER **buit/absent**: worker ordinari `--limit=25`;
- modes desconeguts, execució HTTP/CGI, entorns no DEV o modes econòmics sense habilitació fallen tancats.

Variables privades carregades per `htdocs/config/sif.php` des de `htdocs/private/config/runtime-secrets.ini`; no publicar la configuració ni copiar secrets a Git. Comvive: cada minut/hora/dia/mes/dia de setmana; nom i versió PHP segons la pròpia UI. Aquest codi no configura el cron al servidor ni acredita que Comvive executi `PHP CLI`: revisar els logs d'execució.

**Ordre de posada en marxa:** (1) inspeccionar treballs/efectes previs i comprovar la paritat del desplegament DEV; (2) activar el cron només en PREFLIGHT i verificar logs; (3) amb conciliació i autorització operativa, passar temporalment a TARGET per a una ordre signada i comprovar factura/pagament; (4) quan passi, esborrar la variable TARGET i passar explícitament a ALL; (5) monitorar `QUEUED`, `RETRY` i `INCIDENT`. No fer UPDATE de dates ni estats per phpMyAdmin i no exposar el worker per HTTP.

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



## UC-058 — worker CURS i inspecció privada (codi integrat; transport OFF)

**Tall de codi:** `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`. `process-course-notification-outbox.php [UUID] [--dry-run]` té consulta read-only dels estats terminals, retorn `NOT_DUE_YET` per PENDING futur, i lots limitats a 20 registres. `--dry-run` valida només destinatari i plantilla; **no** valida de manera funcional el CHARGE ni autoritza SMTP. El consum real només és possible amb els opt-ins d'entorn específics, SMTP i CHARGE/CONFIRMED + vincle fiscal coherents abans i després del claim. Un enviament dubtós queda `SENDING` per revisió, sense reenviament automàtic.

`inspect-notification-outbox.php` és un CLI **privat de només lectura** (fila de cua i fins a cinc intents, sense revelar el missatge ni destinatari). Les dues rutes d'inspector ja estan declarades exactament una vegada a `sif/config/pay-domain-deployment.json` de main. La presència al manifest no acredita desplegament o permisos de hosting. El rebut manual UC-002/023 usa una via separada en HOLD; `SAVE_SEND` de notes/acord no és notificació UC-058.

**Decisions de lot i replay:** `DEC-UC058-BATCH-PRECLAIM-2026-10-16-01` i `DEC-UC058-HISTORICAL-RECEIPT-2026-10-16-02`, registrades a la candidata #1221; la descripció històrica dels primers desplegaments està **SUPERADA PER** aquesta revalidació. Validacions PHP/Node, MySQL8, SMTP i E2E **NO EXECUTADES** per ajornament #1239. Sense activar flags, SMTP, cron, FTP ni canviar 503/410.
