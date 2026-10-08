# UC-001 · Seqüències ACTUAL / FINAL

## 1. ACTUAL — endpoint intern genèric

```mermaid
sequenceDiagram
autonumber
actor I as Intranet/adaptador intern
participant API as /api/factures/issue.php
participant A as InternalApiAuthenticator
participant R as InternalInvoiceIssueScopeResolver
participant P as InternalInvoiceIssuePayloadPolicy
participant S as InvoiceService
participant V as InvoicePayloadValidator
participant DB as MySQL SIF
I->>API: POST signat + body exacte
API->>A: authenticate(headers,body,POST,signed_path)
A->>DB: claim REQUEST_ID
A-->>API: actor_id + rols
API->>R: resolve(actor)
R-->>API: scope issue
API->>P: prepare(payload,actor)
P-->>API: actor + policy; sense estructures AEAT natives del caller
API->>S: issueInvoice(payload)
S->>V: validate(payload)
V-->>S: estructura + sumes coherents; aeat_fields/header/aeat prohibits
S->>DB: BEGIN + lock idempotència
alt factura existent equivalent
 S->>DB: recuperar factura
 S-->>API: resultat reutilitzat
else factura nova
 S->>DB: numeració + lock cadena
 S->>DB: factura/línies + snapshot fiscal immutable + mapping AEAT central
 S->>DB: registre/control/cua/relacions
 Note over S,DB: FiscalSnapshotFactory -> Aeat\\FiscalMapper -> RegistrationSnapshot; ID_FACTURA_LINIA si origen unívoc
 opt payment inicial no Redsys
  S->>S: exigir movement_date explícita i estable
  alt data absent/buida
   S--xAPI: 422; TransactionRunner fa ROLLBACK
  else data vàlida
   S->>DB: payment_transaction + allocation
  end
 end
 S->>DB: projectar estats factura/cobrament/AEAT/cua/document
 S->>DB: append operational_event + sif_audit_event
 S->>DB: COMMIT
 S-->>API: UUIDs + número + correlació + estats
end
API-->>I: JSON
```

## 2. ACTUAL — Redsys separat del generic endpoint

```mermaid
sequenceDiagram
autonumber
actor B as Redsys
participant C as callback.php
participant Q as redsys_callback_queue
participant W as Worker
participant H as Handler Redsys
participant RB as RedsysInvoicePayloadBuilder
participant PI as redsys_payment_intent
participant CO as commercial_operation
participant S as InvoiceService
participant IR as InvoiceRepository
participant OL as operation_line_invoice_link
B->>C: callback signat
C->>C: validar signatura/intent/import/moneda/terminal
C->>Q: enqueue
W->>Q: claim
W->>H: snapshot validat
H->>RB: buildFromValidatedNotification(DS_ORDER,snapshot)
RB->>PI: findByDsOrder
opt intent vinculat a operació comercial
 PI-->>RB: UUID_INTENT
 RB->>CO: findByIntentUuid
 CO-->>RB: UUID_OPERATION
end
RB-->>H: payload Redsys + uuid_operation opcional
H->>S: issueInvoice(payload)
S->>IR: createInvoiceGraph
opt snapshot aporta uuid_operation_line
 IR->>OL: materialitzar línia comercial -> factura_linia
end
opt payload aporta uuid_operation
 S->>CO: linkInvoice(UUID_OPERATION,UUID_FACTURA)
end
S-->>H: UUID_FACTURA + UUID_PAYMENT
H-->>W: resultat
W->>Q: PROCESSED
```

**Cas Alumne PrisMa:** el checkout trusted crea/reutilitza `commercial_operation_line`, congela `operation.line_uuid` al snapshot de l'intent i el builder de curs el propaga fins a la línia de factura. Els intents legacy sense operació comercial continuen funcionant sense inventar-ne una.

## 3. ACTUAL — snapshot fiscal i mapping AEAT central

```mermaid
sequenceDiagram
autonumber
participant S as InvoiceService
participant IR as InvoiceRepository
participant FS as FiscalSnapshotFactory
participant FM as Aeat::FiscalMapper
participant RS as RegistrationSnapshot
participant RF as RecordFactory
participant DB as factura_registres/fiscal_queue
S->>IR: createInvoiceGraph(payload, seq, chain)
IR->>FS: freeze(payload, numVisible, issuedAt)
FS-->>IR: fiscal_snapshot immutable + identitat runtime
IR->>RS: invoice(db, chain, fiscal_snapshot, issuedAt)
RS->>FM: map(fiscal_snapshot)
FM-->>RS: aeat_header + aeat_fields natius
RS->>RF: freeze RegistroAlta
RF-->>RS: registre AEAT encadenat
RS-->>IR: aeat
IR->>DB: persistir fiscal_snapshot + hash + registre + cua
```

**Regla actual:** el caller no pot aportar `aeat_fields`, `aeat_header` ni `aeat`. En entorns qualificats la identitat d'emissor/productor/SIF és obligatòria i es pren del runtime abans de persistir.

## 4. ACTUAL — `alumnes-factura.php`: consulta SIF i mutació llegada protegida

