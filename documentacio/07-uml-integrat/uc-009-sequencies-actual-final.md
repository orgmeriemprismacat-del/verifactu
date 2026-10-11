# UC-009 · Diagrames de seqüència ACTUAL / FINAL per superfície

**Revalidació:** 2026-10-08  
**Tall base actual:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`

## 1. SQ09-01 · Obrir panell i carregar resum/cua

### ACTUAL

```mermaid
sequenceDiagram
autonumber
actor U as Usuari intranet
participant P as sif-registres-aeat.php
participant JS as sif-registres-aeat.js
participant B as ajax/sif/sifAeat.php
participant C as SifInternalAeatClient
participant API as /api/aeat/operations.php
participant Auth as InternalApiAuthenticator
participant R as AeatOperationsReadRepository
participant DB as BD SIF

U->>P: GET /sif-registres-aeat.php
P->>P: comprovarSessio
P->>P: exigir intersecció amb SIF_AEAT_READ_ROLES
alt sense rol read
 P-->>U: HTTP 403
else rol read
 P->>P: crear CSRF si falta
 P-->>U: HTML + JS
end
JS->>B: POST {action: summary}
B->>B: validar sessió
B->>C: request(actor,roles,payload)
C->>C: request id + body hash + HMAC
C->>API: POST HTTPS signat
API->>Auth: authenticate()
Auth->>DB: reclamar request id / anti-replay
API->>R: summary()
R->>DB: mètriques cua + intents + incidències
R-->>API: projecció segura
API-->>C: JSON
C-->>B: JSON
B-->>JS: JSON
par càrrega inicial
  JS->>B: POST {action: list, limit:100}
  B->>C: petició signada
  C->>API: list
  API->>R: listQueue()
  R->>DB: SELECT projecció cua
  DB-->>R: files
  R-->>JS: via API/bridge
end
```

### FINAL

Mateixa seqüència, amb el menú i els rols de preproducció verificats. La pàgina no ha de rebre secrets HMAC, `PAYLOAD_JSON` ni `XML_PAYLOAD`.

## 2. SQ09-02 · Filtrar cua i obrir detall

### ACTUAL / FINAL

```mermaid
sequenceDiagram
autonumber
actor U as Usuari
participant JS as Panell JS
participant API as API AEAT
participant R as AeatOperationsReadRepository
participant DB as BD SIF

U->>JS: seleccionar STATUS
JS->>API: list(status) via bridge HMAC
API->>R: listQueue(status,100)
R->>DB: SELECT cua + factura
DB-->>R: projecció sense payload fiscal
R-->>JS: files
U->>JS: Veure queue_id
JS->>API: detail(queue_id) via bridge HMAC
API->>R: detail(queue_id)
R->>DB: cua + registre + attempts + incidències
DB-->>R: projecció
R-->>JS: detall
JS-->>U: estat cua != estat AEAT + intents + incidències
```

**Invariant:** `fiscal_queue.STATUS=SENT` no s'ha de presentar com `factura_registres.ESTAT_AEAT=ACCEPTED`.

## 3. SQ09-03 · Preflight des del panell

### ACTUAL

```mermaid
sequenceDiagram
autonumber
actor U as Usuari
participant JS as Panell JS
participant API as API AEAT
participant PF as AeatPreflight
participant MR as MigrationRunner
participant Scope as InvoiceTypeCoverageAuditService
participant DB as BD SIF

U->>JS: Preflight
JS->>API: {action: preflight} via bridge HMAC
API->>PF: check(config aeat)
PF->>PF: extensions + endpoint + schemas + certificat + evidence store
PF-->>API: ready + checks + required_checks
API->>MR: inspect(DB)
MR-->>API: schema_ready
alt schema ready
 API->>Scope: audit(DB)
 Scope-->>API: f3_absent
else schema incomplet
 API->>API: declared_invoice_scope_valid=false
end
API-->>JS: ready + schema_ready + declared_invoice_scope_valid (sense secrets)
JS-->>U: Preparat / No preparat + ACCEPTED/REJECTED/N/A
```

### FINAL

Afegir evidència d'entorn al procés de release; un preflight `ready=true` continua sense equivaldre a una acceptació real AEAT.

## 4. SQ09-04 · Claim i remissió del worker

### ACTUAL

```mermaid
sequenceDiagram
autonumber
participant CLI as run-aeat-worker.php
participant W as SerialWorker
participant Q as FiscalQueueRepository
participant P as FiscalQueueProcessor
participant A as AeatSubmissionAttemptRepository
participant T as FlowControlledTransport/SoapTransport
participant X as AEAT TEST/PROD
participant DB as BD SIF

