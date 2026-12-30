# UC-052 — contractes HTTP, CLI i fronteres transaccionals (main auditat 29/10/2026)

**Baselina comprovada:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Tipus:** especificació de codi existent; **NO** és API nova ni manual d'activació. Dependències: [dossier/auditoria 24](24-auditoria-documental-main-2026-10-29.md), [proves 26](26-matriu-acceptacio-proves-2026-10-29.md), [UC-003](../UC-003/README.md), [UC-051](../UC-051/README.md), [UC-008](../UC-008/README.md). La gestió futura de replay manual `INCIDENT` continua sense contracte aprovat ([#1139](https://github.com/orgmeriemprismacat-del/verifactu/issues/1139)).

## 1. Inventari de punts d'entrada realment presents

| Punt | Canal/executor | Entrades acceptades | Sortides observables | Acció/limitació |
| --- | --- | --- | --- | --- |
| [`sif/public/api/redsys/callback.php`](../../../sif/public/api/redsys/callback.php) | HTTP `POST` Redsys, no operador | Envelope signat Redsys `Ds_SignatureVersion`, `Ds_MerchantParameters`, `Ds_Signature` verificats per `RedsysSignatureValidator` | JSON de `RedsysCallbackService`: `ok, duplicate, ds_order, status, queue_status, uuid_job` (quan flux normal); REVIEW pot ometre `uuid_job` | Autenticació bancària, custòdia, notificació/cua. **Mai** factura directament al receptor. Altres mètodes: 405. |
| [`process-redsys-callback-queue.php`](../../../sif/scripts/process-redsys-callback-queue.php) | **CLI privada** | `--worker-id=ID` obligatori; `--limit=N` opcional (1..100, per defecte 25); `--ds-order=ORDER` opcional (alfanumèric 4..40) | JSON `ok, claimed, processed, retried, incidents, jasom_not_staged`; `targeted=true` i `ds_order` quan és dirigida | **Pot produir efectes econòmics via handlers**. No és eina de replay d'`INCIDENT`. Rebutja arguments invàlids abans de carregar dependències. |
| [`verify-redsys-callback-queue-health.php`](../../../sif/scripts/verify-redsys-callback-queue-health.php) | **CLI privada / lectura** | Opcional `--stale-after-minutes=N`, enter decimal canònic 1..1440, per defecte 15; sense duplicats | JSON `ok, read_only, environment, stale_after_minutes, status_counts, due_backlog, oldest_due_seconds, stale_processing, processing_without_owner, processed_without_invoice_or_payment, incidents` | `ok` deriva **només** de tres comptadors de salut en zero, no és prova de liquidació ni absència d'`INCIDENT`. |
| [`inspect-redsys-callback-queue.php`](../../../sif/scripts/inspect-redsys-callback-queue.php) | **CLI privada / lectura** | Exactament `--ds-order=ORDER` alfanumèric 4..40, comparació case-sensitive | JSON `ok, read_only, settlement_verified=false, stale_after_minutes=15, environment, ds_order, found, count, truncated, jobs` | Consulta limitada a **50** jobs, SELECT prepara 51 per detectar truncament. `requires_review` és diagnòstic, no ordre d'execució. **Escriu un audit de la consulta**, malgrat `read_only=true` respecte de dades econòmiques/cua. |
| [`preflight-redsys-callback-queue.php`](../../../sif/scripts/preflight-redsys-callback-queue.php) | **CLI privada / lectura** | Sense arguments contractuals de negoci | JSON `ok, read_only, environment, checks`; en fallada, `failed` i, si pertoca, `errors` | Comprova configuració/extensió/BD i identitat d'esquema; **no** executa migracions, callback ni cobrament. |

### 1.1. Codi, controls i errors HTTP

