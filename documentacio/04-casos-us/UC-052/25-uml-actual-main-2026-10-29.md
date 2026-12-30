# UC-052 — UML vigent contrastat amb main (29/10/2026)

**Tall auditat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Ús:** models de codi ACTUAL, no de servei instal·lat ni de futures capacitats. Contracte i matriu: [auditoria documental 24](24-auditoria-documental-main-2026-10-29.md).

## Cobertura sense duplicacions

La [UC-052/README.md](README.md) ja conté en Mermaid **classes**, **seqüència** i **activitat** actuals del flux de Redsys. Aquests tres diagrames són fonts compartides de la mateixa UC i no es dupliquen. Per a l'entrada anòmala veure [UC-051](../UC-051/README.md), el worker asíncron [UC-003](../UC-003/README.md), les incidències [UC-008](../UC-008/README.md) i la cua **fiscal diferent** [UC-054](../UC-054/README.md).

A continuació s'afegeixen les vistes que faltaven: **casos d'ús**, **estats de job** i **dades/ER**. No es crea diagrama de desplegament propi: el context WEB→PAY, cron, entorns i permisos és compartit a [AGENTS](../../../AGENTS.md), [sif/config/ENVIRONMENTS.md](../../../sif/config/ENVIRONMENTS.md) i el [manifest PAY](../../../sif/config/pay-domain-deployment.json). Les capacitats de replay manual no estan aprovades.

## 1. Casos d'ús i actors — ACTUAL

```mermaid
flowchart LR
  R["Redsys"] --> IN["UC-003: ingestió i autenticació callback"]
  IN -->|Notificació VALIDATED| Q(("UC-052: operar cua Redsys"))
  IN -->|Anomalia, ERROR o REVIEW| AN["UC-051: quarantena/revisió, sense job nou"]
  W["Cron / worker SIF"] --> Q
  O["Operador tècnic autoritzat"] --> HEALTH["Consultar health, inspect i preflight (CLI privada)"]
  Q --> CLAIM["Reclamar job sota lock i fencing"]
  Q --> RETRY["Gestionar retry / recuperar claim caducat"]
  Q --> INCIDENT["Crear incident i journal atòmics"]
  Q --> HANDLER["UC-003: executar handler SIF"]
  INCIDENT --> PANEL["UC-008: consultar/gestionar incidència"]
  HANDLER --> FISC["Facturació/cobrament i UCs de variant"]
  HANDLER --> POST["Projecció i outbox independents"]
  HEALTH -.-> Q
  FUT["Replay manual d'INCIDENT: no autoritzat (#1139)"] -.-> INCIDENT
```

**Frontera i propietat:** UC-003 proporciona el nucli d'ingrés signat i processament asíncron; UC-051 és la via específica de tractament de callbacks anòmals. El diagrama anterior etiquetava erròniament tota l'entrada nominal com a UC-051; això es corregeix aquí. `UC-052` només opera jobs de notificacions validables. La validació bancària no prové de la pantalla humana ni del retorn del navegador. El panell d'incidències **no** reencua automàticament; `FUT` és una nota de contracte **NO IMPLEMENTAT/NO APROVAT**, no un camí executable. `UC-054` és cua AEAT i no apareix com a subcas de Redsys.

## 2. Diagrama d'estats del job — ACTUAL

```mermaid
stateDiagram-v2
  [*] --> QUEUED: enqueue d'una notificació VALIDATED
  QUEUED --> PROCESSING: claim amb FOR UPDATE i ATTEMPTS + 1
  RETRY --> PROCESSING: AVAILABLE_AT vençut i claim vigent
  PROCESSING --> PROCESSED: ok, UUIDs i terminal compatibles, CAS propietari
  PROCESSING --> RETRY: fallada tècnica recuperable i CAS
  PROCESSING --> RETRY: reaper amb lock DS_ORDER, claim abandonat
  PROCESSING --> INCIDENT: 409/422 o intents exhaurits i journal atòmic
  PROCESSED --> [*]
  INCIDENT --> [*]
```

**Invariants contrastats:** `RedsysCallbackQueueRepository::assertClaimOwned` i `markProcessed/markRetry/markIncident` comproven `STATUS='PROCESSING'`, `LOCKED_BY` i `ATTEMPTS`; el worker usa lock d'ordre i `RedsysSignedCallbackEvidenceRepository::assertWorkerMaySettle` abans d'efectes. `PROCESSED` preserva `RESULT_JSON`/UUID i no assegura PDF, AEAT o WEB. `INCIDENT` és terminal **per aquesta eina**: no hi ha transició de reenqueue manual aprovada.

**No confondre estats:** `ERROR` i `REVIEW` són resultats de la notificació/custòdia/intent (altres components), **no** estats del job del diagrama. Un rebut signat contradit o un intent revocat no ha d'entrar al camí de liquidació.

## 3. Diagrama de dades / ER — ACTUAL

