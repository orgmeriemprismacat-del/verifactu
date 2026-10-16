# UC-003 — UML contrastats ACTUAL(main), DESENVOLUPAT i FINAL

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-003.** Recepció de notificació, execució del worker i resultat econòmic són etapes diferents. Un callback rebut no acredita una factura ni una projecció acadèmica completades.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Convenció:** **ACTUAL Git=main** no és producció. El nom ACTUAL dels diagrames es refereix exclusivament a l'estat executable auditat del repositori `eda2f15f`. **DESENVOLUPAT** són propostes de PR #211 i #267 encara no integrades. **FINAL** és contracte d'acceptació, no implementació confirmada. Font de cada relació: `RedsysCallbackService` L30–92, `QueueRepository` L50–170, `Worker` L21–101, `Dispatcher` L27–45, `process-redsys-callback-queue.php` L104–161.

## UC / actors i superfícies

```mermaid
flowchart LR
    Alumne[Alumne] --> Checkout[Checkout CURS / PACK / GRUP / REGAL / USOC]
    Checkout --> Intent[UC-063: intenció signada / DS_ORDER]
    Redsys[Redsys] --> Callback[UC-003: POST callback SIF]
    Callback --> Queue[UC-003: validació i cua]
    Operator[Operador autoritzat] --> Ops[UC-052: operació i incidències]
    Ops --> Worker[Worker CLI]
    Queue --> Worker
    Worker --> Invoice[UC-001/004: factura o reutilització]
    Worker --> Payment[UC-002: cobrament]
    Worker --> Incident[UC-051/081: anomalia]
    Checkout --> Return[Retorn navegador OK/KO — informatiu]
```

## CLS — classes ACTUAL Git/main

```mermaid
classDiagram
    class RedsysSignatureValidator {
      +decodeAndVerify(request, context) array
    }
    class RedsysCallbackService {
      +receiveCallback(db, payload, signatureValid) array
      +receiveAuthorizedCallback(db, signedData) array
      -validatePayload(payload) array
      -assertMatchesIntent(intent, payload) void
    }
    class RedsysPaymentIntentRepository
    class RedsysNotificationRepository {
      +recordReceived(...) array
    }
    class RedsysCallbackQueueRepository {
      +enqueue(db, notificationId, uuidIntent) array
      +claimNext(db, workerId, now) array
      +markProcessed(db, id, result, now) void
      +markRetry(db, id, availableAt, error) void
      +markIncident(db, id, error) void
      +recoverStaleLocks(db, now) int
    }
    class RedsysCallbackWorker {
      +runOne(db, workerId, now) array
      -moveToIncident(db, job, exception, safeMessage) array
    }
    class RedsysCallbackDispatcher {
      +process(db, job) array
    }
    class RedsysJobProcessor
    RedsysCallbackService --> RedsysPaymentIntentRepository
    RedsysCallbackService --> RedsysNotificationRepository
    RedsysCallbackService --> RedsysCallbackQueueRepository
    RedsysCallbackWorker --> RedsysCallbackQueueRepository
    RedsysCallbackWorker --> RedsysJobProcessor
    RedsysCallbackDispatcher ..|> RedsysJobProcessor
```

**Problemes demostrats al model ACTUAL Git:** `markProcessed/Retry/Incident` no duen `workerId` ni `attempts` a les signatures; `runOne` no exigeix completitud de factura/pagament. No representar aquestes garanties com a realitzades a main.

## CLS — DESENVOLUPAT i FINAL (objectiu a conciliar)

```mermaid
classDiagram
    class RedsysCallbackWorkerFINAL {
      +runOne(db, workerId, now) array
      +runOneForDsOrder(db, dsOrder, workerId, now) array
      -assertCompletedResult(result) void
      -moveToIncidentAfterOwnershipCheck(job) array
    }
    class RedsysCallbackQueueRepositoryFINAL {
      +claimNext(db, workerId, now) array
      +claimByDsOrder(db, dsOrder, workerId, now) array
      +markProcessed(db, id, result, now, workerId, attempts) void
      +markRetry(db, id, availableAt, error, workerId, attempts) void
      +markIncident(db, id, error, workerId, attempts) void
    }
    class RedsysCoveredInvoicePaymentServiceFINAL {
      +registerIfCovered(db, dsOrder, snapshot, invoicePayload) array
    }
    class InvoiceOriginGuardFINAL {
      +lockSourceOrigin(sourceType, sourceId) void
    }
    RedsysCallbackWorkerFINAL --> RedsysCallbackQueueRepositoryFINAL
    RedsysCallbackWorkerFINAL --> RedsysCoveredInvoicePaymentServiceFINAL : via handler/dispatcher
    RedsysCoveredInvoicePaymentServiceFINAL --> InvoiceOriginGuardFINAL : factura UC-004 existent
```

**Advertiment:** `RedsysCoveredInvoicePaymentService` és classe existent a #211, no a `main`; `InvoiceOriginGuardFINAL` és rol conceptual del mutex `invoice_origin_guard`, no classe PHP identificada amb aquest nom. Abans de validar el diagrama FINAL cal alinear les signatures reals després del port selectiu #211+#267.

## SEQ-CB — callback ACTUAL Git/main (pàgina `/api/redsys/callback.php`)