1. El receptor refusa mètodes diferents de `POST` (405). Rebutja camps de signatura que no siguin cadenes i sobresatges no autenticats abans de la BD. La MAC i la identitat del comerç es comproven al servidor; cap `signature_valid` procedent del client és autoritat.
2. Només després de `decodeAndVerify` obté el `DS_ORDER` signat i entra a `RedsysOrderCriticalSection::acquire`. L'evidència signada es conserva amb commit **separat** de la transacció de negoci.
3. La clau V1 retirada només serveix per **identificar i posar en quarantena** rebuts històrics compatibles; no pot obrir automàticament un job fiscal nou. Les contradiccions o desajustos amb la intenció poden retornar `status=REVIEW` i `queue_status=null`.
4. El servei `RedsysCallbackService::receiveAuthorizedCallbackInTransaction` exigeix transacció activa, contrasta identitat exacta, import/divisa/terminal, caducitat i estat de la intenció. `VALIDATED` nou → una notificació i job; `ERROR` bancari → cap job; `REVIEW` → incidència/conciliació i cap liquidació automàtica. Un duplicat coherent recupera el job existent, **no reconstrueix** un job perdut.
5. La frontera HTTP atrapa `SifException`: només els errors de client 4xx mantenen missatge públic, errors genèrics donen codi HTTP 500 i identificador `REDSYS_CALLBACK_FAILED`. **Els codis HTTP 4xx particulars depenen de l'excepció** i no es declaren com una taula contractual completa sense prova HTTP separada.
6. Els callbacks validats de `SOURCE_TYPE` diferents es deleguen a `RedsysCallbackDispatcher`/handlers específics. Les cobertures comercials/fiscals de CURS, PACK, GRUP, REGAL i USOC (i el handler condicional `WITHDRAWN_COURSE_DEBT`) es documenten a les seves UCs i **no** es certifiquen per simple existència de la cua.

### 1.2. CLI i codis de sortida

- Els quatre scripts són **privats**, mai endpoints d'usuari. El worker requereix identificador; `--limit` accepta només 1..100 i el `DS_ORDER` dirigit és exacte. Opcions desconegudes, duplicades o numèriques malformades fallen amb ús/exit 1.
- `process-redsys-callback-queue.php` sota `SIF_ENV=production` es nega a treballar tret que la configuració de procés incorpori `SIF_REDSYS_WORKER_ALLOW_PRODUCTION=1`; aquest guard no equival a autorització de deploy. Error general de runtime: JSON `ok=false,error=REDSYS_CALLBACK_QUEUE_PROCESSING_FAILED`, exit 1.
- Health retorna exit 0 si `ok=true` segons **tres** comprovacions: `stale_processing == 0`, `processing_without_owner == 0`, `processed_without_invoice_or_payment == 0`. Pot haver-hi `incidents>0`, `due_backlog>0` i `ok=true`: cal revisar **tots els camps**.
- Inspect retorna `ok=true` si la consulta SQL s'ha completat, **no** si el pagament s'ha liquidat; `settlement_verified=false` és explícit al payload. No exposa `LOCKED_BY`, `LAST_ERROR` cru, signatures, snapshot ni secrets. **Matís contrastat:** aquesta CLI invoca `PaymentCliReportAudit::start(..., 'EXPORT')`, que registra `payment_action_event` abans de lliurar el resultat. Per tant, el seu `read_only=true` significa *sense mutacions de cua/cobraments*, **no absència absoluta d'escriptura a BD**; l'audit no és un CHARGE.
- Preflight fa `ok=true` només quan **tots** els checks de configuració/BD/esquema són veritat. Les sis taules exactes que comprova són `redsys_payment_intent`, `redsys_payment_intent_revocation`, `redsys_notifications`, `redsys_callback_queue`, `redsys_signed_callback_evidence` i `notification_outbox`; també exigeix columnes consumides, claus úniques reals, índex `(STATUS,AVAILABLE_AT)`, les dues FK, extensions PHP, clau de comerç, configuració legacy i connexions. La sortida és un control **estructural**, no una prova de pagaments.
- El preflight només accepta execució CLI (`PHP_SAPI`). L'error de bootstrap es sanititza com `REDSYS_CALLBACK_QUEUE_PREFLIGHT_FAILED`; l'inspector fa servir `REDSYS_CALLBACK_QUEUE_INSPECTION_FAILED`; health fa servir `REDSYS_CALLBACK_QUEUE_HEALTH_CHECK_FAILED`. Cap d'aquests errors autoritza un `UPDATE` directe.

### 1.3. Orígens condicionats i flags del worker — contracte actual verificat

El conjunt de handlers del worker **no equival a totes les funcionalitats activades**. El [constructor del worker CLI](../../../sif/scripts/process-redsys-callback-queue.php) declara CURS, PACK, GRUP, REGAL i USOC, i registra també **`WITHDRAWN_COURSE_DEBT`** només si `SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED=1`. Aquesta via cobra **sobre una F1 original existent** d'una baixa, no emet automàticament una segona factura; el contracte i l'activació pertanyen al cas d'ús de deute/baixa, no a UC-052. La presència del handler condicionat al PHP **no prova** que el flag estigui habilitat en cap entorn.

