# UC-005 — UML/Mermaid del circuit implementat a main (29/10/2026)

**Estat:** document preparat a la PR documental; no integrat a main. **Tall de contrast:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. Els diagrames descriuen rutes de codi i invariants observats, **no certifiquen** desplegament ni recorreguts executats amb MySQL/AEAT.

**Lectura obligatòria:** [auditoria documental i matriu requisit/codi/prova](2026-10-29-auditoria-documental-main.md), [política de rectificatives/subsanacions](../../06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md). El fitxer [02-uml-actual-final.md](02-uml-actual-final.md) es conserva com a fotografia **històrica 09/10**; els seus rètols MAIN/FINAL no són el SHA actual.

**Exclusió intencional del diagrama de casos d'ús:** aquesta vista reflecteix **l'API ordinària UC005 amb classificació UC074 aprovada**. Els scripts legacy `preview-manual-rectification.php` i `process-manual-rectification.php` són una via **excepcional de LOCAL/DEV/TEST**, protegida per `RectificationCliExecutionPolicy`, però no executen la mateixa aprovació humana UC074. No formar part del circuit ordinari aquí **no significa** que aquests punts d'entrada no existeixin: vegeu la [frontera CLI i evidències](2026-10-29-auditoria-documental-main.md). PRE/PROD estan denegats al gate CLI; el desplegament i configuració reals no s'han verificat.

## 1. Casos d'ús i límits dels actors

Per què cal: UC005 **no classifica** per si sola la causa jurídica i **no retorna diners**; requereix autorització i dades del SIF, i la consulta és una frontera separada.

```mermaid
flowchart LR
  Operador["Operador autoritzat UC-005"]
  Fiscal["Responsable de classificació UC-074"]
  Consulta["UC-007 · Consultar factura i relacions"]
  Classifica["UC-074 · Proposar i aprovar causa fiscal"]
  Rectifica["UC-005 · Previsualitzar i confirmar R"]
  Emet["UC-001 / SIF · Emissió, sèrie, registre immutable"]
  Transport["UC-009 · Cua i enviament AEAT"]
  Document["UC-055 / UC-078 · PDF/QR i custòdia"]
  Devolucio["UC-006 · Devolució econòmica independent"]
  Operador --> Consulta
  Operador --> Rectifica
  Fiscal --> Classifica
  Consulta --> Rectifica
  Classifica -->|"font i política aprovades"| Rectifica
  Rectifica --> Emet
  Emet --> Transport
  Emet --> Document
  Rectifica -.->|"no implica moviment automàtic"| Devolucio
```

**Codi:** `intranet/SifRectificationAccess.php`, `sif/src/Service/FiscalCorrectionClassifier.php`, `sif/src/Service/RectificationCommandService.php`. **No equiparar** permís UC005 amb rol d'aprovació UC074.

## 2. Activitat — flux principal, alternativa i tall fail-closed

Per què cal: els canvis de font entre preview i commit, el reintent i la resposta perduda són crítics. **L'ordre de l'emissor real importa**: `InvoiceService` prepara el graf fiscal i el job PDF **dins la transacció**; després `ManualRectificationService` bloqueja i vincula l'original al callback `beforeCommit`; `RectificationCommandService` hi verifica de nou la font i hi desa l'auditoria terminal. Una fallada del callback provoca rollback, no una R nova vàlida.

```mermaid
flowchart TD
  A["Seleccionar factura original visible"] --> B{"Actor, rol, CSRF, HMAC i flags vàlids?"}
  B -->|No| Z1["Denegar; cap emissió"]
  B -->|Sí| C["Consultar aprovació UC-074 vinculada a font i política"]
  C --> D{"Aprovació, font i entorn vàlids?"}
  D -->|No| Z2["Revisió o nova classificació"]
  D -->|Sí| E["PREVIEW del SIF; fingerprint i imports"]
  E --> F{"Confirmació explícita amb preview vigent?"}
  F -->|No| Z3["No emetre; renovar preview si ha caducat"]
  F -->|Sí| G["Invocar issueInvoice en transacció"]
  G --> H["Crear o reutilitzar R, registre/cua fiscal i únic job PDF"]
  H --> I["beforeCommit: FOR UPDATE sobre original; verificar i vincular R"]
  I --> J["Recalcular font fiscal i fingerprint sota lock; auditoria terminal"]
  J --> K{"Validació/commit correctes?"}
  K -->|No| R["Rollback; 409/conflicte o error; cap R nova confirmada"]
  K -->|Sí| L["COMMIT: R + vincle + registre + auditories"]
  L --> M{"ACK al canal rebut?"}
  M -->|Sí| N["UI COMMITTED; mostrar UUID R o reutilització"]
  M -->|No| U["UI UNKNOWN; consultar resultat terminal correlacionat"]
  U --> V{"Recuperació exacta acreditada?"}
  V -->|Sí| N
  V -->|No| W["Conservar UNKNOWN; mai confirmar de nou a cegues"]
```

