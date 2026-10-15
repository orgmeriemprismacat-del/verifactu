# UC-013 · Seqüències ACTUAL / FINAL — Orquestrar la doble facturació USOC

**Data de revalidació:** 08/10/2026  
**Base:** `main` actual  
**Criteri:** ACTUAL representa codi executable; FINAL representa el contracte necessari per al tancament.

## 1. ACTUAL — sol·licitud USOC

```mermaid
sequenceDiagram
    actor A as Alumne
    participant W as Web USOC
    participant L as Legacy DB
    participant F as FEUSOC

    A->>W: Omple formulari i marca afiliació USOC
    W->>L: Reserva IDPAG
    W->>L: INSERT inscripció TIPUS_DESC=4 / VALID_DESC pendent
    W->>F: Comunicació de sol·licitud
    W-->>A: Sol·licitud registrada pendent de validació
```

**Estat:** DOCUMENTAT · IMPLEMENTAT · VERIFICAT.

## 2. ACTUAL — validació positiva durable legacy ↔ SIF

```mermaid
sequenceDiagram
    actor O as Operador
    participant UI as Intranet
    participant C as SifInternalUsocClient
    participant API as API USOC
    participant V as UsocValidationDecisionService
    participant DB as SIF DB
    participant L as Legacy

    O->>UI: Confirma afiliació
    UI->>UI: POST + CSRF + permís + requestId
    UI->>C: beginValidationDecision(...)
    C->>API: POST HMAC
    API->>V: begin(...)
    V->>DB: REQUESTED
    API-->>UI: REQUESTED / COMMITTED / REVIEW_REQUIRED

    alt REQUESTED
        UI->>L: VALID_DESC=1 + comunicació
        UI->>C: completeValidationDecision(requestId)
        C->>API: POST HMAC
        API->>V: complete(...)
        V->>L: Contrasta VALID_DESC real
        alt coincideix
            V->>DB: COMMITTED
        else divergeix
            V->>DB: REVIEW_REQUIRED
        end
    end
```

**Estat:** DOCUMENTAT · IMPLEMENTAT · VERIFICAT · PROVAT.

## 3. ACTUAL — factura i cobrament de la part alumne

```mermaid
sequenceDiagram
    participant R as Redsys validat
    participant U as RedsysUsocInvoiceService
    participant B as LegacyUsocInvoicePayloadBuilder
    participant I as InvoiceService
    participant C as UsocFinancingCaseRepository
    participant DB as SIF DB

    R->>U: Snapshot USOC + IDPAG
    U->>B: buildStudentPayload(snapshot)
    B-->>U: factura alumne + metadades USOC
    U->>I: issue invoice + CHARGE alumne
    I->>DB: factura/payment/allocation
    U->>C: recordStudentInvoice(ID_INSC,IDPAG,...)
    C->>DB: PENDING_ENTITY_INVOICE
    U-->>R: student_invoice_uuid + entity_invoice_pending
```

**Invariant:** el CHARGE Redsys correspon només a la part alumne.

## 4. ACTUAL — retry de la part alumne

```mermaid
sequenceDiagram
    participant R as Retry Redsys
    participant U as RedsysUsocInvoiceService
    participant I as InvoiceService
    participant C as UsocFinancingCaseRepository

    R->>U: Mateix origen/idempotència
    U->>I: Reemetre mateix payload
    I-->>U: Reutilització idempotent
    U->>C: recordStudentInvoice(...)
    C-->>U: Mateix expedient si factura/imports coincideixen
```

**Estat:** PROVAT en CI històrica.

## 5. ACTUAL — emissió factura entitat

```mermaid
sequenceDiagram
    actor O as Operador
    participant UI as Intranet
    participant C as SifInternalUsocClient
    participant API as API USOC
    participant E as UsocEntityInvoiceService
    participant K as UsocFinancingCaseRepository
    participant L as UsocStudentInvoiceLinkRepository
    participant I as InvoiceService

    O->>UI: Dades fiscals entitat
    UI->>UI: POST + CSRF
    UI->>C: issueEntityInvoice(...)
    C->>API: POST HMAC
    API->>E: issueEntityFromExplicitInput(...)
    E->>K: requireForEntityInvoice(ID_INSC,IDPAG)
    E->>L: assertMatches(student UUID, ID_INSC, IDPAG, import)
    E->>I: Emetre factura entitat
    E->>K: recordEntityInvoice(...)
    K-->>E: ENTITY_INVOICED
    E-->>UI: payment_registered=false
```

**Invariant:** factura entitat sense ingrés no crea cap CHARGE fictici.

## 6. ACTUAL — cobrament parcial/complet de l'entitat

```mermaid
sequenceDiagram
    actor O as Operador
    participant UI as Intranet
    participant API as API USOC
    participant P as UsocEntityPaymentService
    participant PS as PaymentService
    participant R as UsocCaseReconciler
    participant K as UsocFinancingCaseRepository

    O->>UI: Registra ingrés real USOC
    UI->>API: register_entity_payment
    API->>P: registerByEntityInvoiceUuid(...)
    P->>PS: Registrar payment + allocation
    P->>R: reconcile(ID_INSC,IDPAG)
    R->>K: updateReconciliation(...)

    alt cobrament parcial
        K-->>UI: ENTITY_PARTIAL
    else cobrament complet
        K-->>UI: FINANCING_RECONCILED
    end
```

## 7. ACTUAL — baixa USOC executiva amb dos pagadors

