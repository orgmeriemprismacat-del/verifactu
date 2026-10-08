# UC-009 · Manifest d'entrega — 2026-10-08

**Cas d'ús:** UC-009 · Remetre registre fiscal a AEAT  
**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Base auditada:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`  
**Branca de revalidació:** `audit/uc-009-completar-pendents-2026-10-08`  
**PR:** #213  
**Estat global:** `IMPLEMENTAT / CI HEAD NO EXECUTAT / PRE PENDENT / PROD NO-GO`

## 1. Veredicte d'entrega

| Àrea | Estat | Observació |
| --- | --- | --- |
| Fitxa funcional | LLESTA | v1.5, revalidada 08/10 |
| PHP/JS panell | IMPLEMENTAT | sessió, rols, CSRF, HMAC, read/reconcile |
| Worker/cua | IMPLEMENTAT | lock emissor, fencing, REVIEW, no retry cec |
| Transport TEST | IMPLEMENTAT | endpoint canònic TEST |
| Transport PROD | IMPLEMENTAT EN CODI | només sota `AeatReleaseGate`; operativament NO-GO |
| Ledger attempts | IMPLEMENTAT | environment, evidence anchors i release id |
| Evidència privada | IMPLEMENTAT | preassignació, hashes, HTTP anchor, metadata de transport |
| Reconciliació terminal | IMPLEMENTAT | sense segon SOAP |
| Reconciliació UNCERTAIN | IMPLEMENTAT | bundle verificat + anchors DB |
| UML classes | LLEST | ACTUAL/FINAL alineat |
| UML seqüències | LLEST | ACTUAL/FINAL + TEST/PROD/release |
| UML activitats | LLEST | ACTUAL/FINAL + pàgines/apartats |
| Traçabilitat | LLESTA | GAP09-01…52, amb estat actual |
| Proves escrites | LLESTES | inclòs hardening PR #213 |
| CI històric | ACREDITAT | PR #133/#184/#192 |
| CI HEAD #213 | NO EXECUTAT | GitHub Actions acaba abans de crear passos |
| Acceptació PRE | PENDENT | protocol preparat |
| Producció | NO-GO | requereix qualificació i release formal |

## 2. Documentació funcional i UML

### Fitxa funcional
- `documentacio/06-fitxes-funcionals/uc-009.md`
- `documentacio/06-fitxes-funcionals/README.md`

### UML / model funcional
- `documentacio/07-uml-integrat/uc-009-remetre-registre-aeat.md`
- `documentacio/07-uml-integrat/uc-009-classes-actual-final.md`
- `documentacio/07-uml-integrat/uc-009-sequencies-actual-final.md`
- `documentacio/07-uml-integrat/uc-009-activitats-actual-final.md`
- `documentacio/07-uml-integrat/uc-009-auditoria-tracabilitat-2026-10-03.md`
- `documentacio/07-uml-integrat/uc-009-revalidacio-2026-10-08.md`

### Governança / desplegament
- `documentacio/05-governanca-operacio/uc-009-panell-registres-aeat-desplegament.md`
- `documentacio/05-governanca-operacio/24-diccionari-camps-i-valors.md`

## 3. Evidències i acceptació

- `documentacio/09-evidencies/UC-009/00-tancament-tecnic-2026-09-30.md`
  - evidència històrica del tall inicial;
  - actualitzat per distingir tancament històric i reobertura runtime.
- `documentacio/09-evidencies/UC-009/01-ci-runtime-revalidacio-2026-10-08.md`
  - cronologia CI;
  - diferència entre runs amb passos i `steps=null`;
  - reexecució manual del PR #213;
  - criteri de desbloqueig.
- `documentacio/09-evidencies/UC-009/02-acceptacio-preproduccio-uc-009.md`
  - checklist PRE;
  - migracions;
  - certificat;
  - rols;
  - panell;
  - REVIEW;
  - UNCERTAIN;
  - enviament AEAT TEST;
  - evidències mínimes;
  - GO/NO-GO.

## 4. Codi executable UC-009

### Intranet
- `codi-drive/intranet-actual/sif-registres-aeat.php`
- `codi-drive/intranet-actual/js/sif-registres-aeat.js`
- `codi-drive/intranet-actual/css/sif-registres-aeat.css`
- `codi-drive/intranet-actual/SifInternalAeatClient.php`
- `codi-drive/intranet-actual/ajax/sif/sifAeat.php`
- `codi-drive/intranet-actual/preflight-sif-registres-aeat-menu.php`

### API / lectura / reconciliació
- `sif/public/api/aeat/operations.php`
- `sif/src/Repository/AeatOperationsReadRepository.php`
- `sif/src/Service/AeatReviewReconciliationService.php`
- `sif/src/Service/AeatEvidenceReconciliationService.php`

### Worker / cua / ledger
- `sif/scripts/run-aeat-worker.php`
- `sif/scripts/preflight-aeat-worker.php`
- `sif/src/Aeat/SerialWorker.php`
- `sif/src/Service/FiscalQueueProcessor.php`
- `sif/src/Repository/FiscalQueueRepository.php`
- `sif/src/Repository/AeatSubmissionAttemptRepository.php`

### Transport i evidència
- `sif/src/Aeat/SoapTransport.php`
- `sif/src/Aeat/FlowControlledTransport.php`
- `sif/src/Aeat/AeatReleaseGate.php`
- `sif/src/Aeat/ClientCertificate.php`
- `sif/src/Aeat/EvidenceStore.php`
- `sif/src/Aeat/EvidenceVerifier.php`
- `sif/src/Aeat/XmlCodec.php`
- `sif/src/Aeat/ResponseParser.php`
- `sif/src/Service/AeatPreflight.php`

## 5. Migracions UC-009 rellevants

| Migració | Finalitat |
| --- | --- |
| `2026_09_29_000010_add_aeat_queue_claim_token.sql` | fencing/ownership de cua |
| `2026_10_04_000033_add_aeat_attempt_evidence_id.sql` | correlació intent↔evidència |
| `2026_10_04_000034_anchor_aeat_evidence_response.sql` | hash/HTTP de resposta ancorats a MySQL |
| `2026_10_08_000001_add_aeat_attempt_release_id.sql` | release id productiu ancorat al ledger |

La nova migració és additiva i `MigrationRunner::inspect()` forma part del gate abans del worker.

## 6. Contracte del ledger d'intents

### TEST
- `ENVIRONMENT=preproduction`;
- `RELEASE_ID=NULL`;
- endpoint real = `SoapTransport::TEST_ENDPOINT`;
- `EVIDENCE_ID` preassignat abans de xarxa.

### PROD
- `ENVIRONMENT=production`;
- `RELEASE_ID` obligatori;
- endpoint real = `SoapTransport::PRODUCTION_ENDPOINT`;
- `AeatReleaseGate` obligatori;
- `RELEASE_ID DB == release_id bundle` obligatori per conciliació.

### Comú
- `REQUEST_HASH`;
- `EVIDENCE_RESPONSE_SHA256`;
- `EVIDENCE_HTTP_STATUS`;
- estat de l'intent;
- response code / CSV quan existeixen.

## 7. Proves focalitzades UC-009

Runner:
- `sif/tests/run-uc009-tests.php`

Cobertura rellevant:
- `AeatWorkflowTest`
- `FiscalQueueProcessorTest`
- `AeatEvidenceReconciliationServiceTest`
- `AeatReviewReconciliationServiceTest`
- `AeatOperationsReadRepositoryTest`
- `AeatIntranetUiContractTest`
- `AeatWorkerPreflightScriptTest`
- `AeatPreflightTest`
- `AeatReleaseGateTest`
- `AeatIntegrityTest`
- `AeatProtocolTest`
- `AeatSecurityTest`
- `InternalApiAuthenticatorTest`
- `PayloadIdempotencyFlowTest`
- `SifSchemaTest`

Hardening específic PR #213:
- TEST/PROD environment ledger;
- PROD release id obligatori;
- PRE no admet release id;
- DB↔bundle environment/mode/endpoint;
- DB↔bundle release id;
- runtime templates;
- schema migration gate.

## 8. CI

Workflow focalitzat:
- `.github/workflows/uc-009-audit.yml`

### Evidència verda històrica
- PR #133 final: UC-009 + suites SIF SUCCESS;
- PR #184: TEST/PROD + release gate amb checks principals SUCCESS;
- PR #192: UC-009 SUCCESS amb passos reals.

### HEAD actual
Els workflows del PR #213 continuen acabant abans d'executar passos:
- `steps=null`;
- no checkout;
- no PHP;
- no MySQL;
- no lint;
- no tests.

**Classificació correcta:** `CI HEAD NO EXECUTAT`.

No classificar com a regressió de codi fins que el job arribi al runner.

## 9. GAPs de la revalidació

La traçabilitat completa és al document d'auditoria. El bloc post-runtime inclou:

- GAP09-29 — environment ledger;
- GAP09-30 — release gate fora del runner;
- GAP09-31 — variable mode documental;
- GAP09-32 — plantilla PROD incompleta;
- GAP09-33 — cobertura workflow runtime;
- GAP09-34 — identitat fiscal/endpoints a templates;
- GAP09-35 — evidence metadata no vinculada al ledger;
- GAP09-36 — Actions no inicia passos;
- GAP09-37 — release id sense àncora MySQL;
- GAP09-38 — manca de schema gate abans del worker;
- GAP09-39 — visibilitat operativa `ENVIRONMENT`/`RELEASE_ID` al panell;
- GAP09-40 — preflight web sense schema gate;
- GAP09-41 — preflight diferencia bloquejants i diagnòstics;
- GAP09-42 — reconcile terminal sense contracte TEST/PROD;
- GAP09-43 — reconcile terminal sense àncora de resposta;
- GAP09-44 — CLI required_checks sense schema;
- GAP09-45 — plantilla PROD prearmada;
- GAP09-46 — evidence reconcile valida canal AEAT_WORKER;
- GAP09-47 — cobertura CI de schema/preflight/runtime.
- GAP09-48 — plantilla PROD parsejable: flag `SIF_AEAT_PRODUCTION_ENABLED=0` com a clau real, no comentada.
- GAP09-49 — `ready_to_send` reflecteix el GO operatiu final;
- GAP09-50 — gate F3 aplicat al worker real i als preflights CLI/web;
- GAP09-51 — contract test UI/preflight reparat i executable.
- GAP09-52 — errors inesperats CLI/API redactats sense exposar detalls interns.

Tots els de codi/documentació queden tractats al PR #213. GAP09-36 continua obert com a bloqueig d'infraestructura/compte.

## 10. Pàgines / apartats

| ID | Superfície | Codi | Estat |
| --- | --- | --- | --- |
| P-AEAT-01 | shell intranet | PHP | implementat |
| P-AEAT-02 | resum | JS/API | implementat |
| P-AEAT-03 | cua/filtres | JS/API | implementat |
| P-AEAT-04 | detall registre | JS/API | implementat |
| P-AEAT-05 | intents | read model + UI amb `ENVIRONMENT`/`RELEASE_ID` | implementat |
| P-AEAT-06 | reconcile | API/service | implementat |
| P-AEAT-07 | preflight | UI/CLI fail-closed amb `schema_ready`, `declared_invoice_scope_valid`, `required_checks` i `ready_to_send` final | implementat |
| P-AEAT-08 | bridge AJAX | PHP | implementat |
| P-AEAT-09 | API operativa | SIF | implementat |
| P-AEAT-10 | worker CLI | SIF | implementat |
| P-AEAT-11 | menú apartats | preflight disponible | desplegament real pendent |
| P-AEAT-12 | PROD | codi release-gated | NO-GO operatiu |

## 11. Què queda abans de poder signar l'entrega

### Bloqueig tècnic extern
- recuperar execució real de GitHub Actions;
- obtenir PASS del HEAD final.

### Acceptació PRE
- aplicar/verificar migracions;
- configurar secrets/rols;
- alta real de menú;
- certificat i EvidenceStore;
- perfils d'accés;
- panel contract;
- REVIEW controlat;
- UNCERTAIN controlat;
- enviament AEAT TEST;
- conservar expedient d'evidència.

### PROD
No forma part de l'acceptació PRE. Continua **NO-GO**.

## 12. Declaració de l'estat actual

A data 2026-10-08, UC-009 es pot descriure com:

> **Funcionalitat i documentació tècnica implementades i revalidades sobre codi; hardening TEST/PROD, ledger, release i evidència aplicat al PR #213. El HEAD actual no disposa encara d'una execució CI perquè GitHub Actions falla abans d'assignar passos. L'acceptació real de preproducció i l'enviament AEAT TEST continuen pendents. Producció continua NO-GO.**

No utilitzar encara les etiquetes `PRODUCTION_READY`, `PREPROD_ACCEPTED` ni `AUDIT_CLOSED_OPERATIONALLY`.
