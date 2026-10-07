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

HistoricalInvoiceMigrationService --> HistoricalInvoicePayloadBuilder
HistoricalInvoiceMigrationService --> TransactionRunner
HistoricalInvoiceMigrationService --> HistoricalInvoiceMigrationRepository
HistoricalInvoiceMigrationRepository --> UuidGenerator
HistoricalInvoiceInventoryService --> PrivateDocumentStore
HistoricalInvoiceDocumentCustodyService --> PrivateDocumentStore
HistoricalInvoiceDocumentCustodyService --> OperationalEventRepository
HistoricalInvoiceDocumentCustodyService --> SifAuditEventRepository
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

Components encara no implementats com a bloc productiu:

- model multiemissor;
- canal productiu autenticat/autoritzat;
- decisió transversal de model multiemissor;
- execució/evidència real d'inventari, custòdia i cut-over a `sif_pre`.

## 5. Estat

El FINAL de codi incorpora validació fiscal fail-closed, preflight, auditoria, inventari read-only i custòdia privada. El FINAL productiu continua pendent per model multiemissor/canal productiu i evidència d'entorn.
