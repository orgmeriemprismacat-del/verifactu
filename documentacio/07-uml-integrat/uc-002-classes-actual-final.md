# UC-002 · Classes ACTUAL / FINAL — Registrar pagament sobre factura existent

**Revalidació:** 2026-10-07  
**Tall de codi:** `main@a26e58f4959b41bea76d11e500c77c524067a331`  
**Criteri:** ACTUAL representa només responsabilitats comprovables al repositori. FINAL només conté buits que continuen oberts.

## 1. ACTUAL — adaptador intranet i frontera SIF

```mermaid
classDiagram
direction LR
class AlumnesPagamentsJS {
  <<JavaScript>>
  +sifAjaxJson(url,payload)
  +loadWorkspace(uuid,target)
  +submitPayment(form)
}
class EfectuarPagamentEndpoint {
  <<PHP>>
  +POST JSON
  +session/same-origin/edit permission
  +reload invoice before mutation
}
class LegacyInvoiceReadContext {
  +open(page) array
  +persist(user,intranet) void
}
class LegacyInvoiceMutationAuthorization {
  +assertCanEdit(user,intranet,page) void
  +assertSameOrigin() void
}
class SifAuthenticatedActor {
  +fromUser(user) array
}
class SifPaymentWorkspace {
  +projectInvoiceView(view) array
  +decide(context,input) array
  +buildPaymentPayload(context,input,actor) array
  +buildInitialPayment(input,actor,type) array
}
class SifInternalApiClient {
  +viewInvoice(actor,roles,uuid) array
  +searchInvoices(actor,roles,criteria,limit) array
  +registerPayment(actor,roles,payload) array
  +applyCredit(actor,roles,credit,invoice,payment) array
  +issueInvoiceWithPayment(actor,roles,invoice,payment) array
}
AlumnesPagamentsJS --> EfectuarPagamentEndpoint
EfectuarPagamentEndpoint --> LegacyInvoiceReadContext
EfectuarPagamentEndpoint --> LegacyInvoiceMutationAuthorization
EfectuarPagamentEndpoint --> SifAuthenticatedActor
EfectuarPagamentEndpoint --> SifPaymentWorkspace
EfectuarPagamentEndpoint --> SifInternalApiClient
```

**Acreditat:** la mutació UC-002 ja no crida `Intranet::efectuarPagament()`. La pantalla és un adaptador sobre el SIF, genera `command_id` UUIDv4, rellegeix la factura abans de mutar i retorna JSON.

## 2. ACTUAL — autenticació, auditoria i registre econòmic

```mermaid
classDiagram
direction LR
class PaymentRegisterEndpoint {
  <<PHP API>>
  +POST only
  +authenticate signed request
  +authorize payment role
}
class InternalApiAuthenticator {
  +authenticate(server,rawBody,method,path) actor
}
class InternalApiRequestRepository {
  +claim(db,requestId,keyId,actor,roles,method,path,hash,time) void
}
class PaymentAuditContextFactory {
  +build(config,actor,payload,action) array
}
class PaymentActionGateway {
  +run(context,operation) mixed
}
class PaymentActionEventRepository {
  +append(db,event) string
}
class PaymentService {
  +registerPayment(payload,afterPersist) array
  +registerPaymentInTransaction(db,payload,afterPersist) array
}
class PaymentPayloadValidator {
  +validateIdempotencyKey(payload) string
  +validate(payload) array
}
class PaymentRepository {
  +findByIdempotencyKey(db,key,lock) array?
  +findByExternalReceipt(db,payload,lock) array?
  +createPayment(db,payload) array
}
class PaymentStatusCalculator {
  +calculate(total,charges,refunds) string
}
class PayloadIdempotencyValidator {
  +calculateHash(payload) string
  +assertMatches(payloadOrLegacy,hash) void
}
PaymentRegisterEndpoint --> InternalApiAuthenticator
InternalApiAuthenticator --> InternalApiRequestRepository
PaymentRegisterEndpoint --> PaymentAuditContextFactory
PaymentRegisterEndpoint --> PaymentActionGateway
PaymentActionGateway --> PaymentActionEventRepository
PaymentActionGateway --> PaymentService
PaymentService --> PaymentPayloadValidator
PaymentService --> PayloadIdempotencyValidator
PaymentService --> PaymentRepository
PaymentRepository --> PaymentStatusCalculator
```

