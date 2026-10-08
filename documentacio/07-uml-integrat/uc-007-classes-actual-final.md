# UC-007 · Diagrames de classes ACTUAL / FINAL

## 1. ACTUAL — convivència

```mermaid
classDiagram
direction LR
class BrowserInvoicePage {
  +search()
  +view(uuid)
  +download(documentId)
}
class BrowserStudentPage {
  +viewByEnrollment(id)
  +legacyFallback(id)
}
class SifFacturesBridge {
  +view()
  +search()
  +view_by_enrollment()
}
class SifInternalApiClient {
  +viewInvoice()
  +searchInvoices()
}
class InternalApiAuthenticator {
  +authenticate()
}
class InvoiceQueryGateway {
  +view()
  +search()
}
class InternalInvoiceScopeResolver {
  +resolve(actor)
}
class InvoiceQueryService {
  +view(actor, uuid)
  +search(actor, criteria, limit)
}
class ResolvedInvoiceVisibilityPolicy {
  +canView()
  +project()
}
class InvoiceReadRepository {
  +findByUuid()
  +search()
  +findLines()
  +findRelations()
  +findRectifications()
  +findPayments()
  +latestFiscalRecord()
  +findDocumentMetadata()
}
class SifDocumentBridge {
  +download(documentId)
}
class InvoiceDocumentAccessService {
  +download(actor, documentId)
}
class PrivateDocumentStore {
  +readVerified(path, hash)
}
class FiscalDocumentAccessRepository {
  +append(event)
}
class LegacyInvoiceReadContext
class SifLegacyInvoiceMutationGuard

BrowserInvoicePage --> SifFacturesBridge
BrowserStudentPage --> SifFacturesBridge
SifFacturesBridge --> SifInternalApiClient
SifInternalApiClient --> InternalApiAuthenticator : HMAC boundary
InternalApiAuthenticator --> InvoiceQueryGateway
InvoiceQueryGateway --> InternalInvoiceScopeResolver
InvoiceQueryGateway --> InvoiceQueryService
InvoiceQueryService --> ResolvedInvoiceVisibilityPolicy
InvoiceQueryService --> InvoiceReadRepository
BrowserInvoicePage --> SifDocumentBridge
BrowserStudentPage --> SifDocumentBridge
SifDocumentBridge --> InvoiceDocumentAccessService
InvoiceDocumentAccessService --> PrivateDocumentStore
InvoiceDocumentAccessService --> FiscalDocumentAccessRepository
BrowserStudentPage ..> LegacyInvoiceReadContext : NO_SIF/flag
LegacyInvoiceReadContext ..> SifLegacyInvoiceMutationGuard
```

## 2. FINAL — frontera estable

```mermaid
classDiagram
direction LR
class InvoiceQueryPort {
  <<application>>
  +search(actor, criteria)
  +view(actor, uuid)
}
class InvoiceVisibilityPolicy {
  <<authorization>>
  +canView(actor, invoice, relations)
  +project(actor, view)
}
class InvoiceReadRepository {
  <<read model>>
}
class DocumentAccessPort {
  <<UC-080>>
  +download(actor, documentId)
}
class DocumentAuthorizationPolicy
class PrivateDocumentStore
class AccessAuditRepository
class InternalIntranetAdapter {
  <<adapter>>
}
class ExternalActorAdapter {
  <<future UC-102/126>>
}

InternalIntranetAdapter --> InvoiceQueryPort
ExternalActorAdapter --> InvoiceQueryPort
InvoiceQueryPort --> InvoiceVisibilityPolicy
InvoiceQueryPort --> InvoiceReadRepository
InternalIntranetAdapter --> DocumentAccessPort
ExternalActorAdapter --> DocumentAccessPort
DocumentAccessPort --> DocumentAuthorizationPolicy
DocumentAccessPort --> PrivateDocumentStore
DocumentAccessPort --> AccessAuditRepository
```

## 3. ACTUAL — frontera intranet/llegat detallada

