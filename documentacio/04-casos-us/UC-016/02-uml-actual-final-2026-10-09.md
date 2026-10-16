# UC-016 — UML ACTUAL de codi main i FINAL candidat (no confondre amb producció)

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-016.** Grup, pagador, responsable i receptor fiscal són identitats diferents. El suport monoreceptor local no acredita un executor de diverses factures noves per receptors diferents.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Tall:** `main@a3f576f8cd0b55eb55b566a14543aaab14440860` (09-10-2026).  
**Criteri:** `ACTUAL CÒDI` = funcionalitat present a main; **ACTUAL PRODUCCIÓ = NO VERIFICAT**. `FINAL` = contracte desitjat i, per UC-016A/B, candidats a #234 **sense integrar**. Diagrames Mermaid textuals revisats contra noms de classes, mètodes i paths enumerats a la [fitxa](01-fitxa-tracabilitat-2026-10-09.md); renderització i E2E no executats.

## D01 · Casos d'ús / actors / fronteres

```mermaid
flowchart LR
  R["Responsable escola / empresa / particular"]
  O["Operador secretaria"]
  B["Redsys"]
  W["Worker SIF"]
  A["Alumne"]
  subgraph UC16["UC-016 — Factura i pagaments GRUP"]
    P01["P01–P04 Consulta i checkout"]
    I["P03 Intent HMAC amb estat pendent"]
    C["P05 Callback validat UC-003"]
    F["P06 Factura única N línies"]
    P["P06 Cobraments 1..n UC-002"]
    S["P08 Projecció legacy"]
    L["P07 Ledger per participant — NO IMPLEMENTAT main"]
    M["P09 Manual / UC-004 abans de cobrar"]
  end
  subgraph AB["Subcasos FUTURS, no integrats a main"]
    N["P10 UC-016A afegir participant"]
    X["P11 UC-016B baixa participant"]
    CAN["UC-027/072 cancel·lació canònica"]
  end
  R --> P01 --> I --> B --> C --> W --> F --> P --> S
  F -. "dependent / pendent" .-> L
  O --> M
  O -.-> N
  O -.-> X --> CAN
  A -. "consulta pròpia, NO factura global" .-> P01
```

## D02 · Classes ACTUAL CÒDI (main) — P03/P05/P06/P08

```mermaid
classDiagram
  direction LR
  class SifRedsysGroupIntentClient {
    +create(idPag, requestedAmount, terminal)
  }
  class InternalApiAuthenticator {
    +authenticate(server, body, method, path)
  }
  class RedsysGroupPaymentIntentService {
    +create(sifDb, legacyDb, input)
  }
  class LegacyGroupSnapshotRepository {
    +loadByIdpag(legacyDb, idpag, amount)
  }
  class LegacyGroupInvoicePayloadBuilder {
    +build(snapshot)
  }
  class GroupInvoiceCommercialStager {
    +stageAndEnrich(sifDb, snapshot, payload, idpag)
    -reuseBeforePaymentInvoiceIfCovered()
    -ensureResponsible()
    -ensureParticipantAndLine()
  }
  class RedsysGroupInvoiceService {
    +sourceType()
    +issueFromValidatedNotification(sifDb, legacyDb, dsOrder)
    -issueOrRegisterPayment()
    -registerFollowUpPayment()
  }
  class InvoiceService {
    +issueInvoice(payload)
  }
  class PaymentService {
    +registerPayment(payload)
  }
  class RedsysLegacySyncingProcessor {
    +process(sifDb, job)
  }
  class LegacySyncService {
    +syncGroupPaymentProjection(legacyDb, relations, paidTotal, date, idpag)
    +syncAfterSifSuccess()
  }
  RedsysGroupPaymentIntentService --> LegacyGroupSnapshotRepository
  RedsysGroupPaymentIntentService --> LegacyGroupInvoicePayloadBuilder
  RedsysGroupPaymentIntentService --> GroupInvoiceCommercialStager
  SifRedsysGroupIntentClient ..> InternalApiAuthenticator : API signada
  RedsysGroupInvoiceService --> LegacyGroupSnapshotRepository
  RedsysGroupInvoiceService --> LegacyGroupInvoicePayloadBuilder
  RedsysGroupInvoiceService --> GroupInvoiceCommercialStager
  RedsysGroupInvoiceService --> InvoiceService : primera fracció
  RedsysGroupInvoiceService --> PaymentService : fraccions següents
  RedsysLegacySyncingProcessor --> RedsysGroupInvoiceService : per dispatcher
  RedsysLegacySyncingProcessor --> LegacySyncService
```