CLI->>CLI: exigir CLI + mode/env/objectiu coherents
CLI->>CLI: AeatPreflight
CLI->>CLI: MigrationRunner.inspect
CLI->>CLI: InvoiceTypeCoverageAuditService.audit
alt config/schema/F3 no ready
 CLI-->>CLI: bloqueig abans de SerialWorker i abans de xarxa
else GO
 CLI->>W: construir amb submissionEnvironment + releaseId i runOnce()
end
W->>DB: GET_LOCK emissor
W->>DB: llegir head de fiscal_queue
W->>P: processNext()
P->>Q: claimNext()
Q->>DB: FOR UPDATE -> PROCESSING + ATTEMPTS + CLAIM_TOKEN
P->>Q: assertImmutablePayload()
Q->>DB: comparar snapshot/registre immutable
P->>A: begin()
A->>DB: INSERT attempt STARTED + ENVIRONMENT + RELEASE_ID + EVIDENCE_ID
A-->>P: uuid_attempt + evidence_id
P->>T: send(payload + context preassignat)
T->>T: EvidenceStore::beginWithId(evidence_id)
T->>X: SOAP/mTLS
X-->>T: resposta
T-->>P: status + response + request_xml + response_sha256 + HTTP
P->>A: anchorEvidenceResponse()
A->>DB: persistir hash/HTTP independent del bundle
P->>A: complete()
A->>DB: intent terminal
P->>Q: complete()
Q->>DB: SENT + registre/factura ESTAT_AEAT
W->>DB: RELEASE_LOCK
```

### FINAL

La seqüència es manté. Per producció cal una política explícita d'entorn/release; no s'ha d'eliminar el bloqueig actual canviant només la URL.

## 5. SQ09-05 · Error tècnic retryable

### ACTUAL / FINAL

```mermaid
sequenceDiagram
participant P as FiscalQueueProcessor
participant A as AttemptRepository
participant Q as QueueRepository
participant I as IncidentRepository
participant DB as BD

P->>A: attempt STARTED
P-xP: error sense resultat remot acreditat
P->>A: FAILED
P->>Q: fail()
alt ATTEMPTS < max
 Q->>DB: RETRY + NEXT_RETRY_AT
else intents esgotats
 Q->>DB: DEAD_LETTER + ESTAT_AEAT=ERROR
 P->>I: AEAT_DEAD_LETTER
end
```

## 6. SQ09-06 · Resultat remot incert

### ACTUAL / FINAL

```mermaid
sequenceDiagram
participant P as FiscalQueueProcessor
participant A as AttemptRepository
participant Q as QueueRepository
participant I as IncidentRepository
participant DB as BD

P-xP: AeatDeliveryUncertainException / resultat no consolidable
P->>A: UNCERTAIN si correspon
P->>Q: holdForReview()
Q->>DB: STATUS=REVIEW, NEXT_RETRY_AT=NULL
P->>I: incidència AEAT específica
Note over P,DB: no hi ha retry automàtic
```

## 7. SQ09-07 · Conciliar REVIEW des del panell

### ACTUAL

```mermaid
sequenceDiagram
autonumber
actor U as Responsable autoritzat
participant JS as Panell JS
participant B as Bridge intranet
participant API as API AEAT
participant S as AeatReviewReconciliationService
participant Q as FiscalQueueRepository
participant DB as BD SIF

U->>JS: Conciliar sense reenviar
JS->>U: confirmació explícita
U->>JS: confirmar
JS->>B: POST reconcile + queue_id + attempt_uuid + CSRF
B->>B: hash_equals(CSRF)
B->>API: HMAC server-to-server
API->>API: exigir rol READ + rol RECONCILE
API->>S: reconcile(queueId,attemptUuid,actor)
S->>Q: reviewForUpdate()
Q->>DB: SELECT REVIEW FOR UPDATE
S->>DB: carregar attempt del mateix queue
S->>S: latest attempt + estat terminal
S->>S: validar ENVIRONMENT/RELEASE_ID/ENDPOINT_CODE
S->>S: exigir EVIDENCE_ID + response SHA256 + HTTP 200 ancorats
S->>S: validar anchors DB == RESPONSE_JSON
S->>S: regenerar XML des snapshot immutable + validar REQUEST_HASH
S->>Q: reconcileReview()
Q->>DB: REVIEW -> SENT + resultat original
S->>DB: resoldre incidència + operational_event
S-->>JS: reconciled_without_resend=true
JS-->>U: resultat actualitzat
```

### FINAL

Mateixa seqüència. Aquesta acció normal només accepta intents terminals persistits amb ledger TEST/PROD coherent i resposta ancorada (`EVIDENCE_ID` + SHA-256 + HTTP 200). Un `UNCERTAIN` es manté `REVIEW` en aquest camí i només pot passar al camí SQ09-10 si existeix evidència privada completa i verificable. Cap UI disposa d'una acció que faci un segon SOAP.

## 8. SQ09-08 · Deep-link des d'incidències

### ACTUAL / FINAL

```mermaid
sequenceDiagram
actor U as Gestor
participant Inc as Panell incidències
participant P as sif-registres-aeat.php
participant JS as sif-registres-aeat.js

