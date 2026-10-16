# UC-005 · UML reconciliats: ORIGINAL / DESENVOLUPAT MAIN / FINAL

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-005.** La rectificativa és un document nou amb vincle a l'original; el payload i l'evidència de classificació s'han de validar abans d'executar. No confondre-la amb un REFUND.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

> **AVÍS DE VIGÈNCIA:** aquest fitxer conserva un tall històric de l'auditoria. Per a l'estat executable actual i la semàntica fiscal reconciliada, preval [13-reconciliacio-canonic-rectificatives-aeat-2026-10-10.md](13-reconciliacio-canonic-rectificatives-aeat-2026-10-10.md). En particular, no s'ha d'interpretar `AeatRectificationMapper` com el mapper efectiu de l'emissió actual: el registre fiscal es genera centralment des del snapshot immutable.

> **Actualització posterior al tall original (09/10/2026):** la PR [#329](https://github.com/orgmeriemprismacat-del/verifactu/pull/329) s'ha fusionat a `main` (merge `10c2e42ec0089e4acffe1a8b24fa1a18a5ccbd09`). Els guards purs `FiscalRectificationTypeCompatibility`, `FiscalCorrectionSourceGuard` i `FiscalCorrectionSourceFingerprint` i els seus tests ja existeixen a `sif/`. **No estan cablejats** al classificador UC-074, al resolver transaccional ni al worker AEAT. Runner unitari amb fitxers byte-idèntics: **19/19 PASS local** (PHP 8.4.24); CI GitHub **NO VERIFICADA** (`failure`, `steps=[]`), MySQL/E2E/PRE i producció NO VERIFICATS. El contingut històric de sota descriu el tall anterior de `main`, no un estat de producció posterior. Evidència: [lot fiscal 1](04-lot-guards-fiscals-2026-10-09.md).


**Font del model MAIN:** main@21aca531d32c93044fe031e9efe6ccf58bcc6b9e.  
**Font del model FINAL candidat:** PR #218@e6d16eb4383e01e738e0bd1897eab4c500f4e022; NO integrada.  
**ACTUAL PRODUCCIÓ:** NO VERIFICADA. Per això els diagrames marcats MAIN descriuen codi del repositori, **no** el desplegament real.

## 1. Casos d'ús: actors i drets (MODEL FINAL proposat)

```mermaid
flowchart LR
  F["Responsable fiscal autoritzat"] --> A["UC-074: aprovar classificació i congelar font fiscal"]
  A --> D["Decisió APPROVED persistent"]
  E["Personal intranet amb rol UC-005"] --> Q["UC-007: consultar factura i relacions"]
  E --> P["UC-005: previsualitzar rectificativa"]
  E --> C["UC-005: confirmar emissió o reutilització"]
  D --> P
  P --> C
  C --> V["SIF: validar fingerprint i font sota lock"]
  V --> R["SIF: emetre/reutilitzar R, relació i audit"]
  R --> T["UC-009: registrar i transportar AEAT"]
  R --> J["UC-055: produir PDF/XML/QR"]
  Q --> E
  U["Alumne / empresa / tutor"] --> L["Consultar només dades autoritzades"]
  L --> Q
```

No s'ha acreditat encara la separació completa de scopes/rols UC-074→UC-005 a MAIN; el productor UC-074 del diagrama és candidat #218.

## 2. ORIGINAL conservat: anul·lació llegada (NO equiparar a rectificació fiscal)

```mermaid
sequenceDiagram
    actor Staff as Personal intranet
    participant JS as original/js/alumnes-factura.js
    participant AJAX as original/ajax/alumnes/anularFactura_Factures.php
    participant Legacy as intranet antiga
    Staff->>JS: Clic anula-factura i modal
    Staff->>JS: Confirmació amb import, data i observacions
    JS->>AJAX: Ajax amb paràmetres de l'anul·lació
    Note over AJAX: Llegeix dataAnulacio de GET; seguretat actual NO provada
    AJAX->>Legacy: anularFactura(id, tornar, data, obs)
    Legacy-->>AJAX: resultat
    AJAX-->>JS: resposta
```

Sources: original/intranet/js/alumnes-factura.js blob 4bbe64ccd7434c8aa907d04cb26c8a096be58422, línies 529-585; original/intranet/ajax/alumnes/anularFactura_Factures.php blob 3b619093356a8de0f20f68bd71b4d93fb5ae20f9, línies 10-25. Diagrama descriptiu de la còpia ORIGINAL, NO del sistema actual desplegat.

## 3. Classes del codi DESENVOLUPAT MAIN

```mermaid
classDiagram
  class RectificationCommandService {
    +preview(uuid,input,classification,actor,context)
    +confirm(uuid,input,classification,expectedFingerprint,actor,context)
    -prepare()
    -originalAeatSnapshot()
    -fingerprint()
    -assertActor()
  }
  class FiscalCorrectionDecisionResolver {
    +resolve(db,eventUuid,invoiceUuid,input)
  }
  class FiscalCorrectionDecisionGuard {
    +assertRectification(classification,input)
  }
  class ManualRectificationPayloadBuilder {
    +forOriginalInvoice(invoice,input,originalAeat)
  }
  class ManualRectificationService {
    +issueByUuid(db,uuid,input,beforeCommit)
    +issueByNumVisible(db,number,input,beforeCommit)
    -assertOriginalSnapshotUnchanged()
  }
  class InvoiceService {
    +issueInvoice(payload,beforeCommit)
    -runBeforeCommit()
  }
  class RectificationRepository {
    +linkRectification(db,rUuid,originalUuid,input)
    +markOriginalRectified(db,originalUuid)
  }
  class ManualPaymentInvoiceRepository {
    +findByUuid(db,uuid,forUpdate)
    +findLatestFiscalRecordByUuid(db,uuid,forUpdate)
  }
  class AeatRectificationMapper {
    +map(original,payload,classification)
  }
  RectificationCommandService --> ManualRectificationPayloadBuilder
  RectificationCommandService --> FiscalCorrectionDecisionGuard
  RectificationCommandService --> ManualRectificationService
  RectificationCommandService --> ManualPaymentInvoiceRepository
  ManualRectificationService --> InvoiceService
  ManualRectificationService --> RectificationRepository
  ManualRectificationService --> ManualPaymentInvoiceRepository
  RectificationCommandService ..> AeatRectificationMapper
  FiscalCorrectionDecisionResolver --> FiscalCorrectionDecisionGuard
```

L'endpoint rectify.php construeix i connecta instàncies; la relació amb AeatRectificationMapper és una dependència opcional. Fonts: RectificationCommandService.php SHA 7ea94935; InvoiceService.php SHA 4aeade7d; ManualRectificationService.php SHA f920994c; RectificationRepository.php SHA cfde6630; DecisionResolver.php SHA 8aefb545; Mapper.php SHA 75fd36a2. Classes verificades per lectura de fitxers, NO proves d'execució.

## 4. Classes FINAL candidates de la #218 (NO integrades)

```mermaid
classDiagram
  class FiscalCorrectionClassifier {
    +approveRectification(invoiceUuid,approval,correction,actor,context)
  }
  class FiscalCorrectionSourceGuard {
    +assertUsable(invoice,fiscalRecord)
  }
  class FiscalCorrectionSourceFingerprint {
    +calculate(invoice,fiscalRecord)
  }
  class FiscalRectificationTypeCompatibility {
    +assertCompatible(invoice,rectificationType)
  }
  class FiscalCorrectionDecisionResolver {
    +resolve(db,eventUuid,invoiceUuid,input)
  }
  class RectificationCommandService {
    +preview()
    +confirm()
    -prepare()
  }
  class RectificationSourceAeatSendGuard {
    +assertSendable(db,rectificationUuid)
  }
  class FiscalQueueProcessor {
    +processNext()
    +processBatch(limit)
  }
  class VerifactuFiscalDocumentRenderer
  class VerifactuFiscalXmlRenderer
  class VerifactuFiscalQrRenderer
  FiscalCorrectionClassifier --> FiscalCorrectionSourceGuard
  FiscalCorrectionClassifier --> FiscalCorrectionSourceFingerprint
  FiscalCorrectionClassifier --> FiscalRectificationTypeCompatibility
  FiscalCorrectionDecisionResolver --> FiscalCorrectionSourceGuard
  FiscalCorrectionDecisionResolver --> FiscalCorrectionSourceFingerprint
  FiscalCorrectionDecisionResolver --> FiscalRectificationTypeCompatibility
  RectificationCommandService --> FiscalCorrectionSourceGuard
  RectificationCommandService --> FiscalCorrectionSourceFingerprint
  FiscalQueueProcessor ..> RectificationSourceAeatSendGuard
  VerifactuFiscalDocumentRenderer ..> VerifactuFiscalXmlRenderer
  VerifactuFiscalDocumentRenderer ..> VerifactuFiscalQrRenderer
```

**No declarar les últimes dependències com a verificades al runtime fins inspeccionar wiring, noms/mètodes i executar tests sobre lot net.** Classes i signatures principals contrastades a #218: FiscalCorrectionClassifier.php:58; FiscalCorrectionDecisionResolver.php:48-187; RectificationCommandService.php:38-278; RectificationSourceAeatSendGuard.php:20-124. El codi de #218 mostra la crida FiscalQueueProcessor::processNext() → RectificationSourceAeatSendGuard::assertSendable() i el dispatcher VerifactuFiscalDocumentRenderer::render() → renderers de PDF, XML i QR. La signatura de FiscalRectificationTypeCompatibility és assertCompatible(array invoice, string rectificationType).

## 5. Seqüència DESENVOLUPAT MAIN: pàgina, accions, dades i transacció

```mermaid
sequenceDiagram
    actor U as Personal intranet
    participant UI as JS alumnes-factura.js (codi-drive)
    participant PX as AJAX sifRectificarFactura.php (codi-drive)
    participant EP as SIF POST rectify.php
    participant DEC as FiscalCorrectionDecisionResolver
    participant CMD as RectificationCommandService
    participant B as PayloadBuilder
    participant ISS as InvoiceService
    participant REPO as RectificationRepository
    participant DB as MySQL SIF
    U->>UI: Consultar original (UC-007)
    UI-->>U: Relacions i decisió; botons amb flag
    U->>UI: Previsualitzar
    UI->>PX: POST JSON + CSRF
    PX->>EP: HTTP intern signat HMAC
    EP->>DEC: resolve(eventUuid,uuid,correction)
    DEC->>DB: SELECT decision audit APPROVED
    DEC-->>EP: classificació i correction fingerprint
    EP->>CMD: preview(uuid,correction,classification)
    CMD->>B: forOriginalInvoice(invoice,correction,snapshot)
    CMD-->>EP: fingerprint, imports, línies i receptor
    EP-->>UI: preview
    U->>UI: Confirmar
    UI->>PX: POST + fingerprint + CSRF
    PX->>EP: petició signada
    EP->>CMD: confirm(expectedFingerprint)
    CMD->>ISS: issueInvoice(payload,beforeCommit)
    ISS->>DB: BEGIN + idempotència + factura R + registre fiscal/cola
    ISS->>REPO: callback abans del commit
    REPO->>DB: lock original FOR UPDATE
    REPO->>DB: INSERT factura_rectificacio
    REPO->>DB: UPDATE original ESTAT_FACTURA=RECTIFIED
    ISS->>DB: auditoria terminal i COMMIT
    ISS-->>CMD: R creada o reutilitzada
    CMD-->>UI: resultat i UUID
    Note over UI,PX: Adaptador encara només verificat a codi-drive, no al desplegament
```

El callback de lock/revalidació està coordinat per ManualRectificationService i RectificationCommandService; la representació comprimeix les seves crides per llegibilitat. El pas d'INSERT de factura/registre/cua depèn de la implementació comuna de l'emissor i NO acredita haver-la executat.

## 6. Seqüència FINAL: UC-074 → UC-005 → AEAT → documents

```mermaid
sequenceDiagram
    actor Fiscal as Responsable fiscal UC-074
    actor Oper as Operador UC-005
    participant C as FiscalCorrectionClassifier (PR218)
    participant DB as SIF MySQL
    participant UI as Intranet adaptada
    participant Resolver as DecisionResolver reforçat (PR218)
    participant Cmd as RectificationCommandService reforçat
    participant Send as SourceAeatSendGuard (PR218)
    participant AEAT as Worker AEAT
    participant Doc as Worker documental
    Fiscal->>C: Aprovar RECTIFICATION, motiu, mode i tipus
    C->>DB: Lock factura + registre + fingerprint font + policy/environment
    C->>DB: Persistir APPROVED i evidència immutable
    Oper->>UI: Obrir factura original i previsualitzar
    UI->>Resolver: Consultar APPROVED
    Resolver->>DB: Revalidar factura, estat fiscal, policy i sourceFingerprint
    alt Font caducada / estat no admès
      Resolver-->>UI: Conflict; NO botó d'emissió
    else Classificació vigent
      UI->>Cmd: preview/confirm + expectedFingerprint
      Cmd->>DB: Revalidació sota lock, R+relació+auditoria atòmiques
      DB-->>Cmd: UUID R
      Cmd-->>UI: SUCCEEDED o REUSED
      AEAT->>Send: assertSendable(uuid R) abans de transport
      alt Original no acceptada / fingerprint diferent
        Send-->>AEAT: Rebutjar transport
        AEAT->>DB: REVIEW i incidència; cua pausada
      else Font conforme
        AEAT->>DB: Registrar intent i enviar
      end
      Doc->>DB: Claim job, render PDF/XML/QR, SHA256 privat, READY/RETRY
    end
```

Aquest flux és FINAL candidat, NO evidència d'execució a main ni PRE.

## 7. Activitat ACTUAL DESENVOLUPAT MAIN per apartats de pantalla

```mermaid
flowchart TD
  A["Consulta /alumnes/factura/"] --> B["UC-007 mostra original, cobraments i relacions"]
  B --> C{"SIF_UC005_RECTIFICATION_UI_ENABLED?"}
  C -- No --> X["Només consulta"]
  C -- Sí --> D{"Decisió UC-074 exposa correction?"}
  D -- No --> E["Avís classificació pendent"]
  D -- Sí --> F["Botó previsualitzar"]
  F --> G["POST AJAX + sessió + permís + CSRF + HMAC intern"]
  G --> H{"SIF validador i preview OK?"}
  H -- No --> I["Error sense emissió"]
  H -- Sí --> J["Mostrar import, receptor, mode i fingerprint"]
  J --> K{"Confirmació explícita?"}
  K -- No --> X
  K -- Sí --> L["POST confirm + fingerprint"]
  L --> M{"Comanda idempotent i lock OK?"}
  M -- No --> I
  M -- Sí --> N["R atòmica, relació, original RECTIFIED, auditoria"]
  N --> O["UUID R i consulta read-only"]
```

## 8. Activitat FINAL amb decisions UC-074 i AEAT

```mermaid
flowchart TD
  A["Recepció petició fiscal"] --> B{"Classificador humà autoritzat?"}
  B -- No --> STOP["NO-GO; sense emissió"]
  B -- Sí --> C["Congelar source+correction fingerprint, policy i entorn"]
  C --> D{"F1 i R1-R4; mode i perfil admesos?"}
  D -- No --> STOP
  D -- Sí --> E["Approved event UC-074"]
  E --> F["Preview SIF + revalidació font"]
  F --> G{"Fingerprint i import íntegres?"}
  G -- No --> STOP
  G -- Sí --> H["Confirm + lock + mateixa font fiscal"]
  H --> I{"Concurrència/rol/idempotència correctes?"}
  I -- No --> STOP
  I -- Sí --> J["Commit únic R + relació + fiscal + audit"]
  J --> K["Queue transport + document jobs"]
  K --> L{"Original ACCEPTED/ACCEPTED_WITH_ERRORS i snapshot immutable?"}
  L -- No --> REVIEW["REVIEW + incidència; no enviar"]
  L -- Sí --> AE["AEAT TEST/PROD segons gate d'entorn"]
  K --> DOC["PDF/XML/QR READY via worker + SHA"]
  AE --> END["Evidència externa auditable"]
  DOC --> END
```

## 9. Estats i integracions FINAL, separats de MAIN

```mermaid
stateDiagram-v2
  [*] --> ClassificationPending
  ClassificationPending --> Approved: UC-074 autoritza
  ClassificationPending --> Rejected: UC-074 denega
  Approved --> Previewed: Preview + fingerprint
  Previewed --> Approved: Drift o caducitat de font
  Previewed --> Issued: Confirm i commit únic
  Issued --> SendPending: Cua AEAT
  SendPending --> Review: Font original no elegible
  SendPending --> AeatSubmitted: Guard OK i transport
  AeatSubmitted --> AeatAccepted: Resposta acceptada
  AeatSubmitted --> Review: Rebuig / incidència
  Issued --> DocumentPending: Document job
  DocumentPending --> DocumentReady: PDF/XML/QR + hash
  DocumentPending --> DocumentPending: Reintent segur
  Rejected --> [*]
```

Aquest diagrama agrega estats de classificació, factura, transport i documents; **no representa un únic camp d'estat**. És una vista d'orquestració FINAL, no una màquina formal implementada del mateix repositori.

```mermaid
flowchart LR
  subgraph IN["Intranet/ (adaptador pendent)"]
    VIEW["/alumnes/factura/ consulta UC-007"]
    AJAX["POST /ajax/alumnes/sifRectificarFactura.php"]
    CLIENT["SifInternalApiClient compartit UC-001"]
  end
  subgraph SIF["sif/ (conservar, modificar per lots)"]
    API["/api/factures/rectify.php"]
    UC74["/api/factures/classify-correction.php PR218"]
    CORE["RectificationCommandService + InvoiceService"]
    DB[("MySQL 8 fiscal")]
    FQ["FiscalQueueProcessor"]
    DQ["Document worker"]
  end
  VIEW --> AJAX
  AJAX --> CLIENT
  CLIENT --> API
  CLIENT -. "rol diferent, fase UC-074" .-> UC74
  API --> CORE
  UC74 --> DB
  CORE --> DB
  DB --> FQ
  DB --> DQ
  FQ --> EXT["AEAT TEST/PROD"]
  DQ --> PRIVATE["Storage fiscal privat"]
```

## 10. Gates de validació dels UML

- **MODEL ORIGINAL:** contrastat únicament el JS i endpoint d'anul·lació dels SHAs indicats; tota altra ruta original continua NO VERIFICADA.
- **MODEL MAIN:** contrast d'existència de classes/mètodes i flux per lectura de fitxers; no implica desplegament, proves ni integració UI real.
- **MODEL FINAL:** fonts de PR #218; abans de promoure diagramació a VALIDAT cal reconciliar cada fletxa amb la versió exacta de codi que s'integri, publicar SHA, test i evidència.
- Els UML històrics de documentacio-pendent-validacio/ es conserven, però queden supersedits com a font de veritat fins comparar-los.