**Important:** els estats de UI són diferents dels resultats d'auditoria i de la cua AEAT. La rectificativa emesa no implica retorn de diners; la cua i el render PDF evolucionen asíncronament després del commit.

## 3. Seqüència — proxy, UC074, emissor, PDF i AEAT

Per què cal: mostra l'ordre del callback i del guard pre-AEAT; **no** hi ha transacció distribuïda amb l'AEAT ni amb el treballador documental.

```mermaid
sequenceDiagram
  actor O as Operador UC005
  participant UI as Intranet / InvoiceTreatmentWorkflow
  participant Proxy as sifRectificarFactura.php
  participant API as SIF rectify.php
  participant C74 as API/cas UC074
  participant Cmd as RectificationCommandService
  participant Inv as ManualRectificationService / InvoiceService
  participant DB as SIF MySQL
  participant W as FiscalQueueProcessor
  participant AEAT as Transport AEAT
  participant PDF as Worker PDF compartit

  O->>UI: Seleccionar original
  UI->>C74: Consultar/aprovar proposta per canal intern autoritzat
  C74->>DB: Persistir/consultar decisió i font revisada
  DB-->>UI: Context UC074 aprovat (via API)
  UI->>Proxy: POST preview + CSRF
  Proxy->>API: POST HMAC + actor/context
  API->>Cmd: preview
  Cmd->>DB: Llegir original i registre fiscal
  Cmd-->>UI: Preview + fingerprint via API/proxy
  O->>UI: Confirmació explícita
  UI->>Proxy: POST confirm + expected_fingerprint
  Proxy->>API: POST HMAC
  API->>Cmd: confirm
  Cmd->>DB: Audit RECTIFICATION_CONFIRM REQUESTED
  Cmd->>Inv: issueByUuid -> issueInvoice
  Inv->>DB: BEGIN TX; crear/reutilitzar R, alta/registre i outbox + job PDF únic
  Inv->>DB: beforeCommit: original FOR UPDATE, snapshot, enllaç i estat RECTIFIED
  Inv->>Cmd: callback abans del commit
  Cmd->>DB: Verificar font/fingerprint sota lock i desar auditories terminals
  alt Font derivada o incidència transaccional
    Cmd-->>Inv: Excepció
    Inv->>DB: ROLLBACK del graf nou
    Inv-->>UI: Conflicte/error via API/proxy
  else Validació correcta
    Inv->>DB: COMMIT
    Inv-->>UI: R UUID/num_visible, SUCCEEDED o REUSED via API/proxy
  end
  opt Resposta HTTP perduda
    UI->>UI: UNKNOWN; consultar resultat exacte sense confirm automàtic
  end
  par Document després del commit
    PDF->>DB: Claim del job PDF i custòdia
  and AEAT després del commit
    W->>DB: Claim fiscal i payload immutable
    W->>DB: Guard TOTES les originals abans de ledger/HTTP
    alt Font fiscal no admissible o preflight tècnic
      W->>DB: REVIEW i incidència; no nou intent remot
    else Font admissible
      W->>DB: Registrar intent fiscal
      W->>AEAT: Enviar
      AEAT-->>W: Resposta o incertesa
      W->>DB: SENT / DEAD_LETTER / RETRY / REVIEW segons resultat
    end
  end
```