U->>Inc: obrir reparació FISCAL_QUEUE
Inc-->>P: /sif-registres-aeat.php?queue_id=N
P-->>JS: shell autoritzat
JS->>JS: llegir queue_id numèric
JS->>JS: loadDetail(N)
Note over JS: no executa reconcile automàticament
```

## 9. SQ09-07b · Resposta terminal amb flow wait invàlid

### ACTUAL corregit / FINAL

```mermaid
sequenceDiagram
autonumber
participant P as FiscalQueueProcessor
participant F as FlowControlledTransport
participant T as SoapTransport
participant X as AEAT
participant DB as aeat_worker_state
participant Q as FiscalQueueRepository

F->>DB: NEXT_SEND_AT = now + 60s abans de xarxa
F->>T: send(snapshot)
T->>X: SOAP/mTLS
X-->>T: resposta terminal
T-->>F: ACCEPTED/WITH_ERRORS/REJECTED + flow_wait_seconds
alt flow_wait vàlid
 F->>DB: persistir max(60, wait)
else flow_wait invàlid
 F->>F: fallback 60 + requires_review=true
 F->>DB: mantenir/persistir espera conservadora
end
F-->>P: retornar resultat terminal
P->>Q: complete()
Q->>DB: fiscal_queue=SENT + ESTAT_AEAT terminal
Note over P,Q: Mai RETRY només per una anomalia posterior al resultat remot
```

## 10. SQ09-09 · Recuperar un `PROCESSING` caducat

### ACTUAL corregit / FINAL

```mermaid
sequenceDiagram
autonumber
participant W as SerialWorker
participant P as FiscalQueueProcessor
participant Q as FiscalQueueRepository
participant I as IncidentRepository
participant DB as BD SIF
participant T as AeatTransport

W->>P: recoverStaleLocks(900)
P->>DB: SELECT stale PROCESSING FOR UPDATE
DB-->>P: queue_id + UUID_FACTURA
P->>DB: lock últim attempt del queue
alt attempt STARTED
 P->>DB: STARTED -> UNCERTAIN mantenint EVIDENCE_ID
end
P->>Q: recoverStaleLocks()
Q->>DB: PROCESSING -> REVIEW
Q->>DB: LOCKED_AT=NULL, CLAIM_TOKEN=NULL, NEXT_RETRY_AT=NULL
P->>I: openDetailed(AEAT_STALE_PROCESSING)
I->>DB: INSERT/REUSE incidència idempotent
W->>DB: llegir head
DB-->>W: STATUS=REVIEW
W-->>W: HEAD_REQUIRES_REVIEW
Note over W,T: AeatTransport NO és invocat
```

**Invariant de seguretat:** un timeout de lock local no és evidència que AEAT no hagi rebut el SOAP. La recuperació només allibera ownership local; qualsevol nou enviament exigeix revisió/conciliació explícita.

## 11. SQ09-10 · Conciliar un intent UNCERTAIN des d'evidència privada

### ACTUAL implementat / FINAL

```mermaid
sequenceDiagram
autonumber
actor U as Responsable autoritzat
participant JS as Panell intranet
participant B as Bridge + CSRF
participant API as API AEAT HMAC
participant S as AeatEvidenceReconciliationService
participant EV as EvidenceVerifier
participant FS as Evidence store privat
participant RP as ResponseParser
participant A as AeatSubmissionAttemptRepository
participant Q as FiscalQueueRepository
participant DB as BD SIF

