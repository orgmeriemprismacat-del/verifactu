# UC-009 — UML ACTUAL (main) / FINAL (objectiu)

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-009.** La remissió consumeix registres congelats i conserva intents. SENT local, resposta rebuda i acceptació AEAT s'han de documentar separadament; les proves d'un tall anterior no qualifiquen el tall local.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Tall de fonts:** `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`; contrast de la PR #213 HEAD `9a583db69eeaddf02b343050e1c833fdc752df71`. `ACTUAL` vol dir **codi de main**, no desplegat en producció. `FINAL` és un objectiu pendent d'integració/prova. Els diagrames no tenen l'estat de validació E2E.

## 1. Casos d'ús i superfícies

```mermaid
flowchart LR
  W["Procés automàtic SIF"] --> E["UC-009 Remetre registre a AEAT"]
  OP["Operador READ"] --> Q["Resum / filtre / llista / detall"]
  OP --> P["Preflight diagnòstic"]
  REC["Operador READ + RECONCILE"] --> R["Conciliar REVIEW terminal"]
  REC --> U["Conciliar UNCERTAIN amb evidència"]
  E --> X["SoapTransport → AEAT TEST/PROD"]
  R --> N["Sense segon SOAP"]
  U --> N
```

| Pàgina / acció | Element concret | Codi consultat |
| --- | --- | --- |
| P-AEAT-01 shell | Sessió, READ, token CSRF | `codi-drive/intranet-actual/sif-registres-aeat.php:13-41` |
| P-AEAT-02 resum | `loadSummary()`, `summary` | `js/sif-registres-aeat.js:68-88` i API |
| P-AEAT-03 cua/filtres | `loadQueue()`, `list`, `#sif-aeat-status` | mateix JS:90-109 |
| P-AEAT-04 detall | `loadDetail()`, `detail` | mateix JS:111-176 |
| P-AEAT-05 intents | Estat, botons i últim intent | mateix JS:131-178; `AeatOperationsReadRepository` |
| P-AEAT-06 conciliació | `reconcile()`, `reconcileEvidence()` | mateix JS:179-222 i bridge/API |
| P-AEAT-07 preflight | `showPreflight()` i `preflight` | mateix JS:226-242 i API |
| P-AEAT-08 bridge | POST mateix origen, CSRF mutacions | `ajax/sif/sifAeat.php:57-69` |
| P-AEAT-09 API | HMAC, READ, RECONCILE, accions | `sif/public/api/aeat/operations.php:1-149` |
| P-AEAT-10 emissor | worker CLI, serialització, release gate | `sif/scripts/run-aeat-worker.php:20-101` |
| P-AEAT-11 menú | preflight d'alta del menú (codi de contrast) | `codi-drive/intranet-actual/preflight-sif-registres-aeat-menu.php` |
| P-AEAT-12 PROD | opció CLI protegida per gate | worker i `AeatReleaseGate` |

## 2. Classes ACTUAL (main)

```mermaid
classDiagram
  class SerialWorker {
    +__construct(PDO, AeatTransport, int, int, int)
    +runOnce(bool recoverStale)
  }
  class FiscalQueueProcessor
  class FiscalQueueRepository
  class AeatSubmissionAttemptRepository {
    +begin(PDO, array, array)
    +complete(PDO, string, string, array)
    +fail(PDO, string, string, string)
    +completeUncertainFromEvidence(...)
  }
  class SoapTransport
  class AeatReleaseGate
  class AeatOperationsReadRepository {
    +summary(PDO)
    +listQueue(PDO, status, limit)
    +detail(PDO, id)
  }
  class AeatReviewReconciliationService {
    +reconcile(...)
  }
  class AeatEvidenceReconciliationService {
    +reconcile(...)
  }
  class InternalApiAuthenticator {
    +authenticate(...)
  }
  SerialWorker --> FiscalQueueProcessor
  SerialWorker --> AeatSubmissionAttemptRepository
  FiscalQueueProcessor --> FiscalQueueRepository
  SerialWorker --> SoapTransport
  SoapTransport --> AeatReleaseGate
  AeatReviewReconciliationService --> FiscalQueueRepository
  AeatEvidenceReconciliationService --> AeatSubmissionAttemptRepository
```

Els mètodes del diagrama són els punts d'entrada examinats o descrits en les fonts; `...` denota signatura abreujada, **no** signatura validada.

## 3. Classes FINAL (objectiu #213; NO fusionat)

```mermaid
classDiagram
  class SerialWorker {
    +__construct(PDO, AeatTransport, retries, delays, environment, releaseId)
    +runOnce(bool recoverStale)
  }
  class AeatSubmissionAttemptRepository {
    -environment : string
    -releaseId : string
    +__construct(string, ?string)
    +begin(PDO, array, array)
  }
  class MigrationRunner {
    +inspect(PDO)
  }
  class InvoiceTypeCoverageAuditService {
    +audit(PDO)
  }
  class AeatPreflight {
    +check(array)
  }
  class AeatReleaseGate
  class EvidenceVerifier
  class AeatEvidenceReconciliationService
  class AeatReviewReconciliationService
  SerialWorker --> AeatSubmissionAttemptRepository : context TEST/PROD
  SerialWorker --> AeatReleaseGate
  AeatEvidenceReconciliationService --> EvidenceVerifier
  AeatEvidenceReconciliationService --> AeatSubmissionAttemptRepository
  AeatReviewReconciliationService --> AeatSubmissionAttemptRepository
  MigrationRunner ..> SerialWorker : precondició CLI
  InvoiceTypeCoverageAuditService ..> SerialWorker : precondició CLI
  AeatPreflight ..> SerialWorker : precondició CLI
```

