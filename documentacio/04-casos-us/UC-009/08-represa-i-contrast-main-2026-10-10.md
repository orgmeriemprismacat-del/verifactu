# UC-009 — Represa contrastada amb main (10/10/2026)

**Cas:** remetre el registre fiscal immutable a AEAT i operar/conciliar la cua sense reexpedició cega.  
**Tall immutable d'aquesta comprovació:** `main@d2f361a75d02f614915fb9db4f1d2b7a24b5816f` (consulta directa GitHub).  
**Abast executat:** lectura de codi, blobs, inventari de directoris, PR i comparació de refs, inspecció dels jobs Actions. **No s'han executat scripts del projecte, MySQL, SOAP ni desplegaments en aquesta represa.**

Aquest annex **no substitueix** `00-auditoria-reconciliada-2026-10-09.md`, `01-uml-actual-final-2026-10-09.md` ni `02-tracabilitat-i-acceptacio-2026-10-09.md`; n'actualitza l'estat Git. Quan aquests documents diuen `main@eda2f15f...` descriuen un tall anterior i no una fotografia de producció.

## 1. Quatre estats

| Estat | Evidència / límit |
| --- | --- |
| ORIGINAL | A `original/intranet/` es preserven `ajax/`, `css/`, `inc/`, `js/`; en l'inventari directe de `original/intranet/ajax/` no hi ha `sifAeat.php`. No s'ha descartat cap altre consumidor històric profund. **Original immutable, no és prova de producció.** |
| ACTUAL PRODUCCIÓ | **NO VERIFICAT**: sense inventari del servidor, versió desplegada, BD, menú/roles reals, certificat, request/response AEAT o CSV observats. |
| DESENVOLUPAT MAIN | Cua, worker, intents, evidències i API de consulta/conciliació implementats. El preflight CLI millorat de #302 sí és a main. El panell AEAT continua representat a `codi-drive/intranet-actual/` com a còpia de contrast; l'overlay d'`intranet/` és candidat de #331. |
| FINAL | Selecció TEST/PROD vinculada a `ENVIRONMENT` i `RELEASE_ID`, schema/F3 fail-closed abans de xarxa, comprovació de coherència d'evidència i release, UI amb sessió/CSRF/HMAC/rols, migració i proves MySQL/HTTP/PRE; PROD expressament **NO-GO** fins aprovació específica. |

## 2. Fitxa operativa revisada

**Actors:** worker CLI / cron SIF, AEAT, operador amb rol READ, operador amb READ + RECONCILE. Assignació d'aquests rols en el servidor: **NO VERIFICAT**.

**Precondicions:** registre fiscal i snapshot immutables preparats per UC-004/005/008; cua i ordre fiscal íntegres; entorn i endpoint en mode únic; certificat/evidència privada; configuració HMAC per l'API i sessió d'intranet. Objectiu FINAL addicional: migracions completes, política d'abast fiscal F3 sense incidències i release gate PROD vàlid abans de qualsevol enviament.

**Flux principal main:** `--send-test` o `--send-production` (exactament un) → validar `SIF_ENV` / mode / endpoint → release gate quan és PROD → `AeatPreflight::check()` → `SerialWorker::runOnce()` → lock, intent i transport → evidència i estat. Un resultat remot incert es deixa per revisió, no es reenvia cegament.

**Alternatives i excepcions:** mode discordant o endpoint incorrecte: bloqueig; preflight no llest: bloqueig; cua amb capçalera no reintentable: `HEAD_REQUIRES_REVIEW`; treballador concurrent: `WORKER_BUSY`; intent no terminal o evidència insuficient: no conciliar; falta READ/RECONCILE: denegació a API; CSRF invàlid en bridge: denegació prevista, no comprovada E2E.

**Postcondició exigida:** estat local i intent amb correlació/evidència verificables; `SENT` de cua no es confon amb `ACCEPTED` remot; no s'edita la factura ni es fa segon SOAP per reconciliar; auditoria d'operador i incidència quan correspon.

## 3. Contrast estàtic executable de main (blobs i línies)

