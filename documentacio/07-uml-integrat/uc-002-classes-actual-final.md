# UC-002 · Classes ACTUAL / FINAL — Registrar pagament sobre factura existent

**Revalidació:** 2026-10-07  
**Tall base:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`  
**Implementació de tancament auditada:** `audit/uc-002-closeout-2026-10-07` / PR #215  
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

El ledger per inscripció queda integrat de dues formes: `InstallmentEnrollmentFundAllocationService` persisteix l’atribució d’un `INSTALLMENT_PAYMENT` amb `inscription_id` explícita; `PaymentEnrollmentFundAllocationService` persisteix plans `enrollment_allocations` deterministes derivats de les línies fiscals. Els cobraments parcials o multiinscripció no deterministes no s’executen: es deriven a UC-23/UC-105.

## 4. ACTUAL — atribució, resultat i política de rebuig

```mermaid
classDiagram
direction LR
class PaymentRegisterEndpoint
class InstallmentEnrollmentFundAllocationService {
  +allocate(db,payload,result) array
}
class PaymentEnrollmentFundAllocationService {
  +allocate(db,payload,result) array
}
class EnrollmentFundMovementRepository {
  +findExternalAllocationsForPayment(db,payment,lock) array
  +findFundAllocationsForInvoiceLine(db,line,lock) array
  +insertOrReuseExternalAllocation(db,movement) array
}
class PaymentOutcomeMapper {
  +success(result) string
  +failure(error) string
  +status(error) int
}
PaymentRegisterEndpoint --> InstallmentEnrollmentFundAllocationService : INSTALLMENT_PAYMENT
PaymentRegisterEndpoint --> PaymentEnrollmentFundAllocationService : enrollment_allocations
InstallmentEnrollmentFundAllocationService --> EnrollmentFundMovementRepository
PaymentEnrollmentFundAllocationService --> EnrollmentFundMovementRepository
PaymentRegisterEndpoint --> PaymentOutcomeMapper
```

**Política de frontera:** amb HMAC vàlida, JSON invàlid i rol denegat deixen `payment_action_event` terminal `REJECTED`. Una petició que no supera HMAC no genera event funcional de negoci perquè no hi ha actor autenticat fiable.

**Handoffs fora de l’abast UC-002:** no existeix factura → UC-001/cas d’origen; família fiscal rectificada → UC-005; excés → UC-104; repartiment o reassignació no determinista → UC-105. UC-002 només ha de detectar-los i fallar tancat, cosa que està implementada.

## 5. Estat d’entrega

| Component | Estat |
|---|---|
| Adaptador intranet → SIF | IMPLEMENTAT EN CODI |
| HMAC/replay/roles | IMPLEMENTAT EN CODI |
| PaymentActionGateway | IMPLEMENTAT EN CODI |
| Idempotència + referència externa | IMPLEMENTAT EN CODI |
| Ledger per `ID_INSC` | IMPLEMENTAT PER CASOS DETERMINISTES; FAIL-CLOSED EN AMBIGUS |
| Contracte final d’estat JSON | IMPLEMENTAT (`outcome`) |
| Auditoria de rebuigs autenticats | IMPLEMENTAT |
| Factura inexistent / draft | FORA D’ABAST; HANDOFF UC-001/origen |
| Família fiscal consolidada | FORA D’ABAST; HANDOFF UC-005 |
| CI/MySQL + E2E/preproducció | NO VERIFICAT |

## 6. Evidència d’acceptació

- `sif/scripts/preflight-uc002-payment.php`: preflight de configuració/esquema.
- `sif/scripts/verify-uc002-payment-evidence.php`: verificador read-only del moviment, assignacions, claim extern, auditoria, replay i ledger per inscripció.
- `uc-002-runbook-preproduccio.md`: casos E2E i criteri GO/NO-GO.