### Responsabilitats ACTUAL acreditades

- HMAC, timestamp, `request_id`, actor, rols i replay guard abans d’entrar a la mutació.
- allowlist `SIF_PAYMENT_WRITE_ROLES` fail-closed.
- `PaymentActionGateway` registra `REQUESTED` i terminal `SUCCEEDED/REUSED/FAILED` al camí autoritzat.
- idempotència v1/v2 i conflicte de payload.
- deduplicació entre claus diferents per `DS_ORDER` o `reference` amb `payment_external_receipt_claim`.
- `SUM(allocations)=payment.amount`, imports positius i precisió màxima de dos decimals.
- bloqueig de factura amb `FOR UPDATE`; un CHARGE/COMPENSATION no pot superar el pendent.
- bloqueig fail-closed de cobrament a una original rectificada o factura rectificativa aïllada.
- persistència a `payment_transaction` + `payment_allocation` i recàlcul de `factura.ESTAT_COBRAMENT`.

## 3. ACTUAL — inscripcions i fluxos específics

Existeixen `EnrollmentFundMovementRepository` i serveis d’atribució específics, i els fraccionaments validen que l’`inscription_id` estigui coberta per la factura. Això **no acredita encara** que el registre genèric UC-002 generi sempre el ledger `enrollment_fund_movement` per totes les inscripcions afectades.

## 4. FINAL — només buits oberts

```mermaid
classDiagram
direction LR
class GenericEnrollmentAllocationOrchestrator {
  <<PENDENT>>
  +allocatePaymentPerEnrollment(payment,invoice,relations) array
}
class PaymentOutcomeContract {
  <<DECISIO PENDENT>>
  +mapToDeliveryStatus(result,error) string
}
class PaymentRejectionAudit {
  <<PENDENT SI UC-86 HO EXIGEIX>>
  +recordDeniedOrInvalidAttempt(context,error) void
}
class InvoicePaymentDraftProducer {
  <<PARCIAL / PENDENT PER ORIGEN>>
  +prepareServerSideDraft(origin) draft
}
class FiscalFamilyEconomicResolver {
  <<PENDENT>>
  +resolveCollectableBalance(fiscalFamily) array
}
PaymentService --> GenericEnrollmentAllocationOrchestrator : quan correspongui
PaymentRegisterEndpoint --> PaymentOutcomeContract : si s'adopta enum final
PaymentRegisterEndpoint --> PaymentRejectionAudit : rebuigs previs
EfectuarPagamentEndpoint --> InvoicePaymentDraftProducer : si no hi ha factura
SifPaymentWorkspace --> FiscalFamilyEconomicResolver : rectificacions
```

## 5. Estat d’entrega

| Component | Estat |
|---|---|
| Adaptador intranet → SIF | IMPLEMENTAT EN CODI |
| HMAC/replay/roles | IMPLEMENTAT EN CODI |
| PaymentActionGateway | IMPLEMENTAT EN CODI |
| Idempotència + referència externa | IMPLEMENTAT EN CODI |
| Ledger genèric per `ID_INSC` | PARCIAL |
| Contracte final d’estat JSON | DECISIÓ PENDENT |
| Auditoria de rebuigs previs | PENDENT SI ÉS REQUISIT |
| Draft server-side per tots els orígens | PARCIAL |
| Família fiscal consolidada | PENDENT |
| CI/MySQL + E2E/preproducció | NO VERIFICAT |
