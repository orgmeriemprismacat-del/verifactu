# UC-005 · Diagrames de seqüència ACTUAL / FINAL

**Revalidació:** 2026-10-08  
**Tall:** branca `audit/uc-005-gaps-2026-10-08` sobre `main` 2026-10-07.

## 1. ACTUAL — consulta SIF intranet

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant UI as alumnes-factura.js
participant PX as Proxy consulta intranet
participant Q as SIF query read-only
participant DB as SIF DB
O->>UI: Cercar / obrir factura
UI->>PX: POST search/view
PX->>Q: petició interna signada
Q->>DB: factura + línies + pagaments + relacions + rectificatives + decisió UC-074
DB-->>Q: read model
Q-->>PX: JSON
PX-->>UI: JSON
UI-->>O: modal SIF només lectura + estat UC-005
```

**Reconciliació:** el mòdul canònic és `js/alumnes-factura.js`; `alumnes-factura-sif.js` ja no forma part del runtime vigent.

## 2. ACTUAL — preview UC-005

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant UI as alumnes-factura.js
participant PX as sifRectificarFactura.php
participant AUTH as Sessió + permís + same-origin + CSRF
participant API as POST /api/factures/rectify.php
participant H as InternalApiAuthenticator
participant R74 as FiscalCorrectionDecisionResolver
participant S as InternalRectificationScopeResolver
participant CMD as RectificationCommandService
participant G as FiscalCorrectionDecisionGuard
participant B as ManualRectificationPayloadBuilder
participant A as SifAuditEventRepository
participant DB as SIF DB

O->>UI: Previsualitzar rectificativa
UI->>PX: correction + classification_event_uuid + CSRF
PX->>AUTH: validar canal intranet
AUTH-->>PX: actor + rols
PX->>API: POST intern HMAC
API->>H: HMAC + timestamp + request_id + replay
H->>DB: claim internal_api_request
H-->>API: actor autenticat
API->>R74: resolve(event_uuid,factura,correction)
R74->>DB: llegir FISCAL_CORRECTION_CLASSIFIED + factura/font actual
R74->>R74: policy + entorn + source fingerprint + estat AEAT + compatibilitat tipus
R74-->>API: classificació immutable + correction fingerprint + source fingerprint
API->>S: resolve(actor)
S-->>API: scope preview/issue
API->>CMD: preview(...)
CMD->>G: exigir source_uc=UC-74 + RECTIFICATION + R1-R5 + mode
G-->>CMD: decisió normalitzada
CMD->>B: construir payload R normalitzat
B-->>CMD: billing + totals + lines + rectification metadata
CMD->>CMD: fingerprint
CMD->>A: RECTIFICATION_PREVIEW/SUCCEEDED
A->>DB: INSERT sif_audit_event
CMD-->>PX: preview + fingerprint
PX-->>UI: resposta
UI-->>O: mostrar preview immutable
```

## 3. ACTUAL — confirmació atòmica i mapping AEAT central

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant UI as alumnes-factura.js
participant API as rectify.php
participant CMD as RectificationCommandService
participant M as ManualRectificationService
participant I as InvoiceService
participant R as ManualPaymentInvoiceRepository
participant B as ManualRectificationPayloadBuilder
participant IR as InvoiceRepository
participant FS as FiscalSnapshotFactory
participant FM as Aeat/FiscalMapper
participant RS as RegistrationSnapshot
participant RF as RecordFactory
participant RR as RectificationRepository
participant DJ as DocumentJobRepository
participant OA as OperationalEventRepository
participant SA as SifAuditEventRepository
participant DB as SIF DB

O->>UI: Confirmar
UI->>API: confirm + event_uuid + expected_fingerprint
API->>CMD: confirm(...)
CMD->>CMD: validar fingerprint preview
CMD->>SA: RECTIFICATION_CONFIRM/REQUESTED
SA->>DB: INSERT audit requested
CMD->>M: issueByUuid(..., beforeCommit)
M->>I: issueInvoice(payload,beforeCommit)
I->>I: InvoicePayloadValidator
I->>DB: BEGIN
I->>IR: createInvoiceGraph
IR->>IR: issuedAt Europe/Madrid + any emissió server-side
IR->>FS: freeze(payload,num_visible,issuedAt)
FS->>FM: mapping des de snapshot immutable
FM-->>FS: camps AEAT
IR->>RS: invoice(...)
RS->>RF: freeze RegistroAlta
RF-->>IR: snapshot AEAT immutable
IR->>DB: INSERT R + línies + factura_registres + fiscal_queue + fact_rels
M->>R: findByUuid(original,FOR UPDATE)
R->>DB: SELECT original FOR UPDATE
M->>M: revalidar snapshot original
M->>RR: linkRectification
RR->>DB: INSERT/REUSE factura_rectificacio
M->>RR: markOriginalRectified
RR->>DB: UPDATE original=RECTIFIED
M->>CMD: callback abans COMMIT
CMD->>B: reconstruir payload amb original locked
CMD->>CMD: recalcular fingerprint
alt fingerprint diferent
 CMD--xI: 409
 I->>DB: ROLLBACK
else fingerprint igual
 loop PDF / XML / QR
  CMD->>DJ: enqueue idempotent
  DJ->>DB: INSERT/REUSE document_job
 end
 CMD->>OA: COMMITTED/REUSED
 OA->>DB: INSERT operational_event
 CMD->>SA: SUCCEEDED/REUSED
 SA->>DB: INSERT sif_audit_event
 I->>DB: COMMIT
 CMD-->>UI: UUID R + audit ids