**Referències reals:** `sif/public/api/factures/rectify.php`, `sif/src/Service/RectificationCommandService.php`, `sif/src/Service/ManualRectificationService.php`, `sif/src/Service/InvoiceService.php`, `sif/src/Service/FiscalQueueProcessor.php`. La interacció UC074 de la UI és lògica, via API/cas fiscal; no invoca directament una classe PHP remota. La cua passa `RectificationSourceAeatSendGuard::assertSendable` **abans de** `AeatSubmissionAttemptRepository::begin` i `AeatTransport::send` dins `FiscalQueueProcessor`.

## 4. Estats — tres dominis diferents

Per què cal: la fase del canal, els resultats dels esdeveniments de l'auditoria i el `STATUS` de la cua fiscal **no comparteixen columna ni autòmat**. El diagrama presenta tres models de lectura; les fletxes entre resultats d'auditoria representen una **seqüència d'esdeveniments separats** i no un UPDATE del mateix registre. Un error anterior al primer `REQUESTED` pot no deixar aquest esdeveniment; la persistència de `FAILED` és best effort.

```mermaid
stateDiagram-v2
  state "Canal Intranet: InvoiceTreatmentWorkflow.phase" as UI {
    [*] --> NONE
    NONE --> PROPOSED: proposta rebuda
    PROPOSED --> APPROVED: proposta aprovada
    PROPOSED --> EXPIRED: caducitat
    APPROVED --> PREVIEWED: preview i fingerprint
    PREVIEWED --> APPROVED: preview invalidat
    PREVIEWED --> UNKNOWN: confirm enviat / ACK pendent
    UNKNOWN --> COMMITTED: resultat terminal correlacionat
    UNKNOWN --> APPROVED: recuperar context per nova revisió
  }
  state "Auditoria SIF: esdeveniments RECTIFICATION_CONFIRM" as AUDIT {
    [*] --> REQUESTED
    REQUESTED --> SUCCEEDED: audit terminal dins commit
    REQUESTED --> REUSED: audit terminal dins commit
    REQUESTED --> FAILED: audit d'error best effort
  }
  state "Cua SIF: fiscal_queue.STATUS" as QUEUE {
    [*] --> PENDING
    PENDING --> PROCESSING: claim
    PROCESSING --> RETRY: error reintentable
    RETRY --> PROCESSING: nou claim
    PROCESSING --> REVIEW: preflight/transport incert
    PROCESSING --> SENT: AEAT accepta
    PROCESSING --> DEAD_LETTER: rebuig o límit d'intents
  }
```

**Valors reals i límits:** `InvoiceTreatmentWorkflow.php` usa `NONE`, `PROPOSED`, `APPROVED`, `EXPIRED`, `PREVIEWED`, `UNKNOWN` i `COMMITTED` al canal. `RectificationCommandService.php` prova de persistir un esdeveniment `REQUESTED` abans d'invocar l'emissor, genera un **altre esdeveniment** terminal `SUCCEEDED` o `REUSED` dins del callback transaccional i, si l'emissió falla, intenta deixar un esdeveniment `FAILED` **best effort** fora del commit fallit. Si aquest últim registre falla, es conserva l'excepció principal; no es pot garantir un `FAILED` persistent per cada fallada. `FiscalQueueRepository.php` gestiona `PENDING`, `PROCESSING`, `RETRY`, `REVIEW`, `SENT` i `DEAD_LETTER`. `ACCEPTED`, `ACCEPTED_WITH_ERRORS` i `REJECTED` són **estats de resposta/registre AEAT**, no substituts de `fiscal_queue.STATUS`. S'ometen transicions administratives i de recuperació que no són necessàries per entendre aquest flux; no és una màquina d'estats exhaustiva.

## 5. Components i responsabilitats

Per què cal: la classe `AeatRectificationMapper` figura en el diagrama antic però **el camí central efectiu** per generar el registre AEAT passa pel snapshot i `FiscalMapper`/`RecordFactory`.

