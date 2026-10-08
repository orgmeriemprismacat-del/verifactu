# UC-005 · Diagrames de classes ACTUAL / FINAL

**Revalidació:** 2026-10-08  
**Tall:** branca `audit/uc-005-gaps-2026-10-08` sobre `main` 2026-10-07  
**Criteri:** el diagrama FINAL representa el codi executable que es vol entregar; les peces pendents queden marcades explícitament.

## 1. ACTUAL — intranet canònica

```mermaid
classDiagram
direction LR
class AlumnesFacturaPage { <<IMPLEMENTAT>> +consulta SIF read-only }
class AlumnesFacturaJS { <<IMPLEMENTAT>> +searchSif() +viewSifInvoice() +renderDecision() +previewRectification() +confirmRectification() }
class SifRectificationAccess { <<IMPLEMENTAT>> +resolve() +csrfToken() +assertCsrf() }
class IntranetRectificationProxy { <<IMPLEMENTAT>> +POST preview/confirm }
class SifInternalApiClient { <<IMPLEMENTAT>> +previewRectification() +confirmRectification() }
class InvoiceQueryService { <<IMPLEMENTAT>> +view() }
class InvoiceReadRepository { <<IMPLEMENTAT>> +latestFiscalCorrectionDecision() +findRectifications() +findResolvedRelations() }

AlumnesFacturaPage --> AlumnesFacturaJS
AlumnesFacturaJS --> IntranetRectificationProxy
IntranetRectificationProxy --> SifRectificationAccess
IntranetRectificationProxy --> SifInternalApiClient
InvoiceQueryService --> InvoiceReadRepository
InvoiceQueryService ..> AlumnesFacturaJS : JSON fiscal_correction_decision
```

**Reconciliació:** `js/alumnes-factura-sif.js` ja no és la implementació vigent. El consumidor UC-005 està integrat a `js/alumnes-factura.js`. La factura SIF continua read-only; UC-005 és una comanda separada preview/confirm, no una edició directa.

## 2. ACTUAL — command UC-005 i persistència atòmica

```mermaid
classDiagram
direction LR
class RectifyEndpoint { <<IMPLEMENTAT>> +POST preview/confirm }
class InternalApiAuthenticator { <<IMPLEMENTAT>> +authenticate() }
class InternalRectificationScopeResolver { <<IMPLEMENTAT>> +resolve() }
class FiscalCorrectionDecisionResolver { <<IMPLEMENTAT>> +resolve() }
class FiscalCorrectionDecisionGuard { <<IMPLEMENTAT>> +assertRectification() }
class FiscalCorrectionSourceFingerprint { <<IMPLEMENTAT>> +calculate(invoice,record) }
class FiscalCorrectionSourceGuard { <<IMPLEMENTAT>> +assertUsable(invoice,record) }
class FiscalRectificationTypeCompatibility { <<IMPLEMENTAT>> +assertCompatible(invoice,type) }
class RectificationCommandService { <<IMPLEMENTAT>> +preview() +confirm() }
class ManualRectificationService { <<IMPLEMENTAT>> +issueByUuid() +issueByNumVisible() }
class ManualRectificationPayloadBuilder { <<IMPLEMENTAT>> +forOriginalInvoice() }
class ManualPaymentInvoiceRepository { <<IMPLEMENTAT>> +findByUuid(forUpdate) +findLatestFiscalRecordByUuid() }
class RectificationRepository { <<IMPLEMENTAT>> +linkRectification() +markOriginalRectified() }
class InvoiceService { <<IMPLEMENTAT>> +issueInvoice(payload,beforeCommit) }
class InvoiceRepository { <<IMPLEMENTAT>> +createInvoiceGraph() }
class DocumentJobRepository { <<IMPLEMENTAT>> +enqueue() }
class SifAuditEventRepository { <<IMPLEMENTAT>> +append() }
class OperationalEventRepository { <<IMPLEMENTAT>> +append() }

RectifyEndpoint --> InternalApiAuthenticator
RectifyEndpoint --> InternalRectificationScopeResolver
RectifyEndpoint --> FiscalCorrectionDecisionResolver
FiscalCorrectionDecisionResolver --> FiscalRectificationTypeCompatibility
RectifyEndpoint --> RectificationCommandService
RectificationCommandService --> FiscalCorrectionDecisionGuard
RectificationCommandService --> ManualPaymentInvoiceRepository
RectificationCommandService --> ManualRectificationPayloadBuilder
RectificationCommandService --> ManualRectificationService
RectificationCommandService --> DocumentJobRepository
RectificationCommandService --> SifAuditEventRepository
RectificationCommandService --> OperationalEventRepository
ManualRectificationService --> ManualPaymentInvoiceRepository
ManualRectificationService --> ManualRectificationPayloadBuilder
ManualRectificationService --> InvoiceService
ManualRectificationService --> RectificationRepository
InvoiceService --> InvoiceRepository
```