| Punt | Codi observat a main | Blob SHA | Estat |
| --- | --- | --- | --- |
| Persistència del ledger | `sif/src/Repository/AeatSubmissionAttemptRepository.php:9-54` — `begin()`, literal `'preproduction'` a L43, no `RELEASE_ID` a INSERT L33-36 | `6066a1533e882659eb2490e3aa496a8b458ea98f` | **P0 confirmat** |
| Entrada worker | `sif/scripts/run-aeat-worker.php:27-65` — elecció, entorn, endpoint i release; L67-88 preflight i execució sense `MigrationRunner::inspect()` ni `InvoiceTypeCoverageAuditService::audit()` | `0c672b13edff11e6296d120f5fa5ebf88ef0e8a5` | **P0 confirmat** |
| Concurrència / cua | `sif/src/Aeat/SerialWorker.php:16-66` — `GET_LOCK`, `FiscalQueueProcessor`, `runOnce()`, gate del cap de cua, release lock | `5fbac5da8d9d99f610ea316f02fc7c84bdd1897d` | Implementat, carrera MySQL no verificada |
| Preflight base | `sif/src/Service/AeatPreflight.php:15-115` — certificats, extensions, entorn, release, endpoint; no inspecció DB/F3 en aquest servei | `952c513ffeecbacdf9c0485c7b218651bff372e3` | Implementat parcialment |
| API | `sif/public/api/aeat/operations.php:22-82` — POST, HMAC, READ+RECONCILE; L86-142 summary/list/detail/preflight/reconcile; L106-110 el preflight només crida `check()` | `e2308f9a613177ac17e45f42e8d4417064d8c89a` | Implementat; gate schema/F3 API pendent |
| Reconciliació d'evidència | `sif/src/Service/AeatEvidenceReconciliationService.php:34-75` — `reconcile()`, validació entrada, transacció i lectura attempt | `19b5dfec9b2c5633191b5d98fb45b1806f3ddac8` | Implementat; contracte contextual #316 pendent |
| Suite | `sif/tests/run-uc009-tests.php:7-26,28-77` — requereix `pdo_mysql`, MySQL test exclusiu amb `GET_LOCK` i `TestDatabase::fresh()` | `825d4ffdb2f8670a4951136ba3e5165604460401` | Tests escrits; **no executats** en aquest tall |

**Dades relacionades:** `factura_registres`, `fiscal_queue`, `aeat_submission_attempt`, `aeat_worker_state`, incidències i evidència privada fora del repositori. No s'ha llegit la BD desplegada. La migració de `RELEASE_ID` **no és a main**; a #313 consta `sif/database/migrations/2026_10_08_000001_add_aeat_attempt_release_id.sql` (blob `4a96e68144aa09084bf46315e29a24b3c4f38a92`).

## 4. Superfícies i matriu acció → font → verificació

| Pàgina/acció | Font de codi | Requisit de prova | Estat en aquest tall |
| --- | --- | --- | --- |
| P-AEAT-01 shell/sessió | `codi-drive/intranet-actual/sif-registres-aeat.php`; candidat `intranet/sif-registres-aeat.php` #331 | Sessió READ / denegació sense rol | Copia de contrast / candidat, E2E NO VERIFICAT |
| P-AEAT-02 resum | JS `loadSummary()` → bridge → API `summary` → read repository | Consulta real, filtratge per permís | Implementat en codi, E2E NO VERIFICAT |
| P-AEAT-03 llista/filtres | JS `loadQueue()` → `list` | Paginació i estats reals | Implementat en codi, E2E NO VERIFICAT |
| P-AEAT-04/05 detall/intents | JS `loadDetail()` → `detail` | Integritat, cap XML/secret filtrat, RELEASE_ID coherent | Desenvolupat; contracte final #324 pendent |
| P-AEAT-06 conciliació | JS `reconcile()`/`reconcileEvidence()`, bridge i API | READ+RECONCILE, CSRF, latest attempt, cap segon SOAP, mismatch bloquejat | Desenvolupat; hardening #316 pendent |
| P-AEAT-07 diagnòstic | JS `showPreflight()` → `preflight` | Schema/F3 bloquejants i checks requerits | Pendent #324 |
| P-AEAT-08 bridge | `codi-drive/intranet-actual/ajax/sif/sifAeat.php`; candidat overlay #331 | allowlist POST, CSRF, actor compartit, HMAC | Implementat en candidata; E2E NO VERIFICAT |
| P-AEAT-09 API | `sif/public/api/aeat/operations.php` | Contracte de rols, errors anonimitzats, schema/F3 | Parcial; #324 |
| P-AEAT-10/12 worker | `sif/scripts/run-aeat-worker.php`, `SerialWorker`, repositoris | TEST/PROD, RELEASE_ID, BD MySQL 8, flow-control, timeout, stale claim | Parcial; #313 i #381 |
| P-AEAT-11 menú | `codi-drive/intranet-actual/preflight-sif-registres-aeat-menu.php` | Alta `apartats`, perfil sense rol, captures PRE | NO VERIFICAT; no copiar com a pàgina |

## 5. UML de contracte del tall (codi main vs objectiu, NO E2E validat)

### Seqüència ACTUAL del worker