```mermaid
classDiagram
direction LR
class AlumnesFacturaJs {
  +uc007SifSearch()
  +cercarFacturesLlegat()
  +mostraLlistatUsuaris()
  +cercarUSuari()
  +mostrarModalConsultaInformacio()
  +mostrarModalPrevisualitzaFactura()
}
class AlumnesMostrarAlumneJs {
  +viewByEnrollment()
  +mostrarModalConsultaFacturaLlegat()
}
class LegacyInvoiceReadContext {
  +open()
  +persist()
}
class LegacyInvoiceReadAuthorization {
  +assertCanView()
}
class LegacyInvoiceMutationAuthorization {
  +assertCanEdit()
  +assertSameOrigin()
}
class SifAuthenticatedActor {
  +fromUser()
}
class SifLegacyInvoiceMutationGuard {
  +assertLegacyMutationAllowed()
  +assertLegacyEnrollmentAllowed()
  +assertLegacyRelationAllowed()
}
class Intranet {
  +buscarUsuaris_Factures()
  +mostrarTaulaUsuaris2_Alumnes()
  +mostrarTotesFacturesUsuari_Factures()
  +modalConsultaInformacio_Factures()
  +modalPrevisualitzaFactura_Factures()
  +generaFactura(factura,descarrega,marcaGenerada)
  +guardarDadesFactura_Factures()
}
class SifFacturesBridge
class SifDocumentBridge

AlumnesFacturaJs --> SifFacturesBridge
AlumnesFacturaJs --> LegacyInvoiceReadContext : fallback
AlumnesMostrarAlumneJs --> SifFacturesBridge
AlumnesMostrarAlumneJs --> LegacyInvoiceReadContext : NO_SIF
LegacyInvoiceReadContext --> LegacyInvoiceReadAuthorization
LegacyInvoiceReadContext --> Intranet
SifFacturesBridge --> SifAuthenticatedActor
SifDocumentBridge --> SifAuthenticatedActor
LegacyInvoiceReadContext ..> LegacyInvoiceMutationAuthorization : POST protected reads/writes
LegacyInvoiceReadContext ..> SifLegacyInvoiceMutationGuard : no legacy path for SIF-owned invoice
SifLegacyInvoiceMutationGuard --> SifAuthenticatedActor
```

## 4. Mapatge de classes per superfície/apartat

| Superfície/apartat | Classes/adaptadors principals |
| --- | --- |
| F01 càrrega/rol | `comprovarSessio.php`, `LegacyInvoiceReadContext`, `LegacyInvoiceReadAuthorization`, `SifAuthenticatedActor`, `InternalInvoiceScopeResolver` |
| F02 cerca | `alumnes-factura.js`, `sifFactures.php`, `InvoiceQueryGateway`, `InvoiceQueryService`, `InvoiceQueryCriteriaValidator`, fallback `Intranet::buscarUsuaris_Factures` |
| F03 selector | `alumnes-factura.js`, `mostrarTaulaUsuaris2.php`, `Intranet::mostrarTaulaUsuaris2_Alumnes` |
| F04 llistat | `InvoiceQueryService` / fallback `Intranet::mostrarTotesFacturesUsuari_Factures` |
| F05 detall | `InvoiceQueryService::view` / fallback `Intranet::modalConsultaInformacio_Factures` + guard |
| F06 preview | metadata `InvoiceReadRepository` + UC-080 / fallback `Intranet::generaFactura(...,false)` |
| F07 download | `sifDocument.php`, `InvoiceDocumentAccessService`, `PrivateDocumentStore`, `FiscalDocumentAccessRepository`; fallback `generaFactura(...,true,false)` |
| AL-16/17/18 | `alumnes-mostrar-alumne.js`, `sifFactures.php`, `SifDocumentBridge`, fallback llegat |

## 5. Decisions

- `InvoiceQueryService` mai serveix bytes.
- `InvoiceDocumentAccessService` mai genera una factura/document fiscal nou.
- La política de lectura no rep scope fiable del navegador.
- El fallback llegat no forma part del model FINAL.
- Els adaptadors externs d'alumne/empresa requereixen política per recurs pròpia; el scope intern “all + projection” és exclusiu d'actors interns autoritzats.


## 6. Reconciliació de classes amb `main` — 2026-10-08

El model anterior continua sent vàlid com a columna vertebral, però el `main` actual incorpora relacions resoltes de rectificatives i una UI econòmica adjacent UC-042. El diagrama següent és el complement canònic per al tall actual.