**Contrast de fonts:** `group-intent.php:19-93`, `RedsysGroupPaymentIntentService.php:32-243`, `GroupInvoiceCommercialStager.php:38-569`, `RedsysGroupInvoiceService.php:53-193`, `RedsysLegacySyncingProcessor.php:18-121`, `LegacySyncService.php:14-115`. El client `SifRedsysGroupIntentClient` està a **codi-drive**, no en `web/` definitiu. Les dependències s'han simplificat per visualització; el diagrama no acredita desplegament ni DI exacta de tota la cadena.

## D03 · Seqüència ACTUAL CÒDI — P01→P04: preparar una fracció

```mermaid
sequenceDiagram
  autonumber
  actor Resp as Responsable
  participant View as P01–P02 Vista i JS legacy
  participant Page as P03 Checkout PHP codi-drive
  participant Client as SifRedsysGroupIntentClient
  participant API as POST group-intent.php
  participant Auth as InternalApiAuthenticator
  participant Intent as RedsysGroupPaymentIntentService
  participant Legacy as LegacyGroupSnapshotRepository
  participant Stage as GroupInvoiceCommercialStager
  participant Db as SIF MySQL
  participant Bank as Redsys
  Resp->>View: Formulari IDPAG i import proposat
  View->>Page: POST idPag/importPagare
  Page->>Page: TIPUS_INSC=G i flag cutover
  alt flag apagat o grup invàlid
    Page-->>Resp: fail-closed / camí legacy separat segons configuració
  else flag actiu
    Page->>Client: create(idPag, import, terminal)
    Client->>API: POST JSON + HMAC + timestamp + nonce
    API->>Auth: authenticate i exigir PAYMENT_CHANNEL
    API->>API: exigir flag cutover
    API->>Intent: create(sifDb, legacyDb, input)
    Intent->>Legacy: loadByIdpag(IDPAG, import)
    Legacy-->>Intent: responsable + N inscripcions
    Intent->>Stage: stageAndEnrich i coverage UC-004
    Stage->>Db: bloquejos/claims d'operació i cobertura
    alt pagament legacy previ sense factura SIF o mismatch
      Intent-->>API: conflicte / reconciliació
      API-->>Page: error
    else estat coherent
      Intent->>Db: reutilitzar o crear intent GRUP/PAID_BEFORE
      Db-->>Intent: DS_ORDER canònic
      Intent-->>API: ordre, pendent, total, billing
      API-->>Client: dades validades
      Client-->>Page: instantània servidora
      Page->>Bank: P04 formulari amb callback SIF
    end
  end
```

## D04 · Seqüència ACTUAL CÒDI — P05/P06/P08: 80 € + 120 € per 200 €

```mermaid
sequenceDiagram
  autonumber
  participant B as Redsys
  participant C as Callback SIF / UC-003
  participant Q as redsys_callback_queue
  participant W as Worker/Dispatcher
  participant G as RedsysGroupInvoiceService
  participant I as InvoiceService
  participant PR as PaymentRepository
  participant P as PaymentService / UC-002
  participant DB as SIF MySQL
  participant L as LegacySyncService
  B->>C: DS_ORDER-A 80 EUR + notificació signada
  C->>Q: VALIDATED / enqueue idempotent
  W->>Q: claim
  W->>G: issueFromValidatedNotification(A)
  G->>DB: stage GRUP_INVOICE / IDPAG i coverage
  alt no hi ha UUID_FACTURA
    G->>I: issueInvoice(N línies + CHARGE 80)
    I->>PR: createPayment inicial (dins transacció)
    PR-->>I: UUID_PAYMENT
    I-->>G: UUID_FACTURA/UUID_PAYMENT
  else factura UC-004 compatible
    G->>P: registerPayment(80) factura existent
  end
  G-->>W: legacy_sync GROUP_PAYMENT, paid_total=80
  W->>L: syncGroupPaymentProjection(80)
  L-->>W: projecció cumulativa
  Note over DB,L: P07 ledger econòmic per ID_INSC encara no integrat a main
  B->>C: DS_ORDER-B 120 EUR + notificació signada
  C->>Q: VALIDATED / enqueue
  W->>G: issueFromValidatedNotification(B)
  G->>DB: operació amb UUID_FACTURA existent
  G->>P: registerPayment(120), idempotency DS_ORDER-B
  P-->>G: UUID_PAYMENT nou, factura original
  G-->>W: legacy_sync paid_total=200
  W->>L: syncGroupPaymentProjection(200)
  L-->>W: estat llegat complet
  Note over G,L: Flux codificat; 80/120 és escenari de tests, NO prova E2E executada
```