Cal revalidar la signatura exacta al final del port selectiu i substituir `main` com a font de tall.

## 4. Seqüència ACTUAL — remissió CLI

```mermaid
sequenceDiagram
  actor CLI as Operador/cron CLI
  participant CMD as run-aeat-worker.php
  participant PF as AeatPreflight
  participant G as AeatReleaseGate
  participant SW as SerialWorker
  participant P as FiscalQueueProcessor
  participant A as AeatSubmissionAttemptRepository
  participant T as SoapTransport
  participant AEAT as AEAT
  CLI->>CMD: --send-test O --send-production
  CMD->>CMD: valida mode, entorn i endpoint
  opt mode production
    CMD->>G: assertProductionAllowed()
  end
  CMD->>PF: check(config)
  alt preflight no ready
    PF-->>CLI: bloqueig abans de xarxa
  else preflight ready
    CMD->>SW: runOnce(recoverStale)
    SW->>P: processar primer job elegible
    P->>A: begin() (ENVIRONMENT=preproduction a main)
    P->>T: remetre intent
    T->>AEAT: SOAP
    AEAT-->>T: resultat / timeout
    alt resultat terminal amb evidència
      P->>A: complete()
    else resultat remot incert
      P->>A: fail(UNCERTAIN)
      Note over P: REVIEW, sense retry cec
    end
  end
```

**Troballa P0:** `AeatSubmissionAttemptRepository` marca `preproduction` en qualsevol mode al main. El diagrama representa aquesta incoherència, no la legitima.

## 5. Seqüència ACTUAL — consulta i conciliació intranet

```mermaid
sequenceDiagram
  actor O as Operador intern
  participant UI as sif-registres-aeat.js
  participant B as ajax/sif/sifAeat.php
  participant HC as SifInternalAeatClient
  participant API as /api/aeat/operations.php
  participant DB as MySQL SIF
  O->>UI: resum/filtre/detall/preflight
  UI->>B: POST JSON same-origin
  B->>HC: request(actor,roles,payload)
  HC->>API: POST signat HMAC
  API->>API: autentica i exigeix READ
  API->>DB: summary/list/detail o preflight local
  DB-->>API: consulta
  API-->>UI: resposta via bridge
  opt operador prem reconcile / reconcile_evidence
    O->>UI: confirmar operació
    UI->>B: POST + csrf_token
    B->>B: verificar sessió i CSRF
    HC->>API: POST HMAC
    API->>API: READ + RECONCILE
    API->>DB: reconcile transaccional
    Note over API,DB: NO fa un segon SOAP
  end
```

## 6. Activitat ACTUAL / FINAL — preflight i worker

```mermaid
flowchart TD
  A["ACTUAL main: CLI mode + endpoint"] --> B{"AeatPreflight ready?"}
  B -- No --> STOP["Bloqueig"]
  B -- Sí --> C["SerialWorker::runOnce"]
  C --> D["Intent persistent"]
  D --> E["Transport AEAT"]
  E --> F{"Resultat"}
  F -- Terminal --> G["Complete + cua"]
  F -- Incert --> H["UNCERTAIN / REVIEW"]
```

```mermaid
flowchart TD
  A["FINAL: seleccionar TEST o PROD"] --> B{"Mode / entorn / endpoint coherents?"}
  B -- No --> X["FAIL CLOSED"]
  B -- Sí --> C{"PROD?"}
  C -- Sí --> D{"Release gate + release ID vàlids?"}
  D -- No --> X
  C -- No --> E["AeatPreflight"]
  D -- Sí --> E
  E --> F{"Schema/migracions READY?"}
  F -- No --> X
  F -- Sí --> G{"F3 absent i abast fiscal vàlid?"}
  G -- No --> X
  G -- Sí --> H["Persistir attempt amb ENVIRONMENT, RELEASE_ID i EVIDENCE_ID"]
  H --> I["SOAP + evidència privada + àncora resposta"]
  I --> J{"Terminal verificat?"}
  J -- Sí --> K["Consolidar estat i auditoria"]
  J -- No --> L["REVIEW i conciliació sense reenviament cec"]
```

## 7. Estats de cua (model conceptual condicionat a evidència del worker)

```mermaid
stateDiagram-v2
  [*] --> PENDING
  PENDING --> PROCESSING : claim serial + fencing
  RETRY --> PROCESSING : reintent permès
  PROCESSING --> SENT : resposta processada
  PROCESSING --> RETRY : fallada recuperable sense incertesa remota
  PROCESSING --> REVIEW : resultat remot incert
  PROCESSING --> DEAD_LETTER : esgotament/integritat
  REVIEW --> SENT : conciliació terminal acreditada
  REVIEW --> REVIEW : prova insuficient
  DEAD_LETTER --> [*] : revisió humana (no retry cec)
```

`SENT` del job no equival automàticament a `ACCEPTED` del registre AEAT. La persistència terminal exigeix evidència i diferenciació entre `ACCEPTED`, `ACCEPTED_WITH_ERRORS` i `REJECTED`.

## 8. Límits de validació

- ACTUAL = contrast estàtic amb les rutes i SHA recollits a `00-auditoria-reconciliada-2026-10-09.md`. No s'ha observat producció.
- FINAL = composició de GAP09-29…52 de #213; pendent rebase selectiu, inspecció de noms/signatures i proves amb BD.
- No marcar UML com `PROVAT` ni `VERIFICAT` fins que cada missatge/fletxa quedi enllaçat a evidència executable del HEAD integrat.