```mermaid
sequenceDiagram
  participant CLI as run-aeat-worker.php
  participant Gate as AeatReleaseGate
  participant PF as AeatPreflight
  participant SW as SerialWorker
  participant Proc as FiscalQueueProcessor
  participant DB as MySQL
  participant T as SoapTransport
  participant AEAT as AEAT
  CLI->>Gate: assertProductionAllowed() [només PROD]
  CLI->>PF: check(config)
  alt not ready
    PF-->>CLI: bloqueig
  else ready
    CLI->>SW: runOnce(recoverStale)
    SW->>DB: GET_LOCK / llegir cap de cua
    SW->>Proc: processNext()
    Proc->>DB: begin attempt [ENVIRONMENT='preproduction' fix]
    Proc->>T: send
    T->>AEAT: SOAP
    AEAT-->>T: resultat o incertesa
    Proc->>DB: completar / REVIEW segons evidència
    SW->>DB: RELEASE_LOCK
  end
```

### Activitat FINAL de seguretat (no integrada)

```mermaid
flowchart TD
  A["CLI TEST/PROD"] --> B{"mode+entorn+endpoint concorden?"}
  B -- No --> X["FAIL CLOSED: sense SOAP"]
  B -- Sí --> C{"PROD?"}
  C -- Sí --> D{"release gate + RELEASE_ID?"}
  D -- No --> X
  D -- Sí --> E["MigrationRunner::inspect()"]
  C -- No --> E
  E --> F{"schema READY?"}
  F -- No --> X
  F -- Sí --> G["InvoiceTypeCoverageAuditService::audit()"]
  G --> H{"F3 absent i abast vàlid?"}
  H -- No --> X
  H -- Sí --> I["SerialWorker + fencing / intent ambiental + release"]
  I --> J["SOAP; request/response custodiats"]
  J --> K{"resultat acreditat?"}
  K -- Sí --> L["Consolidar sense duplicar"]
  K -- No --> M["REVIEW; conciliació sense segon SOAP"]
```

Els UML detallats de classes, seqüències, activitats i accions P-AEAT-01...12 continuen a `01-uml-actual-final-2026-10-09.md`; les signatures han de ser recontrastades després d'integrar #313/#316/#324/#331. No és una validació del runtime productiu.

## 6. PR, concurrència de treball i ordre d'integració

Comparació **contra aquest main concret** (ahead/behind Git):
- #213 (`9a583db6...`): **214/356** — antic paquet global, no fer merge massiu.
- #313 (`4455327f...`): **30/33** — ledger, migració i worker; DRAFT.
- #316 (`e6187219...`): **39/33** — reconciliació, PR apilada sobre #313; DRAFT.
- #324 (`12d91428...`): **41/33** — API/read model, PR apilada sobre #313; DRAFT.
- #331 (`54ba3da5...`): **15/32** — overlay intranet; DRAFT.
- #381 (`70e9e2dc...`): **8/36** — `FiscalQueueProcessor` compartit UC-005/009; DRAFT.

Ja integrats: #23, #133, #297, #302 i #351, a més de #357/#378/#389 d'UC-005 (revisar efectes transversals). **No duplicar cap component compartit** ni portar blobs de #213 sense contrast amb main.

**Gates separats:** (1) #313: migració + context ledger + schema/F3, aïllar MySQL 8; (2) #316: proves adversarials DB↔evidència/últim intent, NO segon SOAP; (3) #324: API preflight/read model/roles; (4) #331: overlay + sessió, menú, CSRF i HMAC reals; (5) regressions #381 amb processador compartit; (6) PRE TEST real i acta; (7) autorització separada PROD.

## 7. Evidències, CI i decisió de lliurament

Execucions GitHub Actions observades:
- #313: [37888950503](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37888950503).
- #316: [37889062015](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37889062015).
- #324: [37889218315](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37889218315).
- #331: [37889570083](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37889570083).

Tots quatre runs consten `failure`, però els jobs inspeccionats mostren `steps=null`: **no és un resultat funcional de tests**. No es coneix la causa exacta del pre-run. La prova hermètica local del CLI de #302 (5 escenaris / 33 assercions, document `07-evidencia-preflight-cli-aillat-2026-10-09.md`) és una evidència prèvia, **no** una execució en aquest nou tall ni contra MySQL real.

**No executat aquí:** PHP lint, runner complet, DB MySQL real, XML/XSD/AEAT TEST, navegador, HTTPS efectiu ni desplegament. S'ha fet exclusivament verificació estàtica contra GitHub i inspecció Git/CI. El runner canònic crida `TestDatabase::fresh()`, de manera que s'ha d'executar **només en BD de test aïllada**.

**Reorganització:** `original/` i `codi-drive/` immutables per a aquesta represa; `sif/` es manté al seu lloc; `intranet/` només via PR #331 després de compatibilitat; `documentacio-pendent-validacio/` intacte; annex propi a `documentacio/04-casos-us/UC-009/`; `web/`, `intranet-alumne/` i `intranet-tutor/` sense candidat específic justificat.