La projecció de resums WEB de [UC-047](../UC-047/README.md) és un altre **opt-in** independent:
- Amb `SIF_UC047_WEB_WRITE_ENABLED != '1'`, el worker conserva la ruta legacy configurada sense obrir el **nou** compte escriptor de resums.
- Amb `SIF_UC047_WEB_WRITE_ENABLED=1`, [`Uc047LegacyWebWriterConnection::open`](../../../sif/src/Database/Uc047LegacyWebWriterConnection.php) exigeix un compte WEB escriptor separat del lector, credencials fora de Git i una connexió PDO independent sobre la BD WEB prevista per entorn. **Només permet `development` (`web_dev`), `test` (`sif_legacy_test`) i `preproduction` (`web_pre`); `production` queda denegat per codi**.
- [`RedsysLegacySyncingProcessor::assertJournalWriterReady`](../../../sif/src/Service/RedsysLegacySyncingProcessor.php) exigeix resultat `ok=true`, UUID factura/pagament ben formats, commit econòmic previ i absència de transaccions actives als connectors que intervenen. Si el writer no està preparat, retorna `UC047_WEB_SUMMARY_WRITER_NOT_READY`, **sense desfer el CHARGE ja confirmat**.
- Un error de projecció després del commit pot deixar el job pendent de `RETRY/INCIDENT`; el resultat fiscal/econòmic anterior s'ha de localitzar i reutilitzar idempotentment. **No** repetir cobrament, emissió o transferència per reparar només la projecció.
- El control està referenciat a [`run-uc047-redsys-optin-wiring-no-db.php`](../../../sif/tests/run-uc047-redsys-optin-wiring-no-db.php), que és una prova estàtica de cablejat, **no** una prova d'extrem a extrem de WEB/SIF. Cap execució nova s'acredita en aquest dossier.

**Separació crítica de flags:** `SIF_REDSYS_WORKER_ALLOW_PRODUCTION` controla si la CLI de cua pot executar-se en producció; `SIF_UC047_WEB_WRITE_ENABLED` controla la ruta optativa d'escriptura de resums WEB (i actualment denega producció); `SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED` condiciona el handler de deute de baixa. **Cap flag no s'activa ni es recomana habilitar des d'aquesta auditoria documental.**

## 2. Transaccions i responsabilitats — codi actual

| Límits | Actor i repositori | Commit/lock | Semàntica i recuperació |
| --- | --- | --- | --- |
| Custòdia signada | HTTP → `RedsysSignedCallbackEvidenceRepository::archiveVerified` | Commit durable propi **sota lock `DS_ORDER`** | Persistència del rebut fins i tot si la transacció comercial posterior falla. Repetició per identitat+hash, no esborrar ni substituir payload. |
| Notificació / enqueue | HTTP → `PaymentActionGateway` → `RedsysCallbackService` | Transacció SIF; lookup i inserció condicionats | `VALIDATED` nou crea job; `REVIEW` o `ERROR` no són cobrament. |
| Claim | `RedsysCallbackQueueRepository::claimNext/claimByDsOrder` | `BEGIN; SELECT ... FOR UPDATE; UPDATE PROCESSING, ATTEMPTS+1, LOCKED_BY; COMMIT` | El claim acaba **abans** del handler; no és una transacció global que inclogui la factura. |
| Audit `REQUESTED` abans de processar | `RedsysCallbackWorker::beginAudit` → `PaymentActionGateway::begin` | S'intenta **després del claim confirmat** i **abans** del `GET_LOCK` i del processador | Si l'audit falla, el worker no crida cap handler econòmic i pot quedar `PROCESSING`; no passa necessàriament de seguida a `RETRY`: s'aplica la recuperació posterior amb reaper/fencing. |
| Guard pre-effect | Worker → `assertClaimOwned` + `assertWorkerMaySettle` | Lock exclusiu per `DS_ORDER`, lectura sota transacció puntal | Claim propi vigent i rebut coherent/revocació absenta; no deixa actuar un worker obsolet. |
| Handler econòmic | `RedsysCallbackDispatcher` / processadors de variant | Transaccions dels serveis del SIF | Poden existir commits econòmics previs al terminal de cua; retry només és segur amb idempotència i conciliació. |
| Transició terminal | `RedsysCallbackWorker::transition` → `markProcessed/Retry/Incident` | `WHERE STATUS=PROCESSING AND LOCKED_BY=? AND ATTEMPTS=?` | `PROCESSED` exigeix `ok=true`, UUID factura/payment i classificador compatible. |
| `INCIDENT` + journal | `moveToIncident` → `IncidentRepository::openDetailedWithJournal` | Mateixa transacció de transició d'incidència segons la frontera del worker | No deixar el terminal de job sense l'obertura d'incidència corresponent. |
| Recuperació lock stale | `recoverStaleLockByDsOrder` | Autocommit requerit + mateix lock `DS_ORDER` | Només `PROCESSING` realment antic (**15 min**) i sense lock d'ordre viu passa a `RETRY`. |
| Audit de l'inspector | `PaymentCliReportAudit::start` → `PaymentActionGateway`/`PaymentActionEventRepository` | Intent i resultat d'audit amb commits independents; la sortida es reté fins a persistir-lo | La consulta és read-only sobre job i diners però **escriu traça d'auditoria**. Una fallada del registre pot impedir lliurar l'informe. |
| Projeccions i altres cues | `RedsysLegacySyncingProcessor` i serveis de variant | Commits independents WEB/SIF segons caller | Una fallada postcommit **no anul·la retrospectivament** un CHARGE ni justifica tornar a cobrar. |

