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

## 2. Activitat: dos processos independents

```mermaid
flowchart TD
  subgraph Prod["A. Productor: emissió confirmada i worker CLI"]
    A["Factura SIF ja emesa; snapshot fiscal congelat"] --> B["Enqueue idempotent de job PDF"]
    B --> C["Worker PHP CLI valida root privat abans de SQL"]
    C --> D["Claim transaccional: PENDING/RETRY -> PROCESSING"]
    D --> E{"Hi ha un job PDF reclamable?"}
    E -- "No" --> Idle["IDLE, sense canvis"]
    E -- "Sí" --> F["Carrega snapshot congelat i valida hash fiscal"]
    F --> G{"Bytes originals ja publicats?"}
    G -- "Sí" --> H["Llegeix i valida els mateixos bytes"]
    G -- "No" --> I["Render PDF/QR; publica immutablement"]
    H --> J{"Lease/intent encara vàlid?"}
    I --> J
    J -- "Sí" --> K["Transacció: factura_documents READY + job COMPLETED"]
    J -- "No" --> X["Conflicte; no sobreescriure; recuperació o incident"]
    F -. "error" .-> Y["RETRY amb backoff o ERROR terminal"]
    I -. "error" .-> Y
  end
  subgraph Cons["B. Consum independent: consulta i descàrrega sota petició"]
    Q["Operador INTRANET consulta via UC-007 API"] --> R{"PDF READY/ARCHIVED i ID canònic?"}
    R -- "No" --> Unavailable["No disponible a la UI"]
    R -- "Sí" --> S["Navegador POST al proxy INTRANET"]
    S --> T{"Flag, sessió i same-origin vàlids?"}
    T -- "No" --> Deny["Error sense bytes; no-store"]
    T -- "Sí" --> U["Client intern signa HMAC; PAY valida replay i FULL"]
    U --> V{"Autorització, estat i integritat PDF vàlids?"}
    V -- "No" --> Deny
    V -- "Sí" --> W["Persisteix fiscal_document_access ALLOWED"]
    W --> Z{"Auditoria durable?"}
    Z -- "No" --> Deny
    Z -- "Sí" --> Done["Descarrega els bytes originals; HTTP no-store"]
  end
  K -. "Metadades READY persistides, no desencadena cap descàrrega" .-> Q
```

El connector puntejat representa **disponibilitat de dades**; la consulta pot produir-se abans, durant o després del worker. El PDF no es regenera en descarregar-lo. El filesystem i la transacció SQL són dos recursos diferents: si hi ha crash després de publicar bytes i abans de commit, el processador recupera el mateix original verificat. `SIF_UC080_DOCUMENT_ENABLED` controla el proxy INTRANET i la seva activació al hosting no està acreditada.

## 3. Seqüència: productor asíncron i consumidor HTTP separat

```mermaid
sequenceDiagram
    autonumber
    participant Issuer as Emissor SIF
    participant DB as MySQL SIF
    participant Worker as Worker CLI / Processor
    participant FS as Storage privat
    participant UI as Navegador INTRANET
    participant Read as UC-007 consulta via API SIF
    participant Proxy as INTRANET sifDocument.php
    participant Client as SifInternalDocumentClient
    participant API as PAY documents/download.php

    opt Emissió SIF confirmada i job PDF pendent
      Issuer->>DB: ensurePending(UUID_FACTURA, PDF, versió)
      Note over DB,Worker: Llançament CLI per planificador no acreditat al hosting
      Worker->>DB: Claim PENDING/RETRY, lease i snapshot fiscal
      DB-->>Worker: Job + dades congelades
      alt Existeixen bytes privats publicats
        Worker->>FS: Recupera i verifica bytes originals
      else Sense bytes publicats
        Worker->>Worker: Render PDF + QR
        Worker->>FS: Publica immutablament
      end
      Worker->>DB: Revalida lease i fa commit READY/COMPLETED
      Note over DB,FS: Un crash entre filesystem i SQL exigeix recovery
    end

    opt Operador autenticat sol·licita el document
      UI->>Read: Consulta factura i metadades UC-007
      Read->>DB: Lectura autoritzada via repositoris SIF
      DB-->>Read: ID, TIPUS, ESTAT
      Read-->>UI: Vista de consulta
      alt PDF READY/ARCHIVED amb ID canònic
        UI->>Proxy: POST JSON document_id, sessió i same-origin
        Proxy->>Client: Identitat i rols resolts
        Client->>API: POST signat HMAC, request_id nou
        API->>DB: Valida replay HMAC i scope FULL
        alt HMAC/rol/format no autoritzat
          API-->>Client: 4xx/5xx sanejat, sense bytes
        else Autenticat i autoritzat
          API->>DB: Llegeix factura, relacions i document
          API->>FS: Verifica ruta, mida, SHA256 i PDF
          alt Document invàlid o no disponible
            API->>DB: Audita DENIED/FAILED quan document resolt
            API-->>Client: Error sense bytes
          else PDF íntegre i estat vàlid
            API->>DB: Audita ALLOWED i exigeix persistència durable
            DB-->>API: Commit / autocommit confirmat
            API-->>Client: HTTP 200, PDF original, no-store
          end
        end
        Client-->>Proxy: Status, headers i bytes limitats
        Proxy->>Proxy: Valida MIME, ID, mida i envelope PDF
        Proxy-->>UI: PDF original o error sense bytes
      else PDF encara no disponible
        UI->>UI: Mostrar No disponible
      end
    end
```

