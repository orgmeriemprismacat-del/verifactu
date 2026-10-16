# UC-004 — Diagrames ACTUAL (codi versionat) i FINAL (objectiu)

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-004.** Emetre abans de cobrar no registra un cobrament. El servei preserva l'emissió ja confirmada si falla l'adaptador documental; un error de PDF no autoritza una segona factura.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Tall:** `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`. **ACTUAL aquí = codi versionat, NO producció acreditada**. El bridge/JS que no són dins `intranet/` estan a `codi-drive/intranet-actual/` i s'han contrastat com a còpia, no com a execució real. FINAL és **disseny pendent**, no classes/mètodes ja existents.

## 1. Cas d'ús i actors (contrast parcial)

```mermaid
flowchart LR
  Gestor["Personal de gestió amb permís"] --> Pantalla["UC-004 · Pantalla intranet"]
  Pantalla --> Seleccio["Seleccionar inscripcions i receptor"]
  Seleccio --> Preview["Previsualitzar (servidor)"]
  Preview --> Confirm["Confirmar amb fingerprint"]
  Confirm --> SIF["API SIF: emissió única sense pagament"]
  SIF --> Job["Job documental per UUID"]
  SIF -. "cobrament posterior: altre flux" .-> Cobrar["PaymentService / UC-002/003"]
  Auditor["Auditoria i supervisor fiscal"] -. "consulta d'evidències" .-> SIF
```

## 2. Classes ACTUAL (verificades com a fitxers/mètodes, no com a execució)

```mermaid
classDiagram
  class InvoiceBeforePaymentCommandService {
    +preview(inscriptionIds, entityId, actorId, context)
    +confirm(inscriptionIds, entityId, actorId, expectedFingerprint, context)
    -assertPreviewCoverageAvailable(relations)
  }
  class InvoiceBeforePaymentLegacyPreparationService {
    +prepare(webDb, intranetDb, inscriptionIds, entityId, context)
  }
  class InvoiceBeforePaymentServerPayloadAssembler {
    +buildInput(selection, billingParty, context)
  }
  class InvoiceBeforePaymentPayloadBuilder {
    +build(input)
  }
  class InvoiceBeforePaymentService {
    +issueBeforePayment(input)
  }
  class InvoiceService {
    +issueInvoice(payload, beforeCommit)
  }
  class InvoiceBeforePaymentCoverageRepository {
    +claim(db, relations, uuid, idempotencyKey)
    +findClaims(db, relations)
  }
  class InvoiceBeforePaymentDocumentQueueService {
    +ensurePdf(uuidFactura, invoiceIdempotencyKey)
  }
  InvoiceBeforePaymentCommandService --> InvoiceBeforePaymentLegacyPreparationService
  InvoiceBeforePaymentCommandService --> InvoiceBeforePaymentService
  InvoiceBeforePaymentLegacyPreparationService --> InvoiceBeforePaymentServerPayloadAssembler
  InvoiceBeforePaymentLegacyPreparationService --> InvoiceBeforePaymentPayloadBuilder
  InvoiceBeforePaymentCommandService --> InvoiceBeforePaymentCoverageRepository
  InvoiceBeforePaymentService --> InvoiceBeforePaymentPayloadBuilder
  InvoiceBeforePaymentService --> InvoiceService
  InvoiceBeforePaymentService --> InvoiceBeforePaymentDocumentQueueService
  InvoiceService --> InvoiceBeforePaymentCoverageRepository
```

**Font de l'ACTUAL:** `sif/src/Service/InvoiceBeforePaymentCommandService.php`, `InvoiceBeforePaymentLegacyPreparationService.php`, `InvoiceBeforePaymentServerPayloadAssembler.php`, `InvoiceBeforePaymentPayloadBuilder.php`, `InvoiceBeforePaymentDocumentQueueService.php`; `sif/src/Service/InvoiceService.php`; `sif/src/Repository/InvoiceBeforePaymentCoverageRepository.php`. Vegeu les rutes exactes a [inventari](00-fitxa-i-inventari.md).

## 3. Classes FINAL (proposta, encara no implementada)

```mermaid
classDiagram
  class InvoiceService {
    +issueInvoice(payload)
  }
  class FiscalOriginClaimService {
    <<PENDENT>>
    +reserveBeforeSequence(origins, mode, idempotencyKey)
    +bindInvoiceUuid(reservation, uuidFactura)
  }
  class CrossChannelCoverageClassifier {
    <<VALIDAR PR221>>
    +classify(origins, existingClaims)
  }
  class OriginCapacityPolicy {
    <<PENDENT>>
    +remainingAmount(inscriptionId)
  }
  class InvoiceBeforePaymentDocumentProjectionService {
    <<VALIDAR PR221>>
    +project(invoice, documents)
  }
  class InvoiceDocumentAccessService {
    +download(actor, documentId)
  }
  InvoiceService --> FiscalOriginClaimService
  FiscalOriginClaimService --> CrossChannelCoverageClassifier
  FiscalOriginClaimService --> OriginCapacityPolicy
  InvoiceBeforePaymentDocumentProjectionService --> InvoiceDocumentAccessService
```

