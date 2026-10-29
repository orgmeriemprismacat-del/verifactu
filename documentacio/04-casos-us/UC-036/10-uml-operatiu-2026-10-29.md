# UC-036 — UML operatiu del circuit documental (candidat 29/10/2026)

**Base:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Vigència:** CANDIDAT de PR documental, pendent de promoció a main. Els diagrames representen **codi detectat** i els límits identificats, no una execució al hosting. La fitxa històrica a `documentacio-pendent-validacio/07-uml-integrat/uc-036-generar-consultar-documents.md` és OBSOLETA en l'afirmació de no existència del worker/endpoint i en l'oferta de XML/PNG al destinatari.

## 1. Casos d'ús i límit de responsabilitats (Mermaid)

```mermaid
flowchart LR
  Fiscal["UC-001 / UC-005: emissió o rectificativa"] --> UC36Gen["UC-036: generar PDF amb QR des del snapshot"]
  Worker["Worker documental CLI"] --> UC36Gen
  UC36Gen --> Store["Custodiar i verificar bytes"]
  UI["Operador INTRANET autoritzat"] --> UC7["UC-007: consultar factura i metadades"]
  UC7 --> UC36Get["UC-036: sol·licitar descàrrega PDF"]
  UC36Get --> UC80["UC-080: HMAC, scope FULL i auditoria"]
  UC80 --> Store
  UC36Get -. "no emet" .-> Fiscal
  UC36Get -. "no remet registres" .-> AEAT["UC-054 / UC-077: AEAT"]
```

No assignar a l'usuari la capacitat d'activar el job ni la capacitat de recuperar XML/PNG. El dret d'accés a bytes es valida al servidor, no al botó UI.

## 2. Activitat de generació, recuperació i descàrrega

```mermaid
flowchart TD
  A["Factura immutable i job PDF idempotent"] --> B["CLI valida root privat abans de SQL"]
  B --> C["Claim transaccional de document_job"]
  C --> D{"Job PDF reclamat?"}
  D -- "No" --> Idle["IDLE"]
  D -- "Sí" --> F["Carrega snapshot fiscal congelat"]
  F --> G{"Bytes publicats ja existeixen?"}
  G -- "Sí" --> H["Reutilitza bytes originals; verifica SHA i PDF"]
  G -- "No" --> I["Render PDF amb QR i publica immutablament"]
  H --> K{"Lease/intent encara vigent?"}
  I --> K
  K -- "No" --> R["Conflicte: no sobreescriure; retry/incidència"]
  K -- "Sí" --> L["Transacció SQL: factura_documents READY + job COMPLETED"]
  L --> M["UC-007 mostra metadades"]
  M --> N{"PDF i READY/ARCHIVED + ID canònic?"}
  N -- "No" --> Z["No disponible"]
  N -- "Sí" --> O["Proxy INTRANET -> POST HMAC PAY"]
  O --> P{"HMAC, replay i scope FULL vàlids?"}
  P -- "No" --> Deny["Error sense bytes i no-store"]
  P -- "Sí" --> Q["Comprova path privat, mida, hash, signatures PDF"]
  Q --> S{"Integritat i estat validats?"}
  S -- "No" --> Deny
  S -- "Sí" --> T["Registra auditoria durable"]
  T --> U{"Audit INSERT confirmat?"}
  U -- "No" --> Deny
  U -- "Sí" --> V["HTTP 200 application/pdf no-store"]
```

**Notes d'execució:** la publicació de fitxer i el commit de SQL no són atòmics entre si; el processador recupera el PDF ja publicat després d'una interrupció. En cas d'error de render, el job entra en camí de retry/error segons intents; la factura queda intacta. El fitxer `sif/scripts/run-document-worker.php` només processa PDF. El `SIF_UC080_DOCUMENT_ENABLED` ha d'estar activat al canal real per accedir al proxy, però aquesta activació no s'ha verificat.

## 3. Seqüència productor i consumidor

