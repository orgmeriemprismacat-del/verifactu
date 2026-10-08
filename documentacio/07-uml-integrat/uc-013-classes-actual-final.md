# UC-013 · Classes ACTUAL / FINAL — Orquestrar la doble facturació USOC

**Data de revalidació:** 08/10/2026  
**Base:** `main` actual  
**Criteri:** ACTUAL = codi executable present a `main`. BRANCA = implementació reconciliada al PR #223. FINAL = arquitectura objectiu. Un element del PR no es declara integrat a `main` fins al merge.

## 1. Classes ACTUAL — web i intranet legacy

```mermaid
classDiagram
direction LR

class PaginaDescomptesUsoc {
  +mostrarPagina()
  +__getContentPage()
  +__getSection()
}

class InscripcioCursAfiliat {
  +mostrar()
  +mostrarSelect()
}

class Intranet {
  +sendMsgValidatCurosDescomptes()
  +realitzarCanviCurs_modalCanviCurs()
}

class LegacyDiscountValidationLookup {
  +isUsoc(idInsc)
  +enrollment(idInsc)
}

class LegacyUsocLifecycleGuard {
  +inspect(user,idInsc,operation)
  +plan(user,idInsc,operation)
  +completedCancellationExecution(user,idInsc,requestId)
  +assertMayUseLegacyMutation(user,idInsc,operation,completedRequestId)
}

class SifAuthenticatedActor {
  +fromUser(user)
}

class SifInternalUsocClient {
  +viewCase()
  +issueEntityInvoice()
  +registerEntityPayment()
  +lifecycleGuard()
  +lifecyclePlan()
  +beginValidationDecision()
  +completeValidationDecision()
  +executeCancellation()
  +cancellationExecutionStatus()
  +reconcile()
}

PaginaDescomptesUsoc --> InscripcioCursAfiliat : informa / deriva
Intranet --> LegacyDiscountValidationLookup
Intranet --> SifInternalUsocClient
LegacyUsocLifecycleGuard --> LegacyDiscountValidationLookup
LegacyUsocLifecycleGuard --> SifAuthenticatedActor
LegacyUsocLifecycleGuard --> SifInternalUsocClient
```

### Responsabilitats observades

- `PaginaDescomptesUsoc.php`: publica la regla comercial USOC vigent a la web i mostra els preus/descomptes.
- `InscripcioCursAfiliat.php` + `enviarInscripcioAfiliat.php`: recullen la sol·licitud, reserven `IDPAG`, creen la inscripció amb `TIPUS_DESC=4` i deixen `VALID_DESC` pendent.
- `sendMsgValidatCurosDescomptes.php`: valida/denega amb POST, CSRF, permís d'edició i `requestId`; per USOC aplica protocol durable SIF abans/després de la mutació legacy.
- `LegacyUsocLifecycleGuard`: bloqueja fail-closed canvi de curs/baixa quan existeix expedient o evidència fiscal USOC que requereix orquestració.
- `SifInternalUsocClient`: únic pont servidor-servidor d'intranet cap a l'API interna USOC signada.

## 2. Classes ACTUAL — nucli SIF USOC