```mermaid
sequenceDiagram
autonumber
actor U as Usuari intranet
participant JS as alumnes-factura.js
participant Q as sifFactures.php
participant SIF as SIF internal API
participant LEG as endpoint llegat
participant G as SifLegacyInvoiceMutationGuard
U->>JS: cercar factura
JS->>Q: POST search/view
Q->>Q: sessió + same-origin + actor
Q->>SIF: consulta signada
SIF-->>Q: resultats/VIEW
Q-->>JS: dades SIF read-only
alt fila llegada i usuari intenta editar/anul·lar
 U->>JS: guardar/anul·lar
 JS->>LEG: POST
 LEG->>LEG: sessió + rol + same-origin
 LEG->>G: comprovar cobertura SIF
 alt factura governada pel SIF i guard activat
  G--xLEG: 409
  LEG-->>JS: bloqueig
 else no coberta / guard no activat
  LEG->>LEG: mutació llegada
  LEG-->>JS: resultat
 end
end
```

## 5. ACTUAL — `alumnes-genera-factura-abans-pagar.php`: preview i confirmació UC-004

```mermaid
sequenceDiagram
autonumber
actor U as Usuari intranet
participant JS as alumnes-genera-factura-abans-pagar.js
participant P as sifFacturaAbansPagar.php
participant API as /api/factures/before-payment.php
participant C as UC-004 CommandService
participant S as InvoiceService UC-001
U->>JS: seleccionar inscripcions + entitat
JS->>P: POST preview + CSRF
P->>API: petició interna signada
API->>C: reconstruir selecció/receptor/imports
C-->>JS: preview + fingerprint
U->>JS: confirmar
JS->>P: POST confirm + expected_fingerprint
P->>API: confirm signat
API->>C: validar fingerprint/coverage
C->>S: issueInvoice(payload autoritatiu, sense payment)
S-->>C: UUID + número + cobrament PENDING
C-->>JS: resultat
JS-->>U: pas 3
```

## 6. FINAL pendent

```mermaid
sequenceDiagram
autonumber
actor C as Canal autoritzat
participant G as CoverageGuard
participant O as CommercialOperation
participant FS as FiscalSnapshotFactory
participant FM as Aeat::FiscalMapper
participant S as InvoiceService
C->>G: ordre + expected version
G->>O: lock i cobertura
alt equivalent
 G-->>C: UUID existent
else conflicte
 G-->>C: CONFLICT
else facturable
 G->>S: ordre comercial validada
 S->>S: emetre/reutilitzar
 S->>FS: congelar snapshot fiscal
 FS->>FM: mapping AEAT central
 S-->>C: resultat amb estats
end
```

La seqüència FINAL continua pendent en la cobertura comercial transversal i la creació d'operació/línies autoritatives per tots els productes. El snapshot fiscal i el mapping AEAT server-side ja formen part de l'ACTUAL via #186; PR #207 elimina la capa de mapping duplicada detectada a F-112.

## 7. Evidència 03/10

Les seqüències del nucli, UC-004 i callers Redsys/manuals tenen proves específiques PASS a l’execució del commit `88e5c922…`. La nova validació de `movement_date` queda coberta per `IssueInvoiceTest::testInvoiceInitialPaymentRequiresStableMovementDateBeforeMutation`, **PASS** al commit `276fb390…`; la suite queda 961 pass / 6 fail, amb les sis fallades observades fora d’UC-001.


## 8. ACTUAL 04/10 — enviament AEAT amb evidència i reconciliació

```mermaid
sequenceDiagram
autonumber
participant Q as fiscal_queue
participant W as FiscalQueueProcessor
participant A as AeatSubmissionAttemptRepository
participant T as Transport AEAT
participant E as Evidence store
participant R as AeatEvidenceReconciliationService
participant I as IncidentRepository

W->>Q: claimNext + CLAIM_TOKEN
W->>A: begin(attempt) + evidence_id preassignat
W->>T: send(payload immutable + attempt/evidence)
alt resposta terminal acreditable
 T-->>W: ACCEPTED / ACCEPTED_WITH_ERRORS / REJECTED + evidence hash/http
 W->>A: anchorEvidenceResponse
 W->>A: complete
 W->>Q: aplicar resultat terminal
else lliurament incert / resposta no consolidable
 T--xW: uncertain
 W->>A: UNCERTAIN
 W->>Q: REVIEW
 W->>I: incidència de revisió
end
R->>E: readVerifiedPair(evidence_id)
R->>R: verificar request hash + response hash + HTTP 200 + attempt/fiscal_order
R->>A: completeUncertainFromEvidence
R->>Q: reconcileReview
R->>I: resolve review
```

**Límit:** aquesta seqüència acredita el mecanisme de persistència/reconciliació actual, no una prova amb AEAT productiva.

## 9. ACTUAL 04/10 — materialització segura operació/línia/factura

```mermaid
sequenceDiagram
autonumber
participant C as Caller trusted
participant V as InvoicePayloadValidator
participant S as InvoiceService
participant IR as InvoiceRepository
participant CL as commercial_operation_line
participant CO as commercial_operation
participant L as operation_line_invoice_link
C->>S: payload(uuid_operation, line.uuid_operation_line)
S->>V: validate
V->>V: line_uuid exigeix operation_uuid
S->>IR: createInvoiceGraph
IR->>CL: SELECT line FOR UPDATE
IR->>IR: comprovar UUID_OPERATION i NET_AMOUNT
alt operació o import no coincideix
 IR--xS: CONFLICT
 S--xC: ROLLBACK complet
else coincideix
 IR->>L: materialitzar line -> factura_linia
 S->>CO: linkInvoice(operation -> factura)
 S-->>C: resultat
end
```

Això tanca F-111. No tanca el guard global que ha de detectar la mateixa obligació comercial representada per claus idempotents diferents.