```mermaid
sequenceDiagram
    autonumber
    participant Issuer as Emissor SIF
    participant DB as MySQL SIF
    participant Worker as FiscalDocumentJobProcessor
    participant FS as PrivateDocumentWriter/Store
    participant UI as INTRANET UC-007
    participant API as PAY documents/download.php
    participant Auth as HMAC + scope FULL
    participant Audit as fiscal_document_access

    Issuer->>DB: Enqueue idempotent PDF (UUID_FACTURA, versió)
    Worker->>DB: Reclama job PDF amb lease
    DB-->>Worker: Snapshot fiscal congelat + job
    alt Fitxer privat ja publicat
        Worker->>FS: Llegeix i verifica bytes originals
    else Sense fitxer privat
        Worker->>Worker: Genera PDF + QR des del snapshot
        Worker->>FS: Publica bytes verificats immutablement
    end
    Worker->>DB: Valida lease; registra factura_documents READY; completa job
    DB-->>Worker: Commit / conflicte o retry
    UI->>DB: Consulta metadades via servei UC-007
    DB-->>UI: ID, TIPUS, ESTAT
    UI->>API: Via proxy INTRANET, POST signat document_id
    API->>Auth: Valida HMAC/replay; resol scope
    alt Credencials/scope denegats
        Auth-->>API: Denegació
        API-->>UI: Error sense bytes, no-store
    else Credencials vàlids
        API->>DB: Llegeix document, factura i relacions
        API->>FS: Verifica path, mida, SHA256 i PDF
        alt Document no vàlid/no READY/no íntegre
            API->>Audit: Registra DENIED/FAILED si hi ha document resolt
            API-->>UI: Error sense bytes
        else READY/ARCHIVED + PDF íntegre
            API->>Audit: Registra ALLOWED i exigeix commit
            Audit-->>API: Persistència confirmada
            API-->>UI: PDF original HTTP no-store
        end
    end
```

**Precondició de modalitat no acreditada en tots els productors:** el builder QR retorna actualment una llegenda VERI*FACTU fixa. El gràfic mostra el circuit intern verificat però **no prova** que el SIF impedeixi encolar un PDF d'una modalitat incompatible. Abans de certificar el PDF, cal verificar el gating de l'emissor/worker i la configuració real (registre [15](15-riscos-gates-i-tancament-2026-10-29.md)).

El diagrama de seqüència del dossier [08](08-revalidacio-recorrut-canonico-regressio-legacy-2026-10-20.md) es conserva com a antecedent verificat el 20/10. Aquest el reordena segons el codi del tall i el guard PDF/QR posterior. No representa remissió AEAT com a pas de descàrrega.

## 4. Estats de document_job i document fiscal

```mermaid
stateDiagram-v2
    [*] --> PENDING: enqueue / idempotència
    PENDING --> PROCESSING: claim i lease
    RETRY --> PROCESSING: nou claim després de NEXT_ATTEMPT_AT
    PROCESSING --> COMPLETED: bytes verificats + commit SQL
    PROCESSING --> RETRY: error recuperable i reprogramació
    PROCESSING --> ERROR: intents exhaurits o error terminal
    PROCESSING --> COMPLETED: recuperació dels bytes ja publicats i confirmació
    ERROR --> [*]: incidència/operació separada
    COMPLETED --> [*]
```

```mermaid
stateDiagram-v2
    [*] --> CREATED: metadata no publicada / llegat
    [*] --> READY: productor publica i commit
    READY --> ARCHIVED: arxivament per un altre flux
    READY --> READY: descàrrega no altera estat
    ARCHIVED --> ARCHIVED: descàrrega no altera estat
```

**Precisió important:** `ARCHIVED` és estat acceptat per a la lectura i per les metadades; **no s'afirma que la UC-036 implementi la transició `READY → ARCHIVED`**. El diagrama la mostra com a possible acció externa, no com a fet provat d'aquest worker. No inferir la transició `CREATED → READY` automàtica en aquest camí: el worker insereix `READY` després de custodiar.

## 5. Components i dependències