```mermaid
classDiagram
direction TB

class LegacyUsocInvoicePayloadBuilder {
  +buildStudentPayload(snapshot)
  +buildEntityPayload(snapshot,input)
}

class RedsysUsocInvoiceService {
  +issueFromIntentSnapshot(db,dsOrder,snapshot)
  +issueStudentFromValidatedNotification(...)
}

class UsocEntityInvoiceService {
  +issueEntityFromExplicitInput(sifDb,legacyDb,input)
}

class UsocFinancingCaseRepository {
  +recordStudentInvoice(...)
  +requireForEntityInvoice(...)
  +recordEntityInvoice(...)
  +updateReconciliation(...)
  +findByInscriptionAndIdpag(...)
}

class UsocStudentInvoiceLinkRepository {
  +assertMatches(...)
}

class UsocEntityPaymentService {
  +registerByEntityInvoiceUuid(...)
}

class UsocCaseReconciler {
  +reconcile(db,idInsc,idpag)
}

class UsocValidationDecisionService {
  +begin(...)
  +complete(...)
}

class UsocValidationDecisionRepository {
  +begin(...)
  +markCommitted(...)
  +markReviewRequired(...)
  +findRequested(...)
}

class UsocLifecycleGuardService {
  +check(db,idInsc,idpag,operation)
}

class UsocLifecyclePlanService {
  +plan(db,idInsc,idpag,operation)
}

class UsocCancellationExecutionService {
  +execute(...)
}

class UsocLifecycleExecutionRepository {
  +begin(...)
  +complete(...)
  +markReviewRequired(...)
  +findByRequestId(...)
}

class InvoiceService
class PaymentService
class ManualRectificationService
class ManualRefundService

RedsysUsocInvoiceService --> LegacyUsocInvoicePayloadBuilder
RedsysUsocInvoiceService --> InvoiceService
RedsysUsocInvoiceService --> UsocFinancingCaseRepository

UsocEntityInvoiceService --> LegacyUsocInvoicePayloadBuilder
UsocEntityInvoiceService --> UsocStudentInvoiceLinkRepository
UsocEntityInvoiceService --> UsocFinancingCaseRepository
UsocEntityInvoiceService --> InvoiceService

UsocEntityPaymentService --> PaymentService
UsocEntityPaymentService --> UsocCaseReconciler
UsocCaseReconciler --> UsocFinancingCaseRepository

UsocValidationDecisionService --> UsocValidationDecisionRepository

UsocLifecycleGuardService --> UsocFinancingCaseRepository
UsocLifecyclePlanService --> UsocLifecycleGuardService
UsocLifecyclePlanService --> UsocFinancingCaseRepository

UsocCancellationExecutionService --> UsocLifecyclePlanService
UsocCancellationExecutionService --> UsocLifecycleExecutionRepository
UsocCancellationExecutionService --> ManualRectificationService
UsocCancellationExecutionService --> ManualRefundService
```

## 3. Persistència ACTUAL

```mermaid
erDiagram
    INSCRIPCIONS ||--o{ FACT_RELS : "ID_INSC"
    FACTURA ||--o{ FACT_RELS : "UUID_FACTURA"
    FACTURA ||--o{ PAYMENT_ALLOCATION : "UUID_FACTURA"
    PAYMENT_TRANSACTION ||--o{ PAYMENT_ALLOCATION : "UUID_PAYMENT"

    USOC_FINANCING_CASE {
        string UUID_CASE
        int ID_INSC
        int IDPAG
        string UUID_STUDENT_INVOICE
        string UUID_ENTITY_INVOICE
        decimal STUDENT_AMOUNT
        decimal ENTITY_AMOUNT
        string STUDENT_PAYMENT_STATUS
        string ENTITY_PAYMENT_STATUS
        string STATUS
        string CORRELATION_ID
    }

    USOC_VALIDATION_DECISION {
        string UUID_DECISION
        string REQUEST_ID
        int ID_INSC
        int DESIRED_VALID_DESC
        string STATE
        string ACTOR_ID
    }

    USOC_LIFECYCLE_EXECUTION {
        string UUID_EXECUTION
        string REQUEST_ID
        int ID_INSC
        int IDPAG
        string OPERATION
        string STATE
        string REQUEST_HASH
    }

    INSCRIPCIONS ||--o| USOC_FINANCING_CASE : "ID_INSC + IDPAG"
    INSCRIPCIONS ||--o{ USOC_VALIDATION_DECISION : "ID_INSC"
    INSCRIPCIONS ||--o{ USOC_LIFECYCLE_EXECUTION : "ID_INSC + IDPAG"
```

### Invariants ACTUAL

1. La part alumne i la part entitat són factures independents.
2. `ID_INSC + IDPAG` identifica l'expedient financer USOC.
3. La factura d'entitat no es pot emetre sense checkpoint de la factura alumne.
4. El cobrament de l'entitat no es pot atribuir a la factura alumne.
5. El lifecycle USOC separa sempre els dos pagadors.
6. Una baixa no pot retornar més diners dels realment cobrats a cada pagador.
7. A `main`, el canvi de curs USOC amb expedient fiscal queda bloquejat; al PR #223 existeix l’orquestrador específic reconciliat amb checkpoint, marcador legacy, IDPAG destí separat, binding, handoff i executor.