U->>JS: Validar evidència i conciliar
JS->>B: POST reconcile_evidence + queue_id + attempt_uuid + CSRF
B->>API: petició HMAC server-to-server
API->>API: exigir rol READ + rol RECONCILE
API->>S: reconcile(queue, attempt, actor)
S->>Q: reviewForUpdate()
Q->>DB: lock queue REVIEW
S->>DB: carregar últim attempt
S->>S: exigir STATUS=UNCERTAIN + EVIDENCE_ID
S->>EV: readVerifiedPair(privateDir,evidenceId)
EV->>FS: verificar hashes + no symlinks + mida
FS-->>EV: request.xml + response.xml
EV-->>S: parella íntegra + hash/HTTP + metadata transport
S->>DB: llegir ENVIRONMENT + ENDPOINT_CODE + RELEASE_ID + EVIDENCE_RESPONSE_SHA256 + EVIDENCE_HTTP_STATUS
S->>S: exigir ENDPOINT_CODE=AEAT_WORKER + environment/mode/endpoint coherents
S->>S: exigir RELEASE_ID DB == release_id bundle
S->>S: exigir HTTP 200 i hash bundle == hash BD
S->>S: regenerar request XML des snapshot immutable
S->>S: request evidència == request immutable + REQUEST_HASH
S->>RP: parse(response.xml, snapshot)
RP-->>S: estat terminal validat
S->>A: completeUncertainFromEvidence()
A->>DB: UNCERTAIN -> estat terminal
S->>Q: reconcileReview()
Q->>DB: REVIEW -> SENT + ESTAT_AEAT
S->>DB: resoldre incidències + operational_event
S-->>JS: reconciled_without_resend=true
JS-->>U: resultat terminal
Note over S,Q: cap AeatTransport / SoapTransport és invocat
```

### Bloqueig explícit

Si l'intent no és `UNCERTAIN`, no té `EVIDENCE_ID`, no té una àncora DB de resposta, l'evidència és incompleta/alterada, l'HTTP no és 200, el hash del bundle no coincideix amb l'àncora, la metadata no correspon al mateix attempt/factura/ordre **o al mateix entorn/mode/endpoint AEAT**, el `release_id` és incoherent, el request no coincideix o la resposta no valida per aquella factura, la seqüència acaba en conflicte i el job continua `REVIEW`. En el worker normal, un stale `STARTED` es converteix primer a `UNCERTAIN` mantenint l'ID preassignat.

## 12. Matriu de verificació

| Seqüència | Codi localitzat | Prova existent abans | Cobertura afegida 03/10 |
| --- | --- | --- | --- |
| SQ09-01 | sí | repositori/API/auth genèrics | contracte UI intranet |
| SQ09-02 | sí | `AeatOperationsReadRepositoryTest` | contracte UI |
| SQ09-03 | sí | `AeatPreflightTest`, worker preflight | contracte UI |
| SQ09-04 | sí | `AeatWorkflowTest`, `FiscalQueueProcessorTest` | CI path/lint panell |
| SQ09-05 | sí | sí | — |
| SQ09-06 | sí | sí | — |
| SQ09-07 | sí | `AeatReviewReconciliationServiceTest` | UUID estricte + contracte UI |
| SQ09-07b | sí | `AeatWorkflowTest::testInvalidRemoteFlowWaitKeepsTerminalResultAndRequiresReviewWithoutResend` | resultat terminal preservat |
| SQ09-08 | sí | `IncidentPanelUiContractTest` | contracte UI UC-009 |
| SQ09-09 | sí | tests stale de `FiscalQueueProcessorTest` i `AeatWorkflowTest` | `PROCESSING → REVIEW`, cap transport |
| SQ09-10 | implementat | `AeatEvidenceReconciliationServiceTest` | evidència íntegra + mismatch request/attempt/entorn/endpoint fail-closed |

## 13. Estat

- **Documentat:** sí, seqüències ACTUAL/FINAL separades.
- **Implementat:** totes les seqüències ACTUAL, excepte desplegament/menú real d'entorn.
- **Verificat:** HEAD final PR #133 amb check UC-009 i suites SIF en SUCCESS; transport TEST/PROD del PR #184 també verificat. El HEAD #213 queda pendent del seu CI.
- **Pendent:** prova preproducció real, certificat/configuració, rols i menú desplegats, enviament AEAT de proves acreditat.

## 14. SQ09-11 · Selecció de mode TEST / PROD

### ACTUAL / FINAL

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant CLI as run-aeat-worker.php
participant CFG as sif.php / runtime secrets
participant PF as AeatPreflight
participant W as SerialWorker

O->>CLI: --send-test o --send-production
CLI->>CFG: carregar SIF_ENV + SIF_AEAT_MODE + endpoint
alt cap objectiu o tots dos
 CLI-->>O: bloqueig abans de xarxa
else --send-test
 CLI->>CLI: exigir mode=test i env development|test|preproduction
 CLI->>CLI: endpoint = TEST_ENDPOINT
else --send-production
 CLI->>CLI: exigir mode=production i env=production
 CLI->>CLI: endpoint = PRODUCTION_ENDPOINT
end
CLI->>PF: check(config)
CLI->>CLI: MigrationRunner.inspect(DB)
CLI->>CLI: InvoiceTypeCoverageAuditService.audit(DB)
alt preflight no ready o schema incomplet o F3 fora d'abast
 PF-->>CLI: NO-GO / SIF_SCHEMA_NOT_READY / F3_OUT_OF_DECLARED_SCOPE
 CLI-->>O: bloqueig abans de SerialWorker/xarxa
else ready
 CLI->>W: crear worker amb submissionEnvironment=preproduction|production
end
```

