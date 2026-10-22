
**Precisió de recompte (18/10/2026):** el runner actual té **32 escenaris explícits i 6 absències de taula generades dinàmicament: 38 casos PHP preparats**. Les xifres anteriors de 31 casos eren un recompte estàtic incomplet, **SUPERAT PER aquest inventari**. La correcció del nombre **no implica haver executat** la suite nativa del nou SHA; es conserven els PASS històrics només per als blobs corresponents.
# Scripts operatius del SIF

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

## UC-058 · inspecció de notificació CURS (candidata)

`process-course-notification-outbox.php [UUID] [--dry-run]`:

- Sense --dry-run, conserva el consumidor CLI existent, subjecte als guards d'entorn/DEV i al claim. No invocar-lo com una consulta.
- Amb --dry-run, només llegeix SIF/WEB i valida versió v1, destinatari/hash i renderitzadors; retorna DRY_RUN_READY sense PHPMailer, credencials SMTP, claim, complete, intents ni enviament.
- Local/TEST no permeten enviament; sí inspecció explícita. Sense UUID es mira el següent PENDING del selector; amb UUID es mira aquella notificació.
- Els estats SENT/SENDING/FAILED/CANCELLED es consulten abans de requerir WEB/SMTP. Una versió no suportada en PENDING falla abans de WEB i sense crear intent.
- DRY_RUN_READY té abast TEMPLATE_AND_RECIPIENT_ONLY: no comprova PDF, acceptació SMTP, venciment sota lock ni autoritza l'enviament. No exposa l'email ni el payload.

Canvis en candidata #969, no desplegats. [Dossier i proves ajornades](../../documentacio/04-casos-us/UC-058/2026-10-16-implementacio-versio-dry-run.md). Regressió CLI aïllada prevista: `php sif/tests/run-uc058-worker-preflight-pure.php` (NO EXECUTADA).

**Continuació aprovada UC-058 (16/10):** sense UUID explícit es selecciona un lot fixat de fins a 20 PENDING vençuts. Un error preclaim informa PRECLAIM_FAILED i continua, sense alterar la fila; qualsevol fallada des de l'inici del claim atura el lot. La sortida automàtica és BATCH_COMPLETED/BATCH_STOPPED amb selected/processed/failed/results i codi no-zero si hi ha fallades. Amb UUID explícit es conserva el resultat individual. El correu identifica la fotografia històrica del cobrament. [Decisions i límits](../../documentacio/04-casos-us/UC-058/2026-10-16-decisions-lot-rebut-historic.md). L'afirmació anterior «sense UUID es mira el següent» queda **SUPERADA PER aquest lot limitat**.


### UC-058 · guard de transport i SMTP ambigu (candidata #969, 20/10/2026)

La invocació CURS sense `--dry-run` requereix `SIF_NOTIFICATION_SMTP_ENABLED=1` com el runner suplementari i, en `preproduction` o `production`, també `SIF_NOTIFICATION_ALLOW_PRODUCTION=1`. Sense autorització, aborta abans d'obrir WEB, carregar PHPMailer o executar `claim`; **no s'activa cap flag amb el codi**. `development` manté la bústia QA `SIF_DEV_SMTP_TEST_RECIPIENT`, i `local`/`test` no envien. Consultes `SENT/SENDING/FAILED/CANCELLED` i `--dry-run` continuen només de lectura encara que no hi hagi els flags. L'UUID explícit ha de ser canònic.

Després del primer handoff al mètode `send()`, tant un `throw` com un retorn `false` són resultats **ambigus**, no prova de rebuig del proveïdor: la fila segueix `SENDING`, no s'executa `complete(FAILED)` i el lot s'atura per investigació. Un conflicte **abans** de SMTP, després del claim, continua marcant `FAILED/PRE_SEND_CONFLICT` amb intent existent. La prova sintètica `sif/tests/run-uc058-worker-preflight-pure.php` i el contracte `sif/tests/Contract/uc058-course-preclaim-pure.php` inclouen els casos i continuen **NO EXECUTATS** per ajornament. [Traça UC-058](../../documentacio/04-casos-us/UC-058/2026-10-20-guard-smtp-false-optin.md). No habilitar transport, fer FTP, DDL o deploy en aplicar aquest canvi.


### UC-058 · prova SIF del CHARGE abans de SMTP (20/10/2026 · branca #969)