```mermaid
flowchart TB
  subgraph Intranet
    Page["factura-tractament.php"]
    Work["InvoiceTreatmentWorkflow"]
    Proxy["sifRectificarFactura.php"]
  end
  subgraph SIF_API["PAY/SIF API"]
    CAPI["classify-correction.php UC074"]
    RAPI["rectify.php UC005"]
  end
  subgraph SIF_SERVEIS["SIF serveis"]
    Class["FiscalCorrectionClassifier"]
    Resolve["FiscalCorrectionDecisionResolver"]
    Cmd["RectificationCommandService"]
    Build["ManualRectificationPayloadBuilder"]
    Issue["ManualRectificationService"]
    Invoice["InvoiceService"]
    Map["FiscalSnapshotFactory + FiscalMapper + RecordFactory"]
    Guard["RectificationSourceAeatSendGuard"]
    Queue["FiscalQueueProcessor"]
    Doc["Job PDF compartit"]
  end
  Page --> Work --> Proxy --> RAPI
  Page --> CAPI
  CAPI --> Class
  RAPI --> Resolve --> Cmd
  Cmd --> Build
  Cmd --> Issue --> Invoice --> Map
  Invoice --> Doc
  Map --> Queue
  Queue --> Guard
  Guard --> Queue
```

**No** es duplica el servei d'emissió ni es connecta un segon generador PDF. La política de classificació pertany a UC074; la política d'enviament AEAT i la custòdia documental són compartides.

## 6. Dades / ER — taules persistents afectades

Per què cal: model relacional R→original, registre fiscal, cua, auditoria i documents; no confondre una evidència d'aprovació amb una fila de factura.

```mermaid
erDiagram
  FACTURA {
    char36 UUID_FACTURA PK
    string NUM_VISIBLE
    string TIPUS_SERIE
    string ESTAT_FACTURA
  }
  FACTURA_RECTIFICACIO {
    bigint ID PK
    char36 UUID_FACTURA_RECTIFICATIVA FK
    char36 UUID_FACTURA_RECTIFICADA FK
    string MOTIU
    string MODE_RECTIFICACIO
    string DETAILS
  }
  FACTURA_LINIA {
    bigint ID PK
    char36 UUID_FACTURA FK
    int ORDRE
  }
  FACTURA_REGISTRES {
    bigint ID PK
    char36 UUID_FACTURA FK
    bigint FISCAL_ORDER
  }
  FISCAL_QUEUE {
    bigint ID PK
    char36 UUID_FACTURA FK
  }
  SIF_AUDIT_EVENT {
    bigint ID PK
    string ACTION
    string RESULT
    string RESOURCE_ID
  }
  FACTURA ||--o{ FACTURA_RECTIFICACIO : "com a rectificativa"
  FACTURA ||--o{ FACTURA_RECTIFICACIO : "com a original"
  FACTURA ||--o{ FACTURA_LINIA : te
  FACTURA ||--o{ FACTURA_REGISTRES : genera
  FACTURA ||--o{ FISCAL_QUEUE : encua
  FACTURA o|--o{ SIF_AUDIT_EVENT : "es referencia per RESOURCE_ID"
```

**Limitacions:** `SIF_AUDIT_EVENT.RESOURCE_ID` és associació lògica (no es declara aquí FK física); `factura_rectificacio` té unicitat **sobre el parell** rectificativa/original, no s'inventa una unicitat per rectificativa sola. Els camps dibuixats són un **subconjunt** de l'esquema. Font DDL: `sif/database/migrations/2026_06_02_000001_create_sif_core.sql`; repositori: `sif/src/Repository/RectificationRepository.php`. Cal contrast amb migracions posteriors i esquema real abans d'afirmar DDL aplicat.

## 7. Desplegament i verificacions

No es crea un diagrama de desplegament exclusiu UC005: cap infraestructura singular observada. Reutilitzar `sif/config/ENVIRONMENTS.md` i `documentacio/07-operacio-i-desplegaments/`. En DEV/PRE/PROD, confirmar **per separat** la configuració real de `SIF_ENV`, flags UC005/UC074, identitat HMAC, rols, treballadors, BD, PDF, QR, remissió AEAT i custòdia; no inferir activació de la presència dels fitxers.

**Estat UML:** 6 tipus representats en aquest document de PR (NO en main del SHA auditat); diagrama històric 09/10 conservat, no reescrit. Qualsevol canvi posterior del codi del circuit exigeix revalidar actors, actors aprovació, noms d'accions i ordre dels guards.