## 4. Diferència ACTUAL → FINAL

| Responsabilitat | ACTUAL a `main` | FINAL d'entrega |
| --- | --- | --- |
| Sol·licitud USOC | Implementada | Mantenir |
| Validació durable | Implementada | Mantenir |
| Factura alumne | Implementada | Mantenir |
| Checkpoint financer | Implementat | Mantenir |
| Factura entitat | Implementada | Mantenir |
| Cobrament entitat | Implementat | Mantenir i garantir reconciliació |
| Conciliació | Implementada en ruta USOC | Integrar/garantir també si el cobrament entra per ruta genèrica |
| UI intranet | Implementada | Preflight runtime + E2E real |
| Baixa USOC | Implementada | E2E navegador/preproducció |
| Canvi de curs USOC | `main`: guard + planner + fail-closed · PR #223: orquestrador específic implementat | Merge + CI/preproducció/E2E abans de considerar-lo ACTUAL |
| Imports | Diversos `float` + `number_format` | Decimal exacte en cèntims, sense arrodoniment silenciós |
| Curs gratuït | Rebutjat | Decisió funcional/fiscal explícita |
| Part entitat 0 | Fora del contracte actual | Decisió explícita |
| EXEMPT/E1 | Builder fix | Validació fiscal aprovada |
| Preflight | SIF | SIF + runtime intranet + compatibilitat cross-host |
| Assets preproducció | Alguns absoluts a producció | Same-origin per a superfícies UC-013 |

## 5. Classes FINAL del canvi de curs USOC · implementades al PR #223

Aquest bloc continua sent **FINAL respecte de `main`**, però les classes indicades existeixen ja a la branca del PR #223. La seva verificació d’execució final continua pendent.

```mermaid
classDiagram
direction TB

class UsocCourseChangeTargetResolver {
  <<FINAL>>
  +resolve(...)
}

class UsocCourseChangeFundPlanService {
  <<FINAL>>
  +plan(...)
}

class UsocCourseChangePreviewService {
  <<FINAL>>
  +preview(...)
}

class UsocCourseChangeExecutionPreparationService {
  <<FINAL>>
  +prepare(...)
}

class UsocCourseChangeDestinationBindingService {
  <<FINAL>>
  +bind(...)
}

class UsocCourseChangeLegacyHandoffService {
  <<FINAL>>
  +reconcileLegacy(...)
}

class UsocCourseChangeExecutionService {
  <<FINAL>>
  +execute(...)
}

class DecimalAmount {
  <<FINAL>>
  +parse(value)
  +format(cents)
}

UsocCourseChangePreviewService --> UsocCourseChangeTargetResolver
UsocCourseChangePreviewService --> UsocCourseChangeFundPlanService
UsocCourseChangeExecutionPreparationService --> UsocCourseChangePreviewService
UsocCourseChangeDestinationBindingService --> UsocCourseChangeExecutionPreparationService
UsocCourseChangeLegacyHandoffService --> UsocCourseChangeDestinationBindingService
UsocCourseChangeExecutionService --> UsocCourseChangeLegacyHandoffService

UsocCourseChangeTargetResolver --> DecimalAmount
UsocCourseChangeFundPlanService --> DecimalAmount
UsocCourseChangeExecutionService --> DecimalAmount
```

## 6. Estat

- **DOCUMENTAT:** sí; aquest document completa la vista de classes ACTUAL/FINAL separada que faltava a `main`.
- **IMPLEMENTAT:** doble facturació, validació durable, checkpoint, cobrament/reconciliació, UI/API i baixa executable.
- **VERIFICAT:** contrastat contra les classes reals de `main` el 08/10/2026.
- **IMPLEMENTAT AL PR #223:** canvi de curs USOC executiu, aritmètica monetària exacta end-to-end, recovery legacy, outbox i preflight runtime/cross-host.
- **PENDENT D'EVIDÈNCIA:** CI executable, preflight real i E2E de preproducció abans del merge a `main`.