### 6.1. ACTUAL — read model amb relacions resoltes i fronteres adjacents

```mermaid
classDiagram
direction LR

class InvoiceReadRepository {
  +findByUuid()
  +search()
  +findRelations()
  +findResolvedRelations()
  +findRectifications()
  +findPayments()
  +latestFiscalRecord()
  +findDocumentMetadata()
}

class InvoiceQueryService {
  +view(actor, uuid)
  +search(actor, criteria, limit)
  -buildView()
  -classifyInvoice()
}

class ResolvedInvoiceVisibilityPolicy {
  +canView()
  +project()
}

class InvoiceQueryGateway {
  +view()
  +search()
}

class InternalInvoiceScopeResolver {
  +resolve(actor)
  +invoice_scope_role
}

class BrowserInvoicePage {
  +search()
  +view(uuid)
  +openRelatedInvoice(uuid)
  +download(documentId)
}

class BrowserStudentPage {
  +viewByEnrollment(id)
  +legacyFallback(id)
}

class StudentEconomicUiUc042 {
  +renderEconomicPosition()
  +downloadDocument(documentId)
}

class InvoiceDocumentAccessService {
  +download(actor, documentId)
}

class PrivateDocumentStore {
  +readVerified(path, hash)
}

class FiscalDocumentAccessRepository {
  +append(event)
}

InvoiceQueryGateway --> InternalInvoiceScopeResolver
InvoiceQueryGateway --> InvoiceQueryService
InvoiceQueryService --> ResolvedInvoiceVisibilityPolicy
InvoiceQueryService --> InvoiceReadRepository : direct + resolved relations
InvoiceReadRepository --> InvoiceReadRepository : rectifiedAncestorUuids()
BrowserInvoicePage --> InvoiceQueryGateway : via intranet/HMAC adapters
BrowserStudentPage --> InvoiceQueryGateway : view_by_enrollment
BrowserInvoicePage --> InvoiceDocumentAccessService : via UC-080 adapters
BrowserStudentPage --> InvoiceDocumentAccessService : via UC-080 adapters
StudentEconomicUiUc042 --> InvoiceDocumentAccessService : adjacent read-only document access
InvoiceDocumentAccessService --> PrivateDocumentStore
InvoiceDocumentAccessService --> FiscalDocumentAccessRepository
StudentEconomicUiUc042 ..> BrowserStudentPage : does not intercept .cns-factura
```

### 6.2. Semàntica de `findResolvedRelations()`

`InvoiceReadRepository::findResolvedRelations()` retorna:

- relacions directes amb `RELATION_RESOLUTION=DIRECT`;
- relacions heretades de **tots els ancestres rectificats** quan la factura consultada és rectificativa, amb `RELATION_RESOLUTION=RECTIFIED_ORIGIN`; la resolució recorre `factura_rectificacio` fins a l'original arrel i talla cicles amb un conjunt de UUID ja visitats.

La resolució és de **lectura**. No duplica físicament `fact_rels` ni converteix `VISIBLE_ALUMNE` en autorització.

### 6.3. Classificació del read model

`InvoiceQueryService` projecta, entre altres, aquests flags:

- `is_before_payment`;
- `is_rectificative`;
- `is_rectified_original`;
- `is_historical`.

Aquests flags pertanyen a la projecció del UC-007 i no representen cap mutació.

### 6.4. Frontera UC-007 ↔ UC-005/074

```mermaid
classDiagram
direction LR
class InvoiceQueryService {
  <<UC-007 read-only>>
}
class FiscalCorrectionDecision {
  <<UC-074>>
}
class ManualRectificationService {
  <<UC-005>>
}
InvoiceQueryService ..> FiscalCorrectionDecision : exposes eligible decision metadata
FiscalCorrectionDecision --> ManualRectificationService : explicit gated action
```

La presència de metadata/acció UC-005 a la UI no canvia la responsabilitat del UC-007: la consulta continua sense UPDATE directe de factura emesa.

### 6.5. Estat documental

**DOCUMENTAT:** sí.  
**IMPLEMENTAT:** sí a la branca de tancament del **PR #219**; pendent de merge a `main`.  
**VERIFICAT:** estàticament i amb tests específics de query/boundary.  
**PENDENT:** E2E/preproducció i CI del head d'entrega.
