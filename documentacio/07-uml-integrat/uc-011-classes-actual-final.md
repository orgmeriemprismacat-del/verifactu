# UC-011 · Diagrames de classes ACTUAL / FINAL

## 1. ACTUAL abans de l'auditoria

~~~mermaid
classDiagram
direction LR
class HistoricalInvoiceMigrationService
class HistoricalInvoicePayloadBuilder
class HistoricalInvoiceMigrationRepository
class TransactionRunner
class UuidGenerator

HistoricalInvoicePayloadBuilderFactory --> HistoricalInvoicePayloadBuilder
HistoricalInvoiceMigrationService --> HistoricalInvoicePayloadBuilder
HistoricalInvoiceMigrationService --> TransactionRunner
HistoricalInvoiceMigrationService --> HistoricalInvoiceMigrationRepository
HistoricalInvoiceMigrationRepository --> UuidGenerator
HistoricalInvoiceInventoryService --> PrivateDocumentStore
HistoricalInvoiceDocumentCustodyService --> PrivateDocumentStore
HistoricalInvoiceDocumentCustodyService --> OperationalEventRepository
HistoricalInvoiceDocumentCustodyService --> SifAuditEventRepository
HistoricalInvoiceCandidatePreflightService --> HistoricalInvoicePayloadBuilder
HistoricalInvoiceCandidatePreflightService --> HistoricalInvoiceMigrationPreflight
HistoricalInvoiceProductionGate ..> HistoricalInvoicePayloadBuilderFactory : emissor configurat
InternalApiAuthenticator --> InternalApiRequestRepository : anti-replay
~~~

**Limitacions de l'ACTUAL original:** reús per clau sense contrast material, data original amb default, visibilitat permissiva, sense preflight i sense auditoria operativa.

## 2. FINAL implementat · tall 08/10/2026

~~~mermaid
classDiagram
direction LR
class HistoricalInvoiceMigrationService {
 +importHistoricalInvoice(input) array
 -appendAudit(db,payload,result) array
}
class HistoricalInvoicePayloadBuilderFactory {
 +fromConfig(config) HistoricalInvoicePayloadBuilder
}
class HistoricalInvoicePayloadBuilder {
 +build(input) array
 -assertSeriesTypeConsistency(series,type) void
 -assertIssueYearConsistency(year,issueDate) void
 -assertTotalsMatchLines(totals,lines) void
}
class HistoricalInvoiceMigrationPreflight {
 +assertSafe(db,payload) void
}
class HistoricalInvoiceMigrationRepository {
 +importHistoricalInvoice(db,payload) array
 +findByIdempotencyKey(db,key,forUpdate) array
}
class HistoricalInvoiceLegacyCoverageRepository {
 +claim(db,legacyId,uuid,idempotencyKey) void
 +findClaim(db,legacyId) array
}
class InvoiceBeforePaymentCoverageRepository {
 +claim(db,relations,uuid,idempotencyKey) void
 +findClaims(db,relations) array
}
class HistoricalInvoiceInventoryService
class HistoricalInvoiceDocumentCustodyService
class PrivateDocumentStore
class HistoricalInvoiceCandidatePreflightService
class HistoricalInvoiceProductionGate
class InternalApiAuthenticator
class InternalApiRequestRepository
class PayloadIdempotencyValidator {
 +calculateHash(payload) string
 +assertMatches(payload,storedHash) void
}
class OperationalEventRepository {
 +append(db,event) string
}
class SifAuditEventRepository {
 +append(db,event) string
}
class TransactionRunner
class UuidGenerator

HistoricalInvoiceMigrationService --> HistoricalInvoicePayloadBuilder
HistoricalInvoiceMigrationService --> HistoricalInvoiceMigrationPreflight
HistoricalInvoiceMigrationService --> HistoricalInvoiceMigrationRepository
HistoricalInvoiceMigrationService --> HistoricalInvoiceLegacyCoverageRepository
HistoricalInvoiceMigrationService --> InvoiceBeforePaymentCoverageRepository
HistoricalInvoiceMigrationService --> OperationalEventRepository
HistoricalInvoiceMigrationService --> SifAuditEventRepository
HistoricalInvoiceMigrationService --> TransactionRunner
HistoricalInvoiceMigrationRepository --> PayloadIdempotencyValidator
HistoricalInvoiceMigrationRepository --> UuidGenerator
~~~

## 3. Superfície llegada ACTUAL

~~~mermaid
classDiagram
direction LR
class alumnes_factura_js
class sifFactures_php
class SifInternalApiClient
class SifLegacyInvoiceMutationGuard
class LegacyInvoiceMutationAuthorization
class Intranet

alumnes_factura_js --> sifFactures_php : consulta SIF-first
sifFactures_php --> SifInternalApiClient
SifLegacyInvoiceMutationGuard --> SifInternalApiClient : comprovar govern SIF
LegacyInvoiceMutationAuthorization --> SifLegacyInvoiceMutationGuard
SifLegacyInvoiceMutationGuard --> Intranet : permet/bloqueja llegat
~~~

Aquesta superfície no executa UC-011; només consulta i governa el cut-over.

## 4. FINAL productiu encara pendent

El canal productiu UC-011 ja disposa de boundary tècnic fail-closed (HMAC + anti-replay + rol + production gate privat), però continua deshabilitat fins a evidència real.

Continuen fora de tancament:
- suport multiemissor transversal (UC-011 adopta single issuer);
- configuració i gate real de producció;
- execució/evidència real d'inventari, custòdia i cut-over a `sif_pre`;
- reconciliació material completa del lot.

## 5. Estat

El FINAL de codi incorpora validació fiscal fail-closed, preflight, auditoria, inventari read-only i custòdia privada. El FINAL productiu continua pendent per model multiemissor/canal productiu i evidència d'entorn.