```mermaid
sequenceDiagram
  participant R as Redsys
  participant H as callback.php
  participant V as SignatureValidator
  participant C as CallbackService
  participant I as PaymentIntentRepository
  participant N as NotificationRepository
  participant Q as QueueRepository
  R->>H: POST Ds_MerchantParameters + Ds_Signature
  H->>V: decodeAndVerify(POST)
  alt signatura errònia
    V--xH: error
    H-->>R: error validació
  else signatura correcta
    V-->>H: payload normalitzat
    H->>C: receiveCallback(db,payload,true)
    C->>I: findByDsOrder(dsOrder, forUpdate=true)
    C->>C: assertMatchesIntent(amount, currency, terminal)
    C->>N: recordReceived(...)
    alt resposta autoritzada
      C->>Q: enqueue(notificationId, uuidIntent)
      Q-->>C: UUID_JOB
    else denegada
      Note over C,Q: No job fiscal validat
    end
    C-->>H: ok/duplicate/status/queue_status
    H-->>R: resposta recepció
  end
```

## SEQ-WK — worker ACTUAL Git/main (risc P0)

```mermaid
sequenceDiagram
  participant Cron as CLI worker
  participant W as CallbackWorker
  participant Q as QueueRepository
  participant D as Dispatcher
  participant S as Handler segons SOURCE_TYPE
  participant I as IncidentRepository
  Cron->>W: runOne(db,workerId,now)
  W->>Q: recoverStaleLocks()
  W->>Q: claimNext() FOR UPDATE
  Q-->>W: job+LOCKED_BY+ATTEMPTS
  W->>D: process(db,job)
  D->>S: issueFromIntentSnapshot(db, dsOrder, SNAPSHOT_JSON)
  S-->>D: result
  D-->>W: result
  alt cap error llançat
    Note over W,Q: GAP: no assertCompletedResult
    W->>Q: markProcessed(id,result,now)
    Note over Q: GAP: UPDATE només ID+STATUS
  else error retryable
    W->>Q: markRetry(id,...)
  else conflicte funcional/max intents
    W->>Q: markIncident(id,...)
    W->>I: openDetailed(...)
  end
```

## SEQ-WK — FINAL, reclamació robusta

```mermaid
sequenceDiagram
  participant W as Worker
  participant Q as Queue
  participant H as Handler
  participant S as Payment/Invoice SIF
  W->>Q: claimNext / claimByDsOrder(workerId)
  Q-->>W: job (LOCKED_BY, ATTEMPTS)
  W->>H: issueFromIntentSnapshot(snapshot congelat)
  H->>S: emetre/reutilitzar factura i registrar CHARGE
  S-->>H: ok + UUID_FACTURA + UUID_PAYMENT
  H-->>W: resultat
  W->>W: assertCompletedResult()
  alt resultat complet i claim vigent
    W->>Q: markProcessed(...,workerId,attempts)
    Q-->>W: transició 1 fila
  else claim caducat o reassumit
    Q--xW: StaleRedsysJobClaimException
    Note over W,Q: No modificar ni incidentar feina del nou worker
  else resultat incomplet
    W->>Q: markIncident(...,workerId,attempts)
    Note over W,Q: No PROCESSED sense 2 UUID
  end
```

## ACT-CHK — superfície checkout i retorn navegador (ORIGINAL vs FINAL)

```mermaid
flowchart TD
  A[Obrir pàgina pagament] --> B{ACTUAL del desplegament?}
  B -->|Original llegat| C[Formulari TPV + MerchantURL llegat]
  B -->|Final amb cutover confirmat| D[Validar URL, host, entorn, consentiments i cobrament pendent]
  D --> E[UC-063: intenció SIF amb snapshot d'import i dades fiscals]
  E --> F[Formulari TPV amb DS_ORDER intenció]
  C --> G[Redsys]
  F --> G
  G --> H[Retorn navegador OK/KO]
  H --> I[Consulta estat SIF, sense mutació econòmica]
  G --> J[Callback servidor signat]
  J --> K[Cua UC-003]
```

## ACT-CB / ACT-WK — activitats reals i esperades

```mermaid
flowchart TD
  A[POST callback] --> B{Signatura i intenció vàlides?}
  B -->|No| X[Rebutjar sense efectes fiscals]
  B -->|Sí| C{Codi Redsys autoritzat?}
  C -->|No| Y[Guardar resposta ERROR, sense job]
  C -->|Sí| D[Deduplicar notificació i encuar]
  D --> E[Worker reclama job]
  E --> F[Dispatch SOURCE_TYPE i snapshot]
  F --> G{Resultat complet i claim propi?}
  G -->|Sí| H[PROCESSED i traça UUIDs]
  G -->|Error transitori| I[RETRY amb backoff]
  G -->|Error funcional| J[INCIDENT]
  G -->|Claim perdut| K[No fer cap transició]
```

## EST — estats de cua

```mermaid
stateDiagram-v2
  [*] --> QUEUED: callback validat
  QUEUED --> PROCESSING: claim
  RETRY --> PROCESSING: claim
  PROCESSING --> PROCESSED: resultat complet + propietari vigent [FINAL]
  PROCESSING --> RETRY: error transitori / lock caducat
  PROCESSING --> INCIDENT: error funcional o esgotament
  PROCESSED --> [*]
  INCIDENT --> [*]: resolució operativa fora del flux normal
```

**Criteri de validació:** diagrames ACTUAL Git s'ancoren al codi de main i SHA inventariats. Els FINAL es donaran per **VERIFICATS** només quan hi hagi commit/PR integrada, proves i comprovació de signatures, BD i superfície real. Aquests diagrames no acrediten la producció.
