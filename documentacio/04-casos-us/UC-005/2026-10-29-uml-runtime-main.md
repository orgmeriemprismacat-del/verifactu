# UC-005 — UML/Mermaid del circuit implementat a main (29/10/2026)

**Estat:** document preparat a la PR documental; no integrat a main. **Tall de contrast:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. Els diagrames descriuen rutes de codi i invariants observats, **no certifiquen** desplegament ni recorreguts executats amb MySQL/AEAT.

**Lectura obligatòria:** [auditoria documental i matriu requisit/codi/prova](2026-10-29-auditoria-documental-main.md), [política de rectificatives/subsanacions](../../06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md). El fitxer [02-uml-actual-final.md](02-uml-actual-final.md) es conserva com a fotografia **històrica 09/10**; els seus rètols MAIN/FINAL no són el SHA actual.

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

Per què cal: les decisions sobre una font mutable, preview caducat, reintent i resposta perduda són crítiques i no quedaven actualitzades al diagrama del 09/10.

```mermaid
flowchart TD
  A["Seleccionar original visible a Intranet"] --> B{"Actor i flags vàlids?"}
  B -->|No| Z1["Denegar; cap emissió"]
  B -->|Sí| C["Consultar aprovació UC-074 vinculada"]
  C --> D{"Aprovació, font, entorn i política acceptables?"}
  D -->|No| Z2["Revisió o nova classificació"]
  D -->|Sí| E["Preview SIF; fingerprint calculat"]
  E --> F{"Confirmació expressa operador?"}
  F -->|No| END["Cap R emesa"]
  F -->|Sí| G["Lock original i relectura de registre/fingerprint"]
  G --> H{"Font i fingerprint idèntics al preview?"}
  H -->|No| Z3["409; invalidar preview i revisar"]
  H -->|Sí| I["issueInvoice: emetre o reutilitzar R"]
  I --> J["Vincle factura_rectificacio i audit terminal"]
  J --> K["Registre fiscal, cua AEAT i un job PDF"]
  K --> L{"Resposta de confirm disponible?"}
  L -->|Sí| M["Mostrar R emesa/reutilitzada"]
  L -->|No| N["Estat incert UNKNOWN: status i evidència exacta"]
  N --> O{"Execució terminal verificada?"}
  O -->|Sí| M
  O -->|No| P["Mantenir incertesa; no reenviar confirm a cegues"]
```

**Nota transaccional:** el `REQUESTED` d'auditoria pot antecedir l'emissió; només `SUCCEEDED`/`REUSED` dins el límit de commit avala el resultat. Una resposta HTTP perduda no demostra rollback.

## 3. Seqüència — proxy, UC074, emissor, PDF i AEAT

Per què cal: mostra l'ordre del guard pre-AEAT i el fet que el worker és **asíncron**; no hi ha una transacció distribuïda entre la BD i l'AEAT.

```mermaid
sequenceDiagram
  actor O as Operador UC005
  participant UI as Intranet / InvoiceTreatmentWorkflow
  participant Proxy as sifRectificarFactura.php
  participant API as SIF rectify.php
  participant C74 as UC074 FiscalCorrectionClassifier
  participant Cmd as RectificationCommandService
  participant DB as SIF MySQL
  participant Inv as InvoiceService / ManualRectificationService
  participant W as FiscalQueueProcessor
  participant AEAT as Transport AEAT
  participant PDF as Worker PDF compartit

  O->>UI: Seleccionar original i aprovació
  UI->>C74: Obtenir / validar decisió aprovada via API interna
  C74->>DB: Llegir font i política persistides
  DB-->>C74: Decisió i source_fingerprint
  C74-->>UI: Context aprovat (canal intern)
  UI->>Proxy: POST preview + CSRF
  Proxy->>API: POST signat HMAC, actor i context
  API->>Cmd: preview
  Cmd->>DB: Llegir original / registre fiscal
  DB-->>Cmd: Snapshot font
  Cmd-->>UI: Preview + fingerprint (via API i proxy)
  O->>UI: Confirmar explícitament
  UI->>Proxy: POST confirm + fingerprint
  Proxy->>API: Petició signada HMAC
  API->>Cmd: confirm
  Cmd->>DB: Registrar audit REQUESTED
  Cmd->>Inv: issueByUuid + callback transaccional
  Inv->>DB: COMENÇAR TX; emetre/reutilitzar i lock original
  Inv->>Cmd: Callback abans de COMMIT
  Cmd->>DB: Revalidar font, fingerprint, relació i audit terminal
  Inv->>DB: Assegurar un únic job PDF, registre i cua
  Inv->>DB: COMMIT
  Inv-->>Cmd: UUID R, número i estat documental
  Cmd-->>UI: SUCCEEDED/REUSED (via API/proxy)
  opt Resposta perduda
    UI->>UI: UNKNOWN i consulta d'estat, sense confirm automàtic
  end
  par Processament documental separat
    PDF->>DB: Claim job PDF
    PDF->>DB: Guardar document i resultat
  and Cua fiscal separada
    W->>DB: Claim i verificar payload immutable
    W->>DB: Guard TOTES les originals + fingerprint i estat AEAT
    alt Font no admissible o preflight tècnic
      W->>DB: REVIEW / incidència; sense nou intent remot
    else Font admissible
      W->>DB: Persistir intent i prova
      W->>AEAT: Enviar XML/transport
      AEAT-->>W: Resposta, rebuig o incertesa
      W->>DB: Resultat, evidència o HOLD de conciliació
    end
  end
```

**Referències:** `sif/public/api/factures/rectify.php`, `sif/src/Service/RectificationCommandService.php`, `sif/src/Service/FiscalQueueProcessor.php`, `sif/src/Service/RectificationSourceAeatSendGuard.php`. La línia cap a UC074 és una **representació lògica** de les crides internes via API/cas, no una invocació PHP directa de la UI a la classe.

## 4. Estats — separar decisions, execució i transport

Per què cal: APPROVED d'UC074, confirmació UC005 i estat AEAT **no** són el mateix autòmat. Es mostren les transicions rellevants acreditades i el model d'operació; no és un catàleg exhaustiu de tots els estats dels repositoris.

```mermaid
stateDiagram-v2
  state "UC074: decisió" as D {
    [*] --> PENDENT
    PENDENT --> APPROVED: font i política aprovades
    PENDENT --> REVIEW: font/criteri insuficient
  }
  state "UC005: comanda" as C {
    [*] --> PREVIEW
    PREVIEW --> REQUESTED: confirmació explícita
    REQUESTED --> SUCCEEDED: commit d'emissió R
    REQUESTED --> REUSED: idempotència coherent
    REQUESTED --> UNKNOWN: ACK no rebut
    UNKNOWN --> SUCCEEDED: estat terminal exacte
    UNKNOWN --> REUSED: estat terminal exacte
    UNKNOWN --> REVIEW2: encara no acreditada
    PREVIEW --> INVALIDAT: deriva de font/fingerprint
  }
  state "Cua AEAT: dependent" as Q {
    [*] --> ENCUAT
    ENCUAT --> REVIEW3: font no acceptable
    ENCUAT --> INTENT: preflight correcte
    INTENT --> ACCEPTED: resposta confirmada
    INTENT --> REJECTED: resposta de rebuig
    INTENT --> INCERT: transport o ACK incert
  }
```

**Precaució:** `UNKNOWN` és estat de recuperació de canal, `REQUESTED/SUCCEEDED/REUSED` són resultats d'auditoria, i `REVIEW` és tractament de cua/incidència; no es representen com una sola columna real de BD.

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