```mermaid
erDiagram
  REDSYS_PAYMENT_INTENT {
    string UUID_INTENT PK
    string DS_ORDER UK
    string SOURCE_TYPE
    string SOURCE_ID
    decimal EXPECTED_AMOUNT
    string CURRENCY
    string TERMINAL
    json SNAPSHOT_JSON
    string STATUS
  }
  REDSYS_NOTIFICATIONS {
    bigint ID PK
    string DS_ORDER UK
  }
  REDSYS_SIGNED_CALLBACK_EVIDENCE {
    bigint ID PK
    string DS_ORDER
    string PAYLOAD_HASH
    json SIGNED_PAYLOAD_JSON
    string STATUS
  }
  REDSYS_PAYMENT_INTENT_REVOCATION {
    string UUID_INTENT PK, FK
    string DS_ORDER UK
    string REASON_CODE
    datetime REVOKED_AT
  }
  REDSYS_CALLBACK_QUEUE {
    bigint ID PK
    string UUID_JOB UK
    bigint NOTIFICATION_ID FK
    string UUID_INTENT FK
    string STATUS
    int ATTEMPTS
    datetime AVAILABLE_AT
    datetime LOCKED_AT
    string LOCKED_BY
    json RESULT_JSON
    string UUID_FACTURA
    string UUID_PAYMENT
  }
  ERRORS_VERIFACTU {
    string UUID_INCIDENT UK
    string RESOURCE_TYPE
    string RESOURCE_ID
    string IDEMPOTENCY_KEY UK
  }
  REDSYS_NOTIFICATIONS ||--o| REDSYS_CALLBACK_QUEUE : "FK NOTIFICATION_ID, UNIQUE"
  REDSYS_PAYMENT_INTENT ||--o| REDSYS_CALLBACK_QUEUE : "FK UUID_INTENT"
  REDSYS_PAYMENT_INTENT ||--o| REDSYS_PAYMENT_INTENT_REVOCATION : "FK UUID_INTENT"
```

**Límits de l'ER:** les línies dibuixades representen FK físiques declarades per les migracions. El vincle de `REDSYS_SIGNED_CALLBACK_EVIDENCE` a l'ordre és una **correspondència lògica** per `DS_ORDER` i hash (no es dibuixa com a FK). `ERRORS_VERIFACTU` es correlaciona per identificadors de recurs/journal, sense suposar una FK al job. `UUID_FACTURA` i `UUID_PAYMENT` són referències de resultat, no declaració aquí de FK físiques a `factura` i `payment_transaction`. L'índex únic de custòdia és **compost** `(DS_ORDER,PAYLOAD_HASH)`. `REDSYS_NOTIFICATIONS.DS_ORDER` està declarat únic al DDL del nucli SIF.

**Fonts SQL verificades a main:** [intent](../../../sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql), [cua](../../../sif/database/migrations/2026_06_19_000003_create_redsys_callback_queue.sql), [notificacions](../../../sif/database/migrations/2026_06_19_000004_harden_redsys_notifications.sql), [custòdia](../../../sif/database/migrations/2026_10_14_000001_add_redsys_signed_callback_evidence.sql), [revocació](../../../sif/database/migrations/2026_10_12_000010_add_redsys_intent_revocation.sql) i [incidències](../../../sif/database/migrations/2026_09_29_000010_add_incident_lifecycle.sql). La presència de DDL en Git **no prova** aplicació real a `sif_dev` o a cap hosting.

## 4. UML històric incompatible

No utilitzar com a estat ACTUAL [`documentacio-pendent-validacio/07-uml-integrat/uc-052-operar-cua-redsys.md`](../../../documentacio-pendent-validacio/07-uml-integrat/uc-052-operar-cua-redsys.md) quan indica:
- que `markProcessed/markRetry/markIncident` només comproven `STATUS='PROCESSING'` sense `LOCKED_BY` ni generació;
- que l'obertura d'`INCIDENT` no està vinculada atòmicament al journal;
- que el treball de fencing, pre-effect guard o release terminal encara és un defecte de codi pendent.

Aquests punts estan **SUPERATS** al codi de [QueueRepository](../../../sif/src/Repository/RedsysCallbackQueueRepository.php) i [Worker](../../../sif/src/Service/RedsysCallbackWorker.php) de main, amb PR [#994](https://github.com/orgmeriemprismacat-del/verifactu/pull/994) i [#1043](https://github.com/orgmeriemprismacat-del/verifactu/pull/1043). L'històric conserva valor com a evidència d'una incidència corregida; no s'elimina ni es modifica.

## 5. Control de manteniment

Aquestes vistes es revisaran si canvien signatures del repositori, estats, esquema, contractes d'errors, transaccions, reaper o política de recuperació. L'eventual replay manual requereix decisió formal [#1139](https://github.com/orgmeriemprismacat-del/verifactu/issues/1139) **abans** d'afegir arcs nous a l'estat `INCIDENT`; no crear diagrames futurs com a implementació existent. La nova versió quedarà només en PR documental fins a integració explícita.