### Invariants

- R + línies + registre fiscal + cua AEAT + relacions + `factura_rectificacio` + original `RECTIFIED` + jobs documentals + auditoria terminal comparteixen el mateix commit.
- L'original es rellegeix amb `FOR UPDATE` i es compara amb el snapshot abans del commit.
- La R **no hereta l'any fiscal de l'original**. El command no accepta `year` del caller i el repositori deriva l'any per defecte del timestamp d'emissió en `Europe/Madrid`.
- El navegador no decideix R1-R5 ni camps AEAT.

## 3. FINAL — autoritat fiscal única

```mermaid
classDiagram
direction LR
class ManualRectificationPayloadBuilder { <<IMPLEMENTAT>> +payload normalitzat R }
class InvoiceService { <<IMPLEMENTAT>> +validate() +issueInvoice() }
class InvoiceRepository { <<IMPLEMENTAT>> +createInvoiceGraph() }
class FiscalSnapshotFactory { <<IMPLEMENTAT>> +freeze() }
class CentralFiscalMapper { <<IMPLEMENTAT>> +map() }
class RegistrationSnapshot { <<IMPLEMENTAT>> +invoice() }
class RecordFactory { <<IMPLEMENTAT>> +freeze() }
class FiscalQueue { <<SIF DB>> }
class FacturaRegistres { <<SIF DB>> }

ManualRectificationPayloadBuilder --> InvoiceService
InvoiceService --> InvoiceRepository
InvoiceRepository --> FiscalSnapshotFactory
FiscalSnapshotFactory --> CentralFiscalMapper : immutable snapshot
InvoiceRepository --> RegistrationSnapshot
RegistrationSnapshot --> CentralFiscalMapper
RegistrationSnapshot --> RecordFactory
InvoiceRepository --> FacturaRegistres
InvoiceRepository --> FiscalQueue
```

**Decisió reconciliada 2026-10-08:** `Service\AeatFiscalMapper` i `AeatRectificationMapper` no són l'autoritat d'emissió de la R. L'endpoint UC-005 ja no construeix el mapper rectificatiu legacy i `InvoiceService` no genera `aeat_fields/aeat_header` abans del snapshot central. L'autoritat executable és `FiscalSnapshotFactory -> Aeat\FiscalMapper -> RegistrationSnapshot -> RecordFactory`.

Els fitxers legacy poden continuar existint temporalment per compatibilitat/proves històriques, però no s'han de dibuixar com a dependència activa del FINAL UC-005.

## 4. FINAL — documents fiscals PDF/XML/QR

```mermaid
classDiagram
direction LR
class RectificationCommandService { <<IMPLEMENTAT>> }
class DocumentJobRepository { <<IMPLEMENTAT>> +enqueue(PDF/XML/QR) }
class FiscalDocumentJobProcessor { <<IMPLEMENTAT>> +processNext() }
class VerifactuFiscalDocumentRenderer { <<IMPLEMENTAT>> +dispatch() }
class VerifactuFiscalPdfRenderer { <<IMPLEMENTAT>> +render() }
class VerifactuFiscalXmlRenderer { <<IMPLEMENTAT 2026-10-08>> +render() }
class VerifactuFiscalQrRenderer { <<IMPLEMENTAT 2026-10-08>> +render() }
class InvoiceDocumentSnapshotRepository { <<IMPLEMENTAT>> +loadFrozen() }
class PrivateDocumentWriter { <<IMPLEMENTAT>> +writeVerified() }
class DocumentRepository { <<IMPLEMENTAT>> +registerDocument() }

RectificationCommandService --> DocumentJobRepository
FiscalDocumentJobProcessor --> DocumentJobRepository
FiscalDocumentJobProcessor --> InvoiceDocumentSnapshotRepository
FiscalDocumentJobProcessor --> VerifactuFiscalDocumentRenderer
VerifactuFiscalDocumentRenderer --> VerifactuFiscalPdfRenderer
VerifactuFiscalDocumentRenderer --> VerifactuFiscalXmlRenderer
VerifactuFiscalDocumentRenderer --> VerifactuFiscalQrRenderer
FiscalDocumentJobProcessor --> PrivateDocumentWriter
FiscalDocumentJobProcessor --> DocumentRepository
```

- **PDF:** render des de snapshot immutable, amb QR VERI*FACTU.
- **XML:** serialització del snapshot AEAT immutable via `XmlCodec`.
- **QR:** PNG independent construït amb URL AEAT i nivell M.
- **Storage:** hash verificat, storage privat, job idempotent i registre a `factura_documents`.

L'E2E sobre storage/configuració real continua sent gate de preproducció.

## 5. UC-074 — productor RECTIFICATION implementat / classificador general pendent

