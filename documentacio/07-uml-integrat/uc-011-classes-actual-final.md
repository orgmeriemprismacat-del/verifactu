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
HistoricalInvoiceReconciliationEvidenceVerifier --> HistoricalInvoiceMaterialEvidenceVerifier : verifica fitxer exacte + items
~~~

**Limitacions de l'ACTUAL original:** reús per clau sense contrast material, data original amb default, visibilitat permissiva, sense preflight, sense claim únic de l'origen, sense auditoria operativa i sense governança productiva.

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
class HistoricalInvoiceMaterialEvidenceVerifier
class HistoricalInvoiceDocumentCustodyService
class PrivateDocumentStore
class HistoricalInvoiceCandidatePreflightService
class HistoricalInvoicePreflightEvidenceVerifier
class HistoricalInvoiceProductionGate
class HistoricalInvoiceCustodyProductionGate
class HistoricalInvoiceReconciliationEvidenceVerifier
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

El canal productiu UC-011 ja disposa de boundary tècnic fail-closed (HMAC + anti-replay + rol + evidència privada de `sif_pre` + production gate privat), però continua deshabilitat fins a configuració i evidència real.

Continuen fora de tancament:
- suport multiemissor transversal (UC-011 adopta single issuer);
- configuració i gate real de producció;
- execució/evidència real d'inventari, custòdia i cut-over a `sif_pre`;
- reconciliació material completa del lot.

## 5. Estat

El FINAL de codi incorpora validació fiscal fail-closed, preflight per candidat, auditoria, inventari read-only, custòdia privada, single-issuer explícit, canals productius governats d'importació/custòdia i verificador final de reconciliació lligat a l'evidència material exacta. El tancament operatiu continua pendent de proves/evidències reals a `sif_pre` i de l'activació controlada del gate.