```mermaid
sequenceDiagram
    actor O as Operador
    participant UI as Intranet lifecycle
    participant G as LegacyUsocLifecycleGuard
    participant API as API USOC
    participant P as UsocLifecyclePlanService
    participant E as UsocCancellationExecutionService
    participant X as UsocLifecycleExecutionRepository
    participant F as Rectification/Refund services
    participant L as Legacy baixa

    O->>UI: Confirma baixa
    UI->>G: inspect/plan(cancellation)
    G->>API: lifecycle_guard + lifecycle_plan
    API->>P: pla per alumne i entitat
    P-->>UI: max_refundable + acció per pagador
    O->>UI: Decisions fiscal/econòmica
    UI->>API: execute_cancellation + requestId
    API->>E: execute(...)
    E->>X: REQUESTED + hash de payload
    E->>F: Rectificativa/refund/defer per pagador
    E->>X: COMPLETED
    API-->>UI: checkpoint complet
    UI->>G: completedCancellationExecution(...)
    G-->>UI: COMPLETED acreditat
    UI->>L: Executa baixa legacy una vegada
```

**Estat:** IMPLEMENTAT · PROVAT EN CI HISTÒRICA · E2E navegador/preproducció pendent.

## 8. ACTUAL — canvi de curs USOC a `main`

```mermaid
sequenceDiagram
    actor O as Operador
    participant UI as Intranet canvi curs
    participant G as LegacyUsocLifecycleGuard
    participant API as API USOC
    participant P as UsocLifecyclePlanService
    participant L as Legacy

    O->>UI: Intenta canvi de curs
    UI->>UI: POST + CSRF + same-origin + permís
    UI->>G: assertMayUseLegacyMutation(course_change)
    G->>API: lifecycle_guard
    API->>P: Comprova expedient/evidència USOC

    alt no és USOC o no requereix orquestració
        G-->>UI: allowed=true
        UI->>L: Flux genèric SIF/legacy
    else USOC amb expedient/evidència fiscal
        G-->>UI: 409 fail-closed
        UI-->>O: Cal orquestrador específic USOC
    end
```

**Estat real:** el canvi de curs USOC està **protegit**, però no executat end-to-end per un orquestrador específic UC-013 a `main`.

## 9. BRANCA PR #223 / FINAL — canvi de curs USOC executable

Aquest diagrama és **FINAL respecte de `main`** i està implementat a la branca del PR #223; resta acreditar-lo amb CI/preproducció.

```mermaid
sequenceDiagram
    actor O as Operador
    participant UI as Intranet
    participant PR as Pricing resolver
    participant PRE as Preview USOC
    participant PREP as Preparation
    participant L as Legacy · materialització/marcador
    participant BIND as Binding SIF
    participant LEG as Handoff legacy
    participant EXE as Executor SIF
    participant F as Factures/rectificatives
    participant M as Moviments de fons

    O->>UI: Selecciona curs destí
    UI->>PR: Recalcular preu server-side destí
    PR-->>UI: standard/student/entity/fee
    UI->>PRE: Preview per pagador
    PRE-->>UI: compensable / pendent / excés
    O->>UI: Confirma
    UI->>PREP: prepare(requestId,payload)
    PREP-->>UI: REQUESTED
    UI->>L: Materialitza una sola vegada amb marcador SIF-USOC-CC i IDPAG destí separat
    alt resposta perduda / retry
        UI->>L: Recupera matrícula destí pel marcador determinista
    end
    UI->>BIND: Bind ID_INSC+IDPAG destí ↔ execució
    UI->>LEG: Verifica estat legacy real i confirma LEGACY_COMPLETED
    LEG-->>UI: LEGACY_COMPLETED verificat
    UI->>EXE: Executa efectes SIF
    EXE->>F: Rectificar origen / reemetre destí per pagador
    EXE->>M: Compensar fons reals per pagador
    EXE-->>UI: COMPLETED o REVIEW_REQUIRED
```

### Invariants FINAL

- cap import monetari confiat des del navegador;
- pricing del destí resolt server-side;
- alumne i entitat es recalculen separadament;
- cap refund supera el net real cobrat del pagador;
- cap `PAGAMENT` legacy es copia com a moviment real;
- retry amb mateix `requestId` no duplica efectes;
- payload divergent amb mateix `requestId` → conflicte;
- fallada parcial → estat durable recuperable;
- excés → follow-up explícit, mai saldo implícit.

## 10. FINAL — preproducció multi-host

```mermaid
sequenceDiagram
    actor O as Operador QA
    participant S as Preflight SIF
    participant I as Preflight intranet
    participant C as Comparador
    participant B as Navegador

    O->>S: Executa preflight SIF
    S-->>O: JSON SIF + SHA + timestamp
    O->>I: Executa preflight al runtime intranet-pre
    I-->>O: JSON intranet + host/path/key-id/rols/flag
    O->>C: Compara dos JSON
    C-->>O: compatible=true
    O->>B: E2E navegador UC-013
```

## 11. Estat

- **DOCUMENTAT:** completades les seqüències ACTUAL/FINAL separades.
- **IMPLEMENTAT A MAIN:** sol·licitud, validació durable, doble factura, cobrament, conciliació, UI/API, guard/planner i baixa.
- **VERIFICAT:** contrast estàtic amb `main`.
- **IMPLEMENTAT AL PR #223:** canvi de curs USOC executiu, precisió monetària exacta, recovery sobre mateixa matrícula, marcador acadèmic, outbox i preflight runtime/cross-host.
- **PENDENT:** CI executable i E2E navegador/preproducció.