## D05 · Activitats ORIGINAL versus ACTUAL CÒDI per pàgina/acció

### ORIGINAL P01–P05 (codi immutable original/web)

```mermaid
flowchart TD
  A["P01 consultar inscripcions/respGrups"] --> B["P02 enviar formulari i camps hidden"]
  B --> C["P03 PHP llegeix POST dni/import/IDPAG"]
  C --> D["P04 configura DS_MERCHANT_MERCHANTURL a callback legacy"]
  D --> E["P05 original realitzaPagamentGrupAutomatic.php"]
  E --> F["validar notificació amb mecanisme legacy"]
  F --> G["INSERT factures + UPDATE inscripcions.PAGAMENT"]
  G --> H["correus i resultat"]
```

### ACTUAL CÒDI main P03–P08 (només quan la configuració habilita el cutover)

```mermaid
flowchart TD
  A["P03 POST import proposat"] --> B{"CUTOVER i tipus G?"}
  B -->|No| LEG["legacy / no tall nou"]
  B -->|Sí| C["HMAC POST group-intent.php"]
  C --> D{"PAYMENT_CHANNEL i snapshot server OK?"}
  D -->|No| X["4xx / revisió"]
  D -->|Sí| E{"UC-004 coverage i PAID_BEFORE congruents?"}
  E -->|No| X
  E -->|Sí| F["Intent GRUP per PAID_BEFORE + DS_ORDER"]
  F --> G["P04 Redsys callback SIF"]
  G --> H["P05 validar noti i encuar"]
  H --> I{"P06 operació té factura?"}
  I -->|No| J["InvoiceService: factura N línies i primer CHARGE"]
  I -->|Sí| K["PaymentService: CHARGE addicional"]
  J --> L["P08 paid_total cumulatiu → legacy"]
  K --> L
  L --> M["P07 LEDGER individual: pendent a main"]
```

### P09 manual/transferència — distinció fiscal

```mermaid
flowchart TD
  A["Operador demana factura de grup"] --> B{"Hi ha cobrament confirmat?"}
  B -->|Sí| C["ManualGroupInvoiceService / comprovacions"]
  B -->|No| D["UC-004 invoice-before-payment, sense payment fictici"]
  C --> E["Factura, payment real i justificants"]
  D --> F["Després UC-002 registra cobrament"]
  E --> G["Reconciliació per participant P07 PENDENT"]
  F --> G
```

## D06 · Classes FINAL candidates (NO A MAIN): P07/P10/P11

```mermaid
classDiagram
  direction TB
  class GroupEnrollmentFundAllocationService {
    <<PENDENT RECONCILIAR #210/#234>>
    +allocatePerParticipant()
  }
  class GroupParticipantAdditionPreviewService {
    <<CANDIDAT #234>>
  }
  class GroupParticipantAdditionDecisionService {
    <<CANDIDAT #234>>
  }
  class GroupParticipantAdditionCoordinator {
    <<CANDIDAT #234>>
  }
  class GroupParticipantRemovalPreviewService {
    <<CANDIDAT #234>>
  }
  class GroupParticipantRemovalDecisionService {
    <<CANDIDAT #234>>
  }
  class GroupParticipantRemovalCanonicalBridge {
    <<CANDIDAT #234>>
  }
  class GroupParticipantAcademicGatewayInterface {
    <<CONTRACTE #234>>
  }
  class EnrollmentCancellationExecutionService {
    <<NUCLI COMPARTIT UC-027/072>>
  }
  GroupParticipantAdditionCoordinator --> GroupParticipantAdditionDecisionService
  GroupParticipantAdditionCoordinator --> GroupParticipantAcademicGatewayInterface
  GroupParticipantRemovalDecisionService --> GroupParticipantRemovalCanonicalBridge
  GroupParticipantRemovalCanonicalBridge --> EnrollmentCancellationExecutionService : contracte canònic / no execució directa
  GroupParticipantAdditionPreviewService ..> GroupEnrollmentFundAllocationService : impacte futur
  GroupParticipantRemovalPreviewService ..> GroupEnrollmentFundAllocationService : procedència de fons
```