**Límit d'errors abans del `try` del worker:** `processClaimedJob` executa `beginAudit` després del claim, però abans d'entrar al bloc que classifica errors de processament en `RETRY/INCIDENT`. Si no es pot fer durable l'esdeveniment `REQUESTED`, l'efecte econòmic no comença i el claim pot quedar en `PROCESSING` fins a recuperació controlada. Aquesta és una excepció concreta a la descripció genèrica «error tècnic → RETRY». La lectura del codi no és evidència d'execució de crash.

**Important:** `RELEASE_LOCK` pot fallar abans o després de guardar terminal. La protecció integrada a [#1043](https://github.com/orgmeriemprismacat-del/verifactu/pull/1043) conserva `PROCESSED` si ja està persistent, i evita produir una transició contradictòria d'un intent amb propietat del lock incerta. Vegeu [UC-003/21](../UC-003/21-postterminal-lock-i-revalidacio-main-2026-10-17.md).

## 3. Taules, identitat i contractes de persistència

| Taula | Clau/relació rellevant | Propietat de UC-052 |
| --- | --- | --- |
| `redsys_payment_intent` | `UUID_INTENT` PK, `DS_ORDER` UNIQUE | Snapshot/identitat congelats; creat per la UC productora |
| `redsys_notifications` | `ID` PK, `DS_ORDER` UNIQUE | Una notificació per ordre; resultat bancari validat |
| `redsys_signed_callback_evidence` | `(DS_ORDER,PAYLOAD_HASH)` UNIQUE | Custòdia signada, qualitat/cuarantena |
| `redsys_payment_intent_revocation` | `UUID_INTENT` PK+FK, `DS_ORDER` UNIQUE | Guard contra liquidació d'intent revocat |
| `redsys_callback_queue` | `NOTIFICATION_ID` UNIQUE+FK, `UUID_INTENT` FK; `(STATUS, AVAILABLE_AT)` | Job, leases, resultat, error, terminal |
| `errors_verifactu` / journal | `UUID_INCIDENT`, correlació, idempotència | Incidències; gestió de cicle de vida compartida UC-008 |
| `payment_transaction`, `payment_allocation`, `factura` | UUID retornats i efectes dels handlers | **No** són la cua ni se'n pot inferir integritat fiscal pel camp d'estat |

L'ER de [UML 25](25-uml-actual-main-2026-10-29.md) només dibuixa FK que consten realment al DDL: `DS_ORDER` amb custòdia és identitat lògica; `UUID_FACTURA` i `UUID_PAYMENT` guardats al job són referències de resultat, no FK que s'hagin d'inventar. Migracions: [`2026_06_19_000002`](../../../sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql), [`000003`](../../../sif/database/migrations/2026_06_19_000003_create_redsys_callback_queue.sql), [`000004`](../../../sif/database/migrations/2026_06_19_000004_harden_redsys_notifications.sql), [custòdia](../../../sif/database/migrations/2026_10_14_000001_add_redsys_signed_callback_evidence.sql), [revocació](../../../sif/database/migrations/2026_10_12_000010_add_redsys_intent_revocation.sql).

## 4. Límits d'acceptació del contracte

`preflight ok` **no implica** `health ok`; `health ok` **no implica** `settlement verified`; `PROCESSED` **no implica** `PDF READY / AEAT ACCEPTED / matrícula sincronitzada`. Les comprovacions bancàries reals, signatura de la declaració SIF, permisos efectius i desplegament mantenen els seus gates. **NO EXECUTAT** en aquest canvi: PHP, MySQL, HTTP/Redsys, cron, paquet i cobrament. No promoure aquest dossier com a certificat d'explotació.