Per a un `PENDING` que es vulgui enviar, el worker exigeix un `payment_transaction` del SIF `CHARGE/CONFIRMED` amb `DS_ORDER`, `IDPAG`, import en cèntims exacte, `UUID_PAYMENT` i mètode Redsys coherents amb el missatge persistent; la lectura és només `SELECT`. Es comprova **abans del `claim`** i es repeteix **després de `claim` i abans de SMTP**, perquè una deriva en el cobrament tampoc no autoritzi un email. Error preclaim: `PENDING` sense mutacions; deriva postclaim coneguda: `FAILED/PRE_SEND_CONFLICT` i revisió, sense SMTP. Un resultat SMTP ambigu segueix `SENDING` sense reintent automàtic.

`--dry-run` manté explícitament l'abast `TEMPLATE_AND_RECIPIENT_ONLY` i **no** consulta `payment_transaction` ni certifica la transacció. El runner `sif/tests/run-uc058-worker-preflight-pure.php` conté nous casos PDO/PHPMailer sintètics sense xarxa: CHARGE absent/pendent, import/ordre erronis, deriva postclaim i camí estable amb dues lectures. Proves PHP/BD/SMTP **NO EXECUTADES** per ajornament. [Dossier UC-058](../../documentacio/04-casos-us/UC-058/2026-10-20-charge-confirmed-double-read.md). No activar flags ni desplegar pel fet d'afegir aquest guard.


### UC-058 · CHARGE i vincle fiscal concordants (candidata 21/10/2026)

`process-course-notification-outbox.php` ara comprova amb **dues SELECTs SIF parametrizades** que cada `COURSE_PAYMENT_CONFIRMED` correspon a un `payment_transaction` `CHARGE/CONFIRMED` i a un `course_payment_fiscal_link` del mateix `DS_ORDER`, inscripció, `IDPAG`, `UUID_FACTURA`, `UUID_PAYMENT` i import exacte. La parella de consultes es repeteix després de `claim` i abans d'SMTP (quatre SELECTs de comprovació econòmica en la ruta estable, més les dues lectures d'outbox; sense transacció distribuïda). Qualsevol manca o deriva preclaim deixa PENDING intacte; si es detecta postclaim, es registra `FAILED/PRE_SEND_CONFLICT` sense enviar i s'atura el lot. `--dry-run` no certifica cobrament ni vincle fiscal.

**Deploy/operació:** `course_payment_fiscal_link` ja pertany al model de liquidació UC-014; verificar que la migració corresponent és aplicada al SIF de l'entorn abans d'activar el worker, sense fer DDL aquí. Contracte i test amb PDO/PHPMailer ficticis versionats a #969, **NO EXECUTATS**. [Dossier del contracte](../../documentacio/04-casos-us/UC-058/2026-10-21-fiscal-link-delivery-guard.md). Cap merge, flags, SMTP, FTP ni desplegament.


### UC-058 · consulta terminal històrica i PENDING no vençut (21/10/2026, #969)

`process-course-notification-outbox.php UUID` diferencia una **consulta** d'una autorització d'enviament. Les notificacions `SENT/SENDING/FAILED/CANCELLED` retornen estat sense necessitat de `UUID_FACTURA/UUID_PAYMENT` històrics i sense WEB/SMTP/claim. Una notificació `PENDING` ha de tenir ambdós UUID abans de passar el guard de versió. Si `NEXT_ATTEMPT_AT` és futur, la invocació sense `--dry-run` torna `PENDING/NOT_DUE_YET` sense WEB/SMTP ni cap canvi de la BD: el `claim` transaccional segueix revalidant el venciment. Amb `--dry-run`, el comportament continua sent **TEMPLATE_AND_RECIPIENT_ONLY**, sense lliurament, independentment del venciment.

Les regressions sintètiques versionades a `sif/tests/run-uc058-worker-preflight-pure.php` i el contracte `sif/tests/Contract/uc058-course-preclaim-pure.php` cobreixen els dos UUID absents en PENDING, els quatre terminals històrics, la consulta futura sense autorització SMTP i el dry-run futur. **PHP/Node natius i proves d'entorn NO EXECUTATS** per ajornament. [Dossier de límits](../../documentacio/04-casos-us/UC-058/2026-10-21-consultes-terminals-i-pending-futur.md). No autoritza SMTP, DDL, FTP ni desplegament.