**Avís de fidelitat:** en D06 els mètodes/direccions etiquetats com a candidates són **conceptuals**, no afirmacions de signatures PHP a main. La branca #234 manté `confirm` remot desactivat deliberadament; el pont UC-016B no pot crear una segona ruta productiva de refund/saldo.

## D07 · Activitats FINAL de mutacions postemissió (P10/P11)

```mermaid
flowchart TD
  A["Operador autenticat selecciona membre/grup"] --> B{"Alta UC-016A o baixa UC-016B?"}
  B -->|Alta| C["Preview A: membre nou, places, tram original, política repricing"]
  B -->|Baixa| D["Preview B: factura/línia/fons i beneficiari real"]
  C --> E["Decisió fiscal + idempotència + revalidar fingerprint"]
  D --> E
  E --> F{"Classificació completa, actor autoritzat i no drift?"}
  F -->|No| X["PENDING / revisió; cap mutació"]
  F -->|Sí| G{"Gateway acadèmic + fons conciliats + CI/E2E acreditats?"}
  G -->|No| X
  G -->|Sí, FUTUR| H{"A o B?"}
  H -->|A| I["Canvi acadèmic idempotent i factura addicional si correspon"]
  H -->|B| J["UC-027/072: resolució fiscal/econòmica canònica"]
  J --> K["Baixa acadèmica després del compromís econòmic"]
  I --> L["Auditoria i evidències"]
  K --> L
```

## D08 · Estats conceptuals i model de dades afectat

```mermaid
stateDiagram-v2
  [*] --> NO_INTENT
  NO_INTENT --> INTENT_PENDING: checkout GRUP
  INTENT_PENDING --> VALIDATED: callback vàlid
  INTENT_PENDING --> BLOCKED: mismatch import/snapshot
  VALIDATED --> INVOICE_PARTIAL: primer CHARGE parcial i emissió
  VALIDATED --> INVOICE_PAID: primer CHARGE total i emissió
  INVOICE_PARTIAL --> INTENT_PENDING: nova fracció legítima
  INVOICE_PARTIAL --> INVOICE_PAID: últim CHARGE
  INVOICE_PARTIAL --> RECONCILIATION: saldo legacy/SIF divergeix
  VALIDATED --> RECONCILIATION: sync legacy falla
  RECONCILIATION --> INVOICE_PARTIAL: retry/restauració aprovada
  RECONCILIATION --> INVOICE_PAID: retry/restauració aprovada
  BLOCKED --> [*]
```

```mermaid
erDiagram
  commercial_operation ||--o| factura : "UUID_FACTURA"
  commercial_operation ||--|{ commercial_operation_line : conté
  commercial_operation ||--|| commercial_operation_party : pagador
  commercial_operation_line ||--o| operation_line_invoice_link : enllaca
  factura ||--|{ factura_linia : conté
  factura ||--o{ fact_rels : origen
  factura ||--o{ payment_allocation : cobrament
  payment_transaction ||--|{ payment_allocation : distribueix
  redsys_payment_intent ||--o{ redsys_notifications : notifica
  redsys_notifications ||--o{ redsys_callback_queue : encua
```

L'ER mostra **associacions conceptuals revisables** de les taules, no una auditoria de cada FK, cardinalitat SQL real o migració aplicada. La línia `enrollment_fund_movement` es deixa deliberadament fora del diagrama ACTUAL perquè l'allocator d'UC-016 no existeix a main.

## D09 · Seqüència FINAL — connexió P07 comuna a primer cobrament i fraccions (NO IMPLEMENTADA)

