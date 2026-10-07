# UC-001 · Classes ACTUAL / FINAL

**Base:** `main` reauditat fins al 2026-10-07. PR #145/#178 integrades; mapper fiscal central integrat via #186/#187; F-112 aïllat a PR #207.

## 1. ACTUAL

```mermaid
classDiagram
direction LR
class InternalApiAuthenticator { +authenticate(server,rawBody,method,path) array }
class InternalInvoiceIssueScopeResolver { +resolve(actor) array }
class InternalInvoiceIssuePayloadPolicy { +prepare(payload,actor) array }
class InvoicePayloadValidator { +validate(payload) array }
class InvoiceService { +issueInvoice(payload) array
-requiredInitialPaymentMovementDate(payment) string }
class FiscalSequenceRepository { +next(db,series,year) int }
class InvoiceRepository { +findByIdempotencyKey(db,key,forUpdate) array
+lockChainState(db) array
+createInvoiceGraph(db,payload,seq,chainState) array }
class FiscalSnapshotFactory { +freeze(payload,invoiceNumber,issuedAt) array }
class FiscalMapper { +map(snapshot) array }
class RegistrationSnapshot { +invoice(db,chain,fiscalSnapshot,generatedAt) array }
class RecordFactory { +freeze(type,header,fields,previous,generatedAt) array }
class RecordHash { +calculate(type,record) string }
class HashCalculator { +calculate(payload,previousHash) string }
class PaymentPayloadValidator { +validate(payload) array }
class PaymentRepository { +createPayment(db,payload) array }
class OperationalEventRepository { +append(db,event) string }
class SifAuditEventRepository { +append(db,event) string }
class CommercialOperationRepository { +findByIntentUuid(db,uuidIntent,forUpdate) array
+linkInvoice(db,uuidOperation,uuidFactura) void }
class OperationLineInvoiceLinkRepository { +link(db,uuidOperationLine,facturaLineId,amount) void }

InternalApiAuthenticator --> InternalInvoiceIssueScopeResolver
InternalInvoiceIssueScopeResolver --> InternalInvoiceIssuePayloadPolicy
InternalInvoiceIssuePayloadPolicy --> InvoiceService
InvoiceService --> InvoicePayloadValidator
InvoiceService --> FiscalSequenceRepository
InvoiceService --> InvoiceRepository
InvoiceService --> PaymentPayloadValidator
InvoiceService --> PaymentRepository
InvoiceService --> OperationalEventRepository
InvoiceService --> SifAuditEventRepository
InvoiceService --> CommercialOperationRepository : link opcional operació-factura
InvoiceRepository --> OperationLineInvoiceLinkRepository : línia comercial-factura
InvoiceRepository --> FiscalSnapshotFactory : congela snapshot fiscal
InvoiceRepository --> RegistrationSnapshot
RegistrationSnapshot --> FiscalMapper : única autoritat AEAT nativa
FiscalMapper --> RecordFactory
RecordFactory --> RecordHash
InvoiceRepository --> HashCalculator
```

**Límits ACTUAL:** l'autenticador acredita petició interna i anti-replay; el resolver comprova rol; la policy impedeix bypass Redsys/UC-004. El caller no pot aportar `aeat_fields`, `aeat_header` ni `aeat`: `FiscalSnapshotFactory` congela les dades fiscals i la identitat runtime, i `Aeat\\FiscalMapper` és l'única autoritat que construeix l'estructura AEAT nativa. `InvoiceService` retorna projecció d’estats, persisteix events i, si rep `uuid_operation`, enllaça l'operació comercial transaccionalment. `InvoiceRepository` persisteix `factura_registre_control` i materialitza `operation_line_invoice_link` quan existeix `uuid_operation_line`; valida que la línia pertanyi al mateix `uuid_operation` i que el seu import net coincideixi amb la línia fiscal. `HashCalculator` i `RecordHash` són empremtes diferents.

## 1.1. Frontera intranet ACTUAL relacionada

```mermaid
classDiagram
direction LR
class LegacyInvoiceMutationAuthorization {
 +assertSameOrigin()
 +assertCanEdit(user,intranet,page)
}
class SifLegacyInvoiceMutationGuard {
 +assertLegacyMutationAllowed(user,invoiceId)
 +assertLegacyEnrollmentAllowed(user,enrollmentId)
 +assertLegacyRelationAllowed(user,relation)
}
class SifInternalApiClient
class InvoiceBeforePaymentAccess
class InvoiceService

LegacyInvoiceMutationAuthorization --> SifLegacyInvoiceMutationGuard : abans de mutar llegat
SifLegacyInvoiceMutationGuard --> SifInternalApiClient : consulta cobertura SIF
InvoiceBeforePaymentAccess --> SifInternalApiClient : proxy UC-004
SifInternalApiClient --> InvoiceService : via endpoint signat
```

**Límit:** el guard de mutació llegada és executable però feature-gated; la seva presència al repositori no demostra que `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1` estigui activat a preproducció/producció.

## 1.2. Traça comercial Redsys / Alumne PrisMa ACTUAL