## 15. SQ09-12 · Release gate productiu

### ACTUAL / FINAL

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant CLI as run-aeat-worker.php
participant G as AeatReleaseGate
participant T as SoapTransport
participant AEAT as AEAT PROD

O->>CLI: --send-production
CLI->>G: fromConfig(aeat, production)
CLI->>G: assertProductionAllowed(PRODUCTION_ENDPOINT)
alt gate tancat
 G--xCLI: RuntimeException
 CLI-->>O: no envia
else gate obert
 CLI->>T: construir transport PROD + gate
 T->>G: assertProductionAllowed(PRODUCTION_ENDPOINT)
 CLI->>T: send(payload)
 T->>G: assertProductionAllowed(PRODUCTION_ENDPOINT)
 alt gate revocat abans del send
  G--xT: bloqueig
 else gate encara obert
  T->>AEAT: SOAP/mTLS
 end
end
```

La revalidació al moment de `send()` impedeix que una instància de transport creada abans d'una revocació continuï enviant.

## 16. SQ09-13 · Persistir l'entorn real de l'intent

### ACTUAL corregit al PR #213 / FINAL

```mermaid
sequenceDiagram
autonumber
participant CLI as run-aeat-worker.php
participant W as SerialWorker
participant R as AeatSubmissionAttemptRepository
participant DB as BD SIF

CLI->>CLI: derivar submissionEnvironment: TEST=preproduction, PROD=production
CLI->>W: submissionEnvironment
W->>R: new AeatSubmissionAttemptRepository(submissionEnvironment)
R->>R: validar preproduction|production
W->>R: begin(queue,payload)
R->>DB: INSERT aeat_submission_attempt.ENVIRONMENT = submissionEnvironment
```

**Invariant:** un enviament productiu no pot quedar auditat com a `preproduction`. La prova `testWorkerPersistsConfiguredAeatTargetEnvironmentOnSubmissionAttempt` cobreix específicament `production`.

## 17. SQ09-13b · Ancorar release productiva abans de xarxa

```mermaid
sequenceDiagram
autonumber
participant CLI as run-aeat-worker.php
participant G as AeatReleaseGate
participant W as SerialWorker
participant A as AeatSubmissionAttemptRepository
participant DB as BD SIF
participant T as SoapTransport

CLI->>G: releaseId() [només PROD]
CLI->>W: submissionEnvironment + submissionReleaseId
W->>A: construir repository(environment, releaseId)
A->>DB: INSERT STARTED + ENVIRONMENT + RELEASE_ID
DB-->>A: commit
W->>T: després del ledger persistent
T->>G: revalidar gate abans de send()
```

En TEST `RELEASE_ID` és `NULL`. En PROD no es pot crear l'intent sense un release id amb format vàlid.

## 18. Matriu addicional post-runtime

| Seqüència | Implementació | Verificació |
| --- | --- | --- |
| SQ09-11 | `run-aeat-worker.php`, `AeatPreflight`, `MigrationRunner`, `InvoiceTypeCoverageAuditService` | `AeatWorkerPreflightScriptTest`, `AeatPreflightTest`; HEAD #213 no executat per GAP09-36 |
| SQ09-12 | `AeatReleaseGate`, `SoapTransport` | `AeatReleaseGateTest` incorporat al runner UC-009; HEAD #213 pendent |
| SQ09-13 | `run-aeat-worker.php`, `SerialWorker`, `AeatSubmissionAttemptRepository` | TEST=`preproduction` + PROD=`production`; HEAD #213 pendent |