end
```

**Garantia:** nova R, vincle, estat original, cua AEAT, jobs documentals i auditoria terminal són una sola unitat de commit.

## 4. ACTUAL — reintent idempotent i concurrència

```mermaid
sequenceDiagram
autonumber
participant A as Procés A
participant B as Procés B
participant CMD as RectificationCommandService
participant DB as MySQL
A->>CMD: confirm correcció X
CMD->>DB: BEGIN + lock cadena + lock original
B->>CMD: confirm correcció X
B->>DB: espera locks
A->>DB: crea R + link + audit + COMMIT
DB-->>B: lock disponible
B->>DB: troba mateixa idempotency key + payload hash
B->>DB: valida relació/estat idempotent
B-->>CMD: REUSED mateix UUID R
```

La baseline CI del PR #131 va executar la prova multiprocés i va acabar amb **57 passed, 0 failed**. Continua faltant repetir el cas en preproducció.

## 5. FINAL — productor UC-074 abans d'UC-005

```mermaid
sequenceDiagram
autonumber
actor O as Operador/Procés autoritzat
participant C as FiscalCorrectionClassifier [RECTIFICATION IMPLEMENTAT]
participant DB as SIF DB
participant Q as InvoiceQueryService
participant UI as alumnes-factura.js
participant UC5 as UC-005

O->>C: fets reals + factura immutable
C->>C: aplicar política fiscal aprovada
C->>DB: FISCAL_CORRECTION_CLASSIFIED + correction + correction/source fingerprints
DB-->>Q: decisió immutable
Q-->>UI: fiscal_correction_decision
alt decision != RECTIFICATION
 UI-->>O: derivar UC corresponent / cap UC-005
else RECTIFICATION
 UI->>UC5: preview/confirm consumint event UUID
end
```

**Estat:** el productor RECTIFICATION d’aprovació humana està implementat i genera l’event que UC-005 consumeix. Continua pendent el classificador genèric multi-via; UC-005 no inventa aquesta decisió.

## 6. FINAL — pipeline documental PDF/XML/QR

```mermaid
sequenceDiagram
autonumber
participant W as run-document-worker.php
participant J as DocumentJobRepository
participant S as InvoiceDocumentSnapshotRepository
participant D as VerifactuFiscalDocumentRenderer
participant PDF as VerifactuFiscalPdfRenderer
participant XML as VerifactuFiscalXmlRenderer
participant QR as VerifactuFiscalQrRenderer
participant ST as PrivateDocumentWriter
participant DR as DocumentRepository
participant DB as SIF DB

W->>J: claimNext FOR UPDATE SKIP LOCKED
J->>DB: PENDING/RETRY -> PROCESSING
W->>S: loadFrozen(uuid)
S->>DB: factura + ALTA immutable
S->>S: verificar HASH_FACT
S-->>W: snapshot verificat
W->>D: render(snapshot,job)
alt PDF
 D->>PDF: render
 PDF-->>D: PDF amb QR
else XML
 D->>XML: XmlCodec.request(payload.aeat)
 XML-->>D: XML AEAT
else QR
 D->>QR: URL AEAT + encode PNG nivell M
 QR-->>D: PNG
end
D-->>W: bytes + extensió
W->>ST: writeVerified
ST-->>W: storage_key + SHA-256
W->>DR: registerDocument READY
DR->>DB: factura_documents
W->>J: complete
J->>DB: COMPLETED
```

**Implementació:** dispatcher PDF/XML/QR incorporat a PR #218.  
**Gate pendent:** execució real sobre storage/configuració de preproducció i custòdia de l'evidència.

## 7. FINAL — enviament AEAT

```mermaid
sequenceDiagram
autonumber
participant Q as fiscal_queue
participant W as FiscalQueueProcessor
participant SG as RectificationSourceAeatSendGuard
participant DB as SIF DB
participant P as AeatPreflight
participant T as SoapTransport
participant E as EvidenceStore
participant AEAT as AEAT TEST/PROD
W->>P: validar mode, endpoint, certificat, XSD, release gate
P-->>W: ready
W->>Q: claim head serial
Q-->>W: snapshot AEAT immutable
W->>SG: assertSendable(uuid_factura)
SG->>DB: factura_rectificacio + original + registre + RECTIFICATION_CONFIRM
alt no és R UC-005
 SG-->>W: continuar
else R UC-005 i font vigent
 SG->>SG: ACCEPTED/ACCEPTED_WITH_ERRORS + source_fingerprint igual
 SG-->>W: continuar
else font rebutjada/divergent/mutada
 SG--xW: conflict
 W->>Q: REVIEW
 Note over W,Q: obre UC005_RECTIFICATION_SOURCE_AEAT_NOT_ACCEPTED; no transport
end
W->>T: enviar només si guard OK
T->>AEAT: SOAP mTLS
AEAT-->>T: resposta
T->>E: custodiar request/response
T-->>W: estat
W->>Q: SENT / RETRY / REVIEW / DEAD_LETTER
```

El worker AEAT transversal existeix. El que continua pendent per UC-005 és l'evidència E2E d'una R real en entorn TEST/preproducció.

## 8. Estat final

- **Implementat:** HMAC/replay, rols separats UC-074/UC-005, resolver/guard, preview/confirm, correction fingerprint + source fingerprint, validació policy/entorn, fingerprint de preview/confirm, `FOR UPDATE`, idempotència, atomicitat, auditoria, mapping AEAT central, jobs documentals i renderers PDF/XML/QR.
- **Verificat prèviament:** baseline UC-005 57/57, inclosa concurrència.
- **PR #218:** els workflows han fallat abans de qualsevol step i sense logs; cal una execució efectiva abans de considerar aquesta revalidació CI verda.
- **Pendent:** classificador UC-074 genèric multi-via, perfils fiscals complexos, correcció de total zero, E2E documental/AEAT, CI executable i preproducció. La compatibilitat R5/origen i la revalidació de la font just abans del transport ja estan implementades fail-closed.