El navegador **no** obre una connexió SQL directa a PAY: el flux de consulta UC-007 passa per l'API/repository corresponent i la descàrrega passa pel proxy de sessió i el client intern HMAC. El canal d'emissió no desencadena automàticament cap `POST` de descàrrega. Les denegacions d'HMAC sense document resolt tenen auditoria transversal `sif_audit_event` només quan hi ha PDO disponible; els errors previs a SQL no prometen fila fiscal.

**Risc condicionat de modalitat:** `AeatInvoiceQrUrlBuilder` retorna actualment una llegenda `VERI*FACTU` fixa, però no s'ha acreditat una via que hi enviï un document de modalitat incompatible. Exigeix contrast del gating dels productors (vegeu [15 — riscos](15-riscos-gates-i-tancament-2026-10-29.md)); no és un incompliment confirmat.

L'antecedent de seqüència del [dossier 08](08-revalidacio-recorrut-canonico-regressio-legacy-2026-10-20.md) es conserva com a tall històric, no com a dibuix canònic actual.

## 4. Estats de document_job i document fiscal

```mermaid
stateDiagram-v2
    [*] --> PENDING: ensurePending idempotent
    PENDING --> PROCESSING: claim amb lease
    RETRY --> PROCESSING: claim després de NEXT_ATTEMPT_AT
    PROCESSING --> COMPLETED: bytes verificats i commit SQL
    PROCESSING --> RETRY: fail amb intents disponibles
    PROCESSING --> ERROR: fail o sweep amb intents esgotats
    PROCESSING --> RETRY: lease caducat i intents disponibles
    PROCESSING --> COMPLETED: recovery de bytes ja publicats en darrer intent
    ERROR --> [*]: incident i tractament separat
    COMPLETED --> [*]
```

```mermaid
stateDiagram-v2
    [*] --> CREATED: metadata creada per algun flux
    [*] --> READY: worker insereix document custodiat
    [*] --> ARCHIVED: estat llegible preexistent, productor no auditat
    READY --> READY: consulta/descàrrega sense mutació
    ARCHIVED --> ARCHIVED: consulta/descàrrega sense mutació
```

**Precisió important:** `ARCHIVED` és estat llegible i pot ser preexistent; en el perímetre de codi inspeccionat **no s'ha trobat el productor de la transició `READY → ARCHIVED`**. Per evitar inventar-la, el diagrama no la representa com a transició implementada. Tampoc hi ha una transició automàtica `CREATED → READY` en aquest worker: insereix el document directament en `READY` després de custodiar.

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
      varchar STORAGE_REF
      char64 HASH_FITXER
      varchar DOCUMENT_VERSION
      varchar QR_URL
      char64 QR_DATA_HASH
      varchar VERIFACTU_TEXT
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

**Fonts DDL:** `sif/database/migrations/2026_06_02_000001_create_sif_core.sql` (factura_documents), `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql` (job/auditoria) i **`sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql`** (`STORAGE_REF`, `DOCUMENT_VERSION`, `QR_URL`, `QR_DATA_HASH`, `VERIFACTU_TEXT`). Diagrama resumit: no representa camps secundaris ni acredita que les migracions s'hagin aplicat físicament als hosts. `document_job.FACTURA_DOCUMENT_ID` i `fiscal_document_access.FACTURA_DOCUMENT_ID` són enllaços opcionals. Els bytes físics són privats, fora de la base de dades.

## 7. Desplegament: compartir, no duplicar

No s'afegeix un diagrama de desplegament exclusiu d'UC-036: la topologia i separació d'entorns ja es descriuen a `sif/config/ENVIRONMENTS.md` i `documentacio/01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md`. Particularitat UC-036: el worker requereix PHP CLI i root privat fora de `public/`; cron/launcher i binaris PDF/QR efectius al hosting **NO VERIFICATS**. Un workflow CI versionat tampoc n'acredita desplegament.

**Dependències:** UC-001/005 emissió; UC-007 consulta de factures; UC-055 incidents/retry; UC-078 renderer/custòdia; UC-080 ACL/auditoria; UC-049 enviaments; UC-054/077 XML/registres AEAT no activats per descarregar. Vegeu [traçabilitat i estat](09-auditoria-especificacio-i-tracabilitat-2026-10-29.md).

**Criteri de revisió abans de merge:** contrastar diagrames amb el SHA actual de `main`, especialment les transicions de la cua; revalidar que no s'han afegit executables o canvis d'ACL per altres PR. Els gràfics estan versionats com a Mermaid, mantenibles i navegables a GitHub. Aquesta revisió resol els punts de fidelitat UML-36-01..05 descrits a [l'annex 16](16-revisio-uml-i-contractes-implementats-2026-10-29.md), però **no** és una captura de render GitHub ni un test de runtime.