Un claim `UNIQUE (SOURCE_TYPE, SOURCE_ID)` global **no és admissible sense estudiar Redsys fraccionat, packs, grups, USOC, històrics, rectificatives i multireceptor**. El model EXCLUSIVE/ALLOCATED de la PR #221 és candidat, **no implementació confirmada a main**.

## 4. Seqüència ACTUAL (API SIF versionada)

```mermaid
sequenceDiagram
  autonumber
  actor G as Gestor
  participant UI as JS intranet [codi-drive]
  participant B as Bridge [codi-drive]
  participant API as before-payment.php [main]
  participant C as CommandService
  participant L as LegacyPreparation
  participant W as InvoiceBeforePaymentService
  participant I as InvoiceService
  participant D as DocumentQueue
  G->>UI: Selecciona inscripcions i receptor
  UI->>B: POST action=preview + CSRF
  B->>API: Request HMAC + actor i rols
  API->>C: preview()
  C->>L: prepare() (reconsulta fonts)
  C-->>G: totals, línies, fingerprint
  G->>UI: Confirmar
  UI->>B: POST confirm + expected_fingerprint
  B->>API: Petició autenticada
  API->>C: confirm()
  C->>L: prepare() novament
  alt fingerprint diferent
    C-->>G: Conflict 409, repetir preview
  else fingerprint idèntic
    C->>W: issueBeforePayment(input)
    W->>I: issueInvoice(payload)
    I->>I: idempotència + transacció + claim UC004 + auditoria
    I-->>W: UUID
    W->>D: ensurePdf(UUID, idemKey)
    W-->>C: UUID i document_status
    C-->>G: Resposta fiscal
  end
```

El diagrama mostra el flux del codi i les còpies disponibles, **no una prova E2E**.

## 5. Seqüència FINAL (pendent de validació)

```mermaid
sequenceDiagram
  autonumber
  actor G as Gestor
  participant API as API UC-004
  participant C as CommandService
  participant Claim as Claim transversal
  participant I as InvoiceService
  participant W as Worker documental
  participant DOC as Endpoint UC-004 de document
  participant Pay as Cobrament posterior
  G->>API: preview autoritatiu
  API->>C: preview + perfil fiscal
  C-->>G: fingerprint + cobertura
  G->>API: confirm
  API->>C: confirm i reconsulta
  C->>I: issueInvoice(payload)
  I->>Claim: reservar abans de seqüència / locks
  Claim-->>I: exclusiu o capacitat assignada
  I->>I: crear factura+cadena+auditoria
  I-->>G: UUID_FACTURA
  W->>W: generar PDF/QR, hash i storage immutable
  G->>DOC: polling i download amb scope UUID
  DOC-->>G: PDF READY verificat
  G->>Pay: pagar posteriorment
  Pay->>Pay: assignar al mateix UUID, sense nova factura
```

## 6. Activitats per pàgina/apartat/acció

Els diagrames següents distingeixen explícitament la conducta reconstruïda del codi **ACTUAL versionat** i el disseny **FINAL**. Els historials de 14 diagrames originals continuen disponibles a `documentacio-pendent-validacio/07-uml-integrat/uc-004-activitats-actual-final.md`; aquests esquemes no els substitueixen com a verificació visual o de producció.


### A004-P00 — Pàgina i recorregut complet

**ACTUAL (codi versionat; no producció):**

```mermaid
flowchart TD
  A0["Sessió intranet"] --> A1
  A1["Selecció d'inscripcions"] --> A2
  A2["Elecció del receptor"] --> A3
  A3["Preview autoritatiu"] --> A4
  A4["Confirmació fiscal"] --> A5
  A5["Resposta UUID + job PDF"]
```

**FINAL (pendent de prova):**

```mermaid
flowchart TD
  F0["Sessió i rol"] --> F1
  F1["Consulta autoritativa"] --> F2
  F2["Cobertura cross-channel"] --> F3
  F3["Confirmació segura"] --> F4
  F4["Emissió única"] --> F5
  F5["PDF/QR READY"] --> F6
  F6["Cobrament mateix UUID"]
```

### A004-P01 — Accés, permisos i token

**ACTUAL (codi versionat; no producció):**