```mermaid
classDiagram
direction LR
class PrismaStudentCourseCheckoutService { +stageAndCreateIntent(...) array
-ensureOperationLine(...) string }
class RedsysPaymentIntentService
class RedsysInvoicePayloadBuilder { +buildFromValidatedNotification(...) array }
class LegacyCourseInvoicePayloadBuilder { +build(snapshot) array }
class CommercialOperationRepository { +findByIntentUuid(...)
+linkInvoice(...) }
class InvoiceService
class InvoiceRepository
class OperationLineInvoiceLinkRepository
class commercial_operation_line { <<table>> }
class redsys_payment_intent { <<table>> }

PrismaStudentCourseCheckoutService --> commercial_operation_line : crea/reutilitza trusted line
PrismaStudentCourseCheckoutService --> RedsysPaymentIntentService : snapshot operation/line_uuid
RedsysPaymentIntentService --> redsys_payment_intent
RedsysInvoicePayloadBuilder --> redsys_payment_intent : DS_ORDER
RedsysInvoicePayloadBuilder --> CommercialOperationRepository : UUID_INTENT -> UUID_OPERATION
LegacyCourseInvoicePayloadBuilder --> InvoiceService : uuid_operation + uuid_operation_line
InvoiceService --> CommercialOperationRepository : UUID_FACTURA
InvoiceService --> InvoiceRepository
InvoiceRepository --> OperationLineInvoiceLinkRepository
OperationLineInvoiceLinkRepository --> commercial_operation_line
```

**Cobertura ACTUAL:** aquesta cadena està implementada per checkout Alumne PrisMa. No acredita encara que pack/grup/regal/USOC/manual creïn una operació i línies comercials equivalents.

## 2. FINAL pendent

```mermaid
classDiagram
direction LR
class CommercialOperationCoverageGuard { <<PARCIAL>>
+assertIssueAllowed(operation,payload) }
class FiscalSnapshotFactory { <<IMPLEMENTAT #186>>
+freeze(payload,invoiceNumber,issuedAt) array }
class FiscalMapper { <<IMPLEMENTAT #186>>
+map(snapshot) array }
class CommercialOperationRepository { <<IMPLEMENTAT core>> }
class CommercialOperationLineFactory { <<PENDENT transversal>> }
class InvoiceService
class InvoiceRepository

CommercialOperationCoverageGuard --> InvoiceService : abans de numerar
InvoiceService --> InvoiceRepository
InvoiceRepository --> FiscalSnapshotFactory : snapshot immutable
FiscalSnapshotFactory --> FiscalMapper : mapping AEAT central
CommercialOperationLineFactory --> InvoiceService : línies comercials tots els productes
InvoiceService --> CommercialOperationRepository : operació origen
```

**No acreditat:** coverage comercial transversal, operació/línies autoritatives per tots els productes, prova AEAT real de preproducció ni desplegament. El mapper fiscal central ja no és una peça FINAL pendent.

## 3. Revalidació 03/10

`InvoiceService` exigeix ara una `movement_date` explícita i no buida per al payment inicial. Aquesta dada forma part del payload econòmic material i evita que un mateix reintent de negoci generi fingerprints diferents només pel rellotge del servidor.


## 4. Revalidació 04/10 — AEAT postcommit i invariant comercial

### 4.1. Classes ACTUAL del worker AEAT

```mermaid
classDiagram
direction LR
class FiscalQueueProcessor {
 +processNext() array
 +recoverStaleLocks(seconds,now) int
}
class FiscalQueueRepository
class AeatSubmissionAttemptRepository {
 +begin(db,item,payload) array
 +anchorEvidenceResponse(...) void
 +markStartedUncertain(...) void
 +completeUncertainFromEvidence(...) void
}
class AeatTransportInterface
class AeatEvidenceReconciliationService {
 +reconcile(queueId,attemptUuid,actor,correlation) array
}
class AeatReviewReconciliationService {
 +reconcile(queueId,attemptUuid,actor,correlation) array
}
class EvidenceStore
class EvidenceVerifier
class IncidentRepository

FiscalQueueProcessor --> FiscalQueueRepository
FiscalQueueProcessor --> AeatSubmissionAttemptRepository
FiscalQueueProcessor --> AeatTransportInterface
FiscalQueueProcessor --> IncidentRepository
AeatEvidenceReconciliationService --> AeatSubmissionAttemptRepository
AeatEvidenceReconciliationService --> EvidenceVerifier
AeatEvidenceReconciliationService --> EvidenceStore
AeatEvidenceReconciliationService --> FiscalQueueRepository
AeatReviewReconciliationService --> AeatSubmissionAttemptRepository
AeatReviewReconciliationService --> FiscalQueueRepository
```

**ACTUAL:** un resultat remot incert passa a `REVIEW/UNCERTAIN`; un resultat terminal només es consolida amb evidència ancorada. La reconciliació d'evidència verifica payload immutable, request hash, evidence id, response hash i HTTP 200 abans de tancar l'intent.

### 4.2. Invariant comercial afegida

```mermaid
classDiagram
direction LR
class InvoicePayloadValidator { +validate(payload) array }
class InvoiceRepository { -assertOperationLineMaterialization(db,payload,line,uuidLine) void }
class commercial_operation
class commercial_operation_line
class factura_linia
class operation_line_invoice_link

InvoicePayloadValidator --> InvoiceRepository : uuid_operation + uuid_operation_line
commercial_operation "1" --> "*" commercial_operation_line
InvoiceRepository --> commercial_operation_line : lock + comprova operació/import
InvoiceRepository --> factura_linia : crea línia
commercial_operation_line --> operation_line_invoice_link
factura_linia --> operation_line_invoice_link
```

La FK sola no acreditava que una línia comercial pertanyés a la mateixa operació enllaçada a la factura. F-111 corregeix aquest buit en codi; el coverage guard comercial global entre claus continua sent FINAL pendent.