```mermaid
classDiagram
direction LR
class FiscalCorrectionClassifier { <<IMPLEMENTAT RECTIFICATION HUMANA>> +approveRectification() }
class FiscalCorrectionDecisionResolver { <<IMPLEMENTAT>> +resolve() }
class SifAuditEvent { <<SIF DB>> }
class RectificationCommandService { <<IMPLEMENTAT>> }

FiscalCorrectionClassifier --> FiscalCorrectionSourceGuard : valida estat AEAT/font
FiscalCorrectionClassifier --> FiscalCorrectionSourceFingerprint : source_fingerprint
FiscalCorrectionClassifier --> FiscalRectificationTypeCompatibility : F1→R1-R4; F2/R5 bloquejats fins cobertura funcional acreditada
FiscalCorrectionClassifier --> SifAuditEvent : FISCAL_CORRECTION_CLASSIFIED
SifAuditEvent --> FiscalCorrectionDecisionResolver
FiscalCorrectionDecisionResolver --> FiscalCorrectionSourceGuard : revalida estat mutable
FiscalCorrectionDecisionResolver --> FiscalCorrectionSourceFingerprint : recomputa font
FiscalCorrectionDecisionResolver --> FiscalRectificationTypeCompatibility : revalida tipus
FiscalCorrectionDecisionResolver --> RectificationCommandService
```

UC-005 consumeix una decisió UC-074 immutable vinculada a correcció i font fiscal. El productor `approveRectification()` registra una RECTIFICATION aprovada per actor fiscal, `correction_fingerprint`, `source_fingerprint`, policy version i entorn. El consumidor recomputa la font i revalida l'estat AEAT; REJECTED o divergència factura/registre bloquegen UC-005. Continua pendent el classificador genèric multi-via.

## 5.1. FINAL — guard de dependència abans del transport AEAT

```mermaid
classDiagram
direction LR
class FiscalQueueProcessor { <<IMPLEMENTAT>> +processNext() }
class FiscalQueueRepository { <<IMPLEMENTAT>> +claimNext() +holdForReview() }
class RectificationSourceAeatSendGuard { <<IMPLEMENTAT>> +assertSendable(db,uuidR) }
class ManualPaymentInvoiceRepository { <<IMPLEMENTAT>> +findByUuid() +findLatestFiscalRecordByUuid() }
class FiscalCorrectionSourceGuard { <<IMPLEMENTAT>> +assertUsable() }
class FiscalCorrectionSourceFingerprint { <<IMPLEMENTAT>> +calculate() }
class SifAuditEvent { <<SIF DB>> RECTIFICATION_CONFIRM }
class AeatTransport { <<TRANSPORT>> +send() }

FiscalQueueProcessor --> FiscalQueueRepository : claim/REVIEW
FiscalQueueProcessor --> RectificationSourceAeatSendGuard : abans del transport
RectificationSourceAeatSendGuard --> ManualPaymentInvoiceRepository : original + registre
RectificationSourceAeatSendGuard --> FiscalCorrectionSourceGuard : estat AEAT coherent
RectificationSourceAeatSendGuard --> FiscalCorrectionSourceFingerprint : recomputa font
RectificationSourceAeatSendGuard --> SifAuditEvent : source_fingerprint aprovat
FiscalQueueProcessor --> AeatTransport : només si guard OK
```

**Invariant:** una R UC-005 no arriba al transport si l'original deixa d'estar en un estat AEAT admissible o si la font fiscal ja no coincideix amb el `source_fingerprint` congelat al confirm. El job passa a `REVIEW` i atura la cua serial.

## 6. Estat reconciliat

- **Atomicitat:** IMPLEMENTADA i verificada en la baseline CI de PR #131.
- **Concurrència:** IMPLEMENTADA i prova multiprocés passada a la baseline de 57/57.
- **Any fiscal de la R:** CORREGIT a PR #218; ja no s'hereta de l'original.
- **Idempotència:** IMPLEMENTADA i verificada.
- **Canal web:** IMPLEMENTAT; HMAC/replay + rol SIF + sessió/same-origin/CSRF intranet.
- **UC-074 consumidor:** IMPLEMENTAT.
- **UC-074 productor RECTIFICATION:** IMPLEMENTAT a PR #218; classificador genèric multi-via pendent.
- **AEAT:** autoritat central única reconciliada; perfils complexos continuen fail-closed.
- **Documents:** dispatcher PDF/XML/QR implementat a PR #218; falta evidència E2E de preproducció.
- **CI PR #218:** els workflows han finalitzat en failure sense executar steps ni generar logs; no es comptabilitza com a fallada funcional fins disposar d'execució efectiva.
- **Producció:** NO-GO fins preproducció/E2E + evidència CI executable + validació dels perfils fiscals activats.