```mermaid
flowchart TD
  A0["Carregar pantalla"] --> A1
  A1["Validar sessió"] --> A2
  A2["Resoldre permís"] --> A3
  A3["Obtenir CSRF"] --> A4
  A4["Habilitar accions"]
```

**FINAL (pendent de prova):**

```mermaid
flowchart TD
  F0["Carregar pantalla"] --> F1
  F1["Permís i rol verificats"] --> F2
  F2["CSRF + HMAC + anti-replay"] --> F3
  F3["Registrar traça d'accés"] --> F4
  F4["Habilitar accions"]
```

### A004-P02 — Cerca i selecció

**ACTUAL (codi versionat; no producció):**

```mermaid
flowchart TD
  A0["Cercar usuari"] --> A1
  A1["Afegir o treure inscripcions"] --> A2
  A2["Normalitzar idsInsc"] --> A3
  A3["Invalidar preview"]
```

**FINAL (pendent de prova):**

```mermaid
flowchart TD
  F0["Cercar amb autorització"] --> F1
  F1["Triar INSCRIPCIO"] --> F2
  F2["Reconsulta BD autoritativa"] --> F3
  F3["Comprovar cobertura i capacitat"] --> F4
  F4["Invalidar preview"]
```

### A004-P03 — Conceptes, imports i observacions

**ACTUAL (codi versionat; no producció):**

```mermaid
flowchart TD
  A0["Seleccionar cursos"] --> A1
  A1["Mostrar concepte i import"] --> A2
  A2["Editar observacions"] --> A3
  A3["Sol·licitar preview"]
```

**FINAL (pendent de prova):**

```mermaid
flowchart TD
  F0["Recuperar preu server-owned"] --> F1
  F1["Validar impostos i perfil"] --> F2
  F2["Congelar línies al preview"] --> F3
  F3["Verificar canvi de dades"]
```

### A004-P04 — Entitat i receptor fiscal

**ACTUAL (codi versionat; no producció):**

```mermaid
flowchart TD
  A0["Escollir entitat"] --> A1
  A1["Enviar entity_id"] --> A2
  A2["Rellegir dades del receptor"] --> A3
  A3["Visualitzar dades"]
```

**FINAL (pendent de prova):**

```mermaid
flowchart TD
  F0["Escollir receptor autoritzat"] --> F1
  F1["Verificar identificador fiscal"] --> F2
  F2["Comprovar origen i multi-pagador"] --> F3
  F3["Confirmar snapshot receptor"]
```

### A004-P05 — Emissió abans de cobrar

**ACTUAL (codi versionat; no producció):**

```mermaid
flowchart TD
  A0["POST confirm + fingerprint"] --> A1
  A1["Rellegir selecció"] --> A2
  A2["Comparar hash"] --> A3
  A3["Reusar o crear factura"] --> A4
  A4["Transacció + claim UC-004"] --> A5
  A5["Event audit + resposta UUID"]
```

**FINAL (pendent de prova):**

```mermaid
flowchart TD
  F0["POST confirm"] --> F1
  F1["Revisar perfil fiscal"] --> F2
  F2["Claim EXCLUSIVE/ALLOCATED abans de seqüència"] --> F3
  F3["Transacció i fiscal chain"] --> F4
  F4["Auditoria i idempotència"] --> F5
  F5["Retornar UUID sense cobrament"]
```

### A004-P06 — Resultat i document

**ACTUAL (codi versionat; no producció):**

```mermaid
flowchart TD
  A0["Resposta UUID"] --> A1
  A1["Crear o reusar document_job"] --> A2
  A2["Mostrar estat de job"] --> A3
  A3["Descàrrega UC-004 específica absent de main"]
```

**FINAL (pendent de prova):**

```mermaid
flowchart TD
  F0["Resposta UUID"] --> F1
  F1["Worker PDF/QR i hash"] --> F2
  F2["Polling autoritzat fins READY"] --> F3
  F3["Descarregar mateix UUID"] --> F4
  F4["Validar custòdia/QR"] --> F5
  F5["Cobrament posterior mateix UUID"]
```

## 7. Diagrama d'estats del document (objectiu, no desplegament)

```mermaid
stateDiagram-v2
  [*] --> PENDING: ensurePdf(UUID)
  PENDING --> PROCESSING: worker claim
  PROCESSING --> READY: hash PDF/QR + storage vàlids
  PROCESSING --> ERROR: fallada
  ERROR --> PENDING: reintent del mateix job
  READY --> [*]: descàrrega autoritzada
```

**Gates abans de donar qualsevol UML per VERIFICAT:** comprovació executable de contractes PHP/JS del SHA definitiu, includes i selector UI real, esquema SQL desplegat, preproducció i prova intercanal de dos emissors concurrents. El document és **DIAGRAMES PREPARATS / VALIDACIÓ COMPLETA PENDENT**.