```mermaid
classDiagram
  class DocumentJobRepository {
    +ensurePending()
    +claimNext()
    +complete()
    +fail()
  }
  class FiscalDocumentJobProcessor {
    +processNext()
  }
  class InvoiceDocumentSnapshotRepository {
    +loadFrozen()
  }
  class VerifactuFiscalPdfRenderer {
    +render()
  }
  class PrivateDocumentWriter {
    +writeVerified()
    +readVerifiedIfExists()
  }
  class DocumentRepository {
    +registerDocument()
  }
  class InvoiceDocumentAccessService {
    +download()
  }
  class PrivateDocumentStore {
    +readVerified()
  }
  class FiscalDocumentAccessRepository {
    +append()
  }
  FiscalDocumentJobProcessor --> DocumentJobRepository
  FiscalDocumentJobProcessor --> InvoiceDocumentSnapshotRepository
  FiscalDocumentJobProcessor --> VerifactuFiscalPdfRenderer
  FiscalDocumentJobProcessor --> PrivateDocumentWriter
  FiscalDocumentJobProcessor --> DocumentRepository
  InvoiceDocumentAccessService --> PrivateDocumentStore
  InvoiceDocumentAccessService --> FiscalDocumentAccessRepository
```

Els controladors HTTP, authenticador intern i policy FULL són adaptadors al consumidor. El motor PDF i el generador QR s'injecten al renderitzador. No duplicar l'arquitectura general WEB/PAY/INTRANET: [separació compartida](../../01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md).

## 6. Model de dades i relacions persistents

```mermaid
erDiagram
    factura ||--o{ document_job : "UUID_FACTURA"
    factura ||--o{ factura_documents : "UUID_FACTURA"
    factura ||--o{ fiscal_document_access : "UUID_FACTURA"
    factura_documents o|--o{ fiscal_document_access : "FACTURA_DOCUMENT_ID"
    factura_documents o|--o{ document_job : "FACTURA_DOCUMENT_ID"

    factura {
      char36 UUID_FACTURA PK
    }
    document_job {
      bigint ID PK
      char36 UUID_JOB UK
      char36 UUID_FACTURA FK
      varchar DOCUMENT_TYPE
      varchar IDEMPOTENCY_KEY UK
      varchar GENERATOR_VERSION
      varchar STATUS
      int ATTEMPTS
      int MAX_ATTEMPTS
      bigint FACTURA_DOCUMENT_ID FK
      varchar STORAGE_KEY
      char64 OUTPUT_HASH
    }
    factura_documents {
      bigint ID PK
      char36 UUID_FACTURA FK
      varchar TIPUS
      varchar PATH_FITXER
      char64 HASH_FITXER
      varchar ESTAT
    }
    fiscal_document_access {
      bigint ID PK
      char36 UUID_ACCESS UK
      bigint FACTURA_DOCUMENT_ID FK
      char36 UUID_FACTURA FK
      varchar ACTION
      varchar RESULT
      varchar ACTOR_ROLE
      varchar REQUEST_ID
      varchar CORRELATION_ID
      varchar REASON_CODE
    }
```

**Fonts DDL:** `sif/database/migrations/2026_06_02_000001_create_sif_core.sql` i `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql`. Diagrama resumit: camps secundaris i migracions posteriors no representats. `document_job.FACTURA_DOCUMENT_ID` i `fiscal_document_access.FACTURA_DOCUMENT_ID` són enllaços opcionals. Els bytes físics són privats, fora de la base de dades.

## 7. Desplegament: compartir, no duplicar

No s'afegeix un diagrama de desplegament exclusiu d'UC-036: la topologia i separació d'entorns ja es descriuen a `sif/config/ENVIRONMENTS.md` i `documentacio/01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md`. Particularitat UC-036: el worker requereix PHP CLI i root privat fora de `public/`; cron/launcher i binaris PDF/QR efectius al hosting **NO VERIFICATS**. Un workflow CI versionat tampoc n'acredita desplegament.

**Dependències:** UC-001/005 emissió; UC-007 consulta de factures; UC-055 incidents/retry; UC-078 renderer/custòdia; UC-080 ACL/auditoria; UC-049 enviaments; UC-054/077 XML/registres AEAT no activats per descarregar. Vegeu [traçabilitat i estat](09-auditoria-especificacio-i-tracabilitat-2026-10-29.md).

**Criteri de revisió abans de merge:** contrastar diagrames amb el SHA actual de `main`, especialment les transicions de la cua; revalidar que no s'han afegit executables o canvis d'ACL per altres PR. Els gràfics estan versionats com a Mermaid, mantenibles i navegables a GitHub.