**Dictamen:** DOCUMENTACIÓ CONTRASTADA AL TALL / IMPLEMENTAT PARCIALMENT A MAIN + CODI CANDIDAT EN PR / TESTS HEAD NO EXECUTATS / PREPRODUCCIÓ NO VERIFICADA / PROD **NO-GO**. No fusionar PR funcionals fins a compatibilitat i evidència executada. Cap desplegament.


## 8. Segona comprovació executada (10/10/2026): #313 i dependència #381

**Fonts exactes recuperades de GitHub, sense moure-les a `main`:**

| Font | Branca | Blob SHA |
| --- | --- | --- |
| `sif/scripts/run-aeat-worker.php` | #313 | `eae36bc415181f69ac015cfa9942ceea0058589c` |
| `sif/src/Aeat/SerialWorker.php` | #313 | `a8c745e2cadd5c999d01446d6bf8348c025db0ff` |
| `sif/src/Repository/AeatSubmissionAttemptRepository.php` | #313 | `4d51affeb3a1decb4169dfb797df6fb3003c3a15` |
| `sif/src/Aeat/SoapTransport.php` | #313 | `ad26a6bd08236020633d1637a77bfa0cf0481419` |
| `sif/database/migrations/2026_10_08_000001_add_aeat_attempt_release_id.sql` | #313 | `4a96e68144aa09084bf46315e29a24b3c4f38a92` |
| `sif/src/Service/FiscalQueueProcessor.php` | #381 | `0d27652466b8472f9e6d9d5605baea63150b42df` |
| `sif/src/Service/RectificationSourceAeatSendGuard.php` | main | `eb5d4cf808965e01f2acec6a223623290750c26e` |

**Proves de contracte estàtic executades sobre el contingut exacte retornat pel connector:** **27/27 PASS**. Les assercions han comprovat l'exclusivitat del mode CLI, la concordança entorn/endpoint/release, l'ordre de checks schema → F3 → construcció del worker, les denegacions fail-closed, el context persistit al ledger, la migració additiva, el release gate abans d'enviar i la presència/ordre del guard UC-005 abans de crear l'intent. **Això comprova codi textual i ordre aparents, no comportament runtime ni compilació.**

**Proves locals PHP 8.4.24 amb còpies byte a byte verificades per `git hash-object`:**
- `php -l sif/scripts/run-aeat-worker.php`: **PASS**, blob exacte `eae36bc415181f69ac015cfa9942ceea0058589c`.
- `php -l sif/src/Aeat/SerialWorker.php`: **PASS**, blob exacte `a8c745e2cadd5c999d01446d6bf8348c025db0ff`.
- Constructor **real** de `SerialWorker` carregat des d'aquest fitxer exacte amb dependències inerts (`AeatTransport`, `SoapTransport` i `AeatSubmissionAttemptRepository` simulats; `PDO` que llança excepció si hi ha query): **11/11 PASS**. Casos: defaults TEST, context PROD vàlid, entorn desconegut, release absent, release prohibida en TEST, SOAP TEST coherent, mismatch TEST/PROD, PROD sense release, release diferent i PROD concordant. **El repositori d'intents complet, SOAP real i MySQL NO s'han executat** en aquests 11 casos.
- L'entorn d'aquesta execució disposa de PHP 8.4.24 amb `PDO` i `openssl`, però **no** de `pdo_mysql`, `curl`, `mbstring` ni `dom`. No és apte per a `sif/tests/run-uc009-tests.php` ni per enviar a l'AEAT.

**Revisió transversal del patch #381:** injecta un `RectificationSourceAeatSendGuard` opcional com a darrer paràmetre de `FiscalQueueProcessor`; abans de crear `$attemptUuid` executa `assertSendable()` en una transacció i separa `UC005_RECTIFICATION_SOURCE_AEAT_NOT_ACCEPTED` de `UC005_SOURCE_PREFLIGHT_TECHNICAL_FAILURE`. No edita els mateixos fitxers de la #313, però és un **component consumit pel worker**: manca prova conjunta amb el context `ENVIRONMENT/RELEASE_ID`, el preflight i la cua.

**Resultat i decisió:** sintaxi PHP de **dos fitxers** i contracte constructor amb dobles acreditats; resta de fitxers #313 i #381 només contrastats estàticament. No afirmar `SUITE_CI_PASS`, `MYSQL_PASS`, `AEAT_TEST_PASS` ni `PROD_READY`. Les PR #313/#316/#324/#331/#381 es mantenen sense merge funcional, amb **PROD NO-GO**.