Aquest diagrama detalla **dues vies diferenciades**: el primer CHARGE es crea dins d'InvoiceService amb PaymentRepository; els següents passen per PaymentService. No s'han connectat els callbacks descrits ni acreditat la persistència. **Referència codi**: `sif/src/Service/InvoiceService.php:46,79-130,227-270,291-312,340-385` (blob `4aeade7dd04290d1cb8fd815e40679f7f05cb52d`), `sif/src/Service/PaymentService.php:20,122-163,205-216` (blob `5cc1bee0a6910bd9c0ba4c3a3daec10208119093`), `sif/src/Service/RedsysGroupInvoiceService.php:71-193` (blob `9e9b58d747de0c310900f050162f7bd9370cbbcf`); candidates [#407](https://github.com/orgmeriemprismacat-del/verifactu/pull/407), [#452](https://github.com/orgmeriemprismacat-del/verifactu/pull/452), servei UC-002 [#215](https://github.com/orgmeriemprismacat-del/verifactu/pull/215).

```mermaid
sequenceDiagram
    autonumber
    participant W as Worker Redsys / UC-003
    participant G as RedsysGroupInvoiceService
    participant I as InvoiceService
    participant P as PaymentService
    participant R as PaymentRepository
    participant F as Planner #407 + Adapter #452
    participant A as Allocator UC-002 #215
    participant DB as SIF MySQL
    Note over W,DB: FINAL CANDIDAT / NO CONNECTAT A MAIN
    W->>G: callback VALIDATED, DS_ORDER, IDPAG
    alt Primera factura i primer CHARGE de 80 €
        G->>I: issueInvoice(payload, beforeCommit)
        I->>DB: lock / crear factura amb línies i relacions
        I->>R: createPayment(CHARGE 80 €)
        R-->>I: UUID_PAYMENT-A
        I->>F: beforeCommit(db, UUID_FACTURA, UUID_PAYMENT-A)
        F-->>I: enrollment_allocations [801:80 €]
        I->>A: allocate() en la mateixa transacció
        A->>DB: INSERT/reuse EXTERNAL_ALLOCATION per UUID_PAYMENT-A
        DB-->>I: COMMIT (o ROLLBACK conjunt)
    else Fracció següent de 120 € sobre factura existent
        G->>P: registerPayment(payload, afterPersist)
        P->>R: create/reuse CHARGE 120 €
        R-->>P: UUID_PAYMENT-B
        P->>F: afterPersist(db, UUID_PAYMENT-B, UUID_FACTURA)
        F-->>P: enrollment_allocations [801:20 €, 802:100 €]
        P->>A: allocate() en la mateixa transacció
        A->>DB: INSERT/reuse 2 EXTERNAL_ALLOCATION per UUID_PAYMENT-B
        DB-->>P: COMMIT (o ROLLBACK conjunt)
    end
    Note over I,A: Replay: revalidar el mateix pla i reutilitzar moviments per UUID_PAYMENT
    Note over W,DB: Sync legacy de l'altra BD és posterior, amb retry i incidències
```

**Gate:** a primer cobrament i a cadascuna de les fraccions, factura/pagament/ledger han de consolidar-se de manera atòmica en la BD SIF; cap duplicat en replay; acreditació de l'origen i del creditor real abans de disposar de fons. No activar amb la sola presència dels hooks ni sense proves MySQL. L'estructura existent `enrollment_fund_movement` prové de les migracions `2026_09_30_000030` i `2026_10_04_000034`; cap migració nova s'ha aplicat en aquesta revisió.

## Registre d'estat dels diagrames

| Diagrama | Contrast codi | Render | Validació E2E |
|---|---|---|---|
| D01 casos d'ús | Parcial; actors i frontera P01–P11 identificats | NO | NO |
| D02 classes main | Mètodes i noms consultats amb blob SHA | NO | NO |
| D03 seqüència checkout | P03/API/intent principal consultats | NO | NO |
| D04 seqüència cobrament fraccionat | InvoiceService/PaymentService/sync contrastats estàticament | NO | NO |
| D05 activitats ORIGINAL/ACTUAL | Original i files checkout + callback contrastats; JS minificat NO | NO | NO |
| D06 classes FINAL | Candidatura #234; **NO és codi main** | NO | NO |
| D07 activitats A/B | Flux objectiu deliberadament bloquejat | NO | NO |
| D08 estats/dades | Vista conceptual; DDL complet pendent | NO | NO |
| D09 seqüència FINAL P07 doble camí | Hooks contrastats al codi; integració amb ledger candidata #215/#407/#452 | NO | NO |

**No etiquetar D01-D09 com VALIDATS** fins comparar tot el codi consumidor, renderitzar, executar les proves i guardar l'evidència associada. Referència històrica de pàgines P01–P11: `documentacio/07-uml-integrat/uc-016-activitats-pagines-actual-final.md` a la branca `feat/uc-016ab-postissue-2026-10-07`, blob `c2b3b2b332a8a3c2999700b9a6932616905f78dc`.
