# UC-007 · UML contrastat, per acció i traçabilitat

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-007.** Consulta de dades i lliurament de bytes són permisos i operacions diferents. Una relació fact_rels no concedeix automàticament accés a tots els participants d'una factura compartida.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

> **Port selectiu 11/10/2026:** aquest dossier prové de l'auditoria #301. Els resultats i SHAs que conté són històrics. La incorporació del guard de rols al `main` no equival a E2E, preproducció ni autorització de cutover. Cal verificar sempre el HEAD actual.


**Tall:** `main@eda2f15f` + correcció de rols en la branca UC-007. **ACTUAL DESENVOLUPAT** = model inferit dels fitxers versionats; **no** fotografia de producció. **FINAL** = criteri d'arquitectura, no implementació acreditada. Dibuixos històrics complets: `documentacio-pendent-validacio/07-uml-integrat/uc-007-{classes,sequencies,activitats-pagines}-actual-final.md` (no es copien ni es consideren validats en bloc).

## 1. Casos d'ús i fronteres

```mermaid
flowchart LR
  O[Operador intern] --> F[UC-007 Consultar factura i estat]
  S[Suport mínim] --> F
  F --> Q[Consultar cerca i relacions]
  F --> D[UC-080 Descarregar document autoritzat]
  F -. consulta estat .-> P[UC-002 Cobraments]
  F -. consulta referència .-> R[UC-005/074 Rectificació]
  F -. consulta referència .-> E[UC-001/004 Emissió]
  A[Alumne i empresa] -. UC-102/126 PENDENT .-> F
  D -. custòdia existent .-> G[UC-055/078 Documents]
```

## 2. Classes ACTUAL DESENVOLUPAT (codi observat)

```mermaid
classDiagram
  class InvoiceQueryGateway {
    +view(actor, uuid)
    +search(actor, criteria, limit)
  }
  class InternalInvoiceScopeResolver {
    +resolve(authenticatedActor)
  }
  class InvoiceQueryService {
    +view(actor, uuid)
    +search(actor, criteria, limit)
  }
  class InvoiceReadRepository {
    +findByUuid(db, uuid)
    +findLines(db, uuid)
    +findRelations(db, uuid)
    +findResolvedRelations(db, uuid)
    +findRectifications(db, uuid)
  }
  class ResolvedInvoiceVisibilityPolicy {
    +canView()
    +project()
  }
  class InvoiceDocumentAccessService {
    +download(actor, documentId)
  }
  class PrivateDocumentStore {
    +readVerified()
  }
  InvoiceQueryGateway --> InternalInvoiceScopeResolver
  InvoiceQueryGateway --> InvoiceQueryService
  InvoiceQueryService --> InvoiceReadRepository
  InvoiceQueryService --> ResolvedInvoiceVisibilityPolicy
  InvoiceDocumentAccessService --> InvoiceReadRepository
  InvoiceDocumentAccessService --> PrivateDocumentStore
```

**Traça:** `sif/public/api/factures/query.php` línies 57–93; `sif/src/Service/InvoiceQueryService.php` 20–73; `sif/src/Repository/InvoiceReadRepository.php` 9–89; `sif/public/api/documents/download.php` 58–77. **Guard modificat en aquesta branca:** `InternalInvoiceScopeResolver.php` `resolve()` i `rolesWithinAuditLimit()`.

## 3. Classes FINAL (comportament requerit, no pas classes futures inventades)

```mermaid
flowchart LR
 B[Navegador] --> I[Bridge intranet autenticat]
 I --> C[Client intern HMAC]
 C --> A[API lectura SIF]
 A --> R[Scope FULL/MINIMAL fail-closed]
 R --> P[Policy objecte i projecció]
 P --> Q[Query read-only i paginació autoritzada]
 Q --> DB[(factura / fact_rels / factura_rectificacio)]
 A --> O[UC-080, autorització document independent]
 O --> ST[(storage privat + SHA + registre d'accés)]
```

**Diferències principals pendents:** cerca paginada després d'autorització; cadenes de rectificació senceres; flags i entorn consistents; assets canònics; retirada de bypass llegat.

## 4. Seqüències per pàgina/apartat

### S1 — ACTUAL DESENVOLUPAT F01–F04: cerca de factures

```mermaid
sequenceDiagram
  actor Op as Operador
  participant UI as alumnes-factura.js
  participant B as sifFactures.php
  participant C as SifInternalApiClient
  participant API as query.php
  participant G as InvoiceQueryGateway
  participant Q as InvoiceQueryService
  participant DB as InvoiceReadRepository
  Op->>UI: Cercar (F02)
  UI->>B: POST criteris
  B->>B: Sessió/actor i mateix origen
  B->>C: searchInvoices(actor, rols, criteris)
  C->>API: POST intern HMAC
  API->>G: search()
  G->>Q: search(actor, criteris)
  Q->>DB: SELECT candidats limit+1
  DB-->>Q: Files
  Q->>Q: Filtrar/projectar per autorització
  Q-->>UI: Resultats via API/bridge (F03/F04)
  opt fallback llegat explícit
    UI->>UI: llista/selector llegat
  end
```

**Advertiment:** el límit previ a la projecció del codi `main` no és una garantia de pàgina plena; #219 el corregeix en una implementació pendent de provar.

### S2 — FINAL F01–F05: consulta d'una factura

```mermaid
sequenceDiagram
  actor Op as Actor autoritzat
  participant UI as Pàgina factura
  participant B as Bridge intranet
  participant A as API SIF
  participant G as Resolver+policy
  participant R as Read repository
  Op->>UI: Veure UUID (F05)
  UI->>B: POST UUID i credencial de sessió
  B->>A: HMAC + request id + timestamp
  A->>G: verificar identitat/rol/abast
  alt denegat
    G-->>UI: 403 sense dades
  else autoritzat
    G->>R: Factura/relacions/rectificatives/estats
    R-->>G: Snapshot fiscal/econòmic/documental
    G-->>UI: Projecció autoritzada read-only
  end
```

### S3 — ACTUAL DESENVOLUPAT AL-16/17/18 i F06/F07

```mermaid
sequenceDiagram
  actor Op as Operador
  participant A as Fitxa alumne JS
  participant B as sifFactures.php
  participant D as sifDocument.php
  participant API as api/documents/download.php
  participant S as InvoiceDocumentAccessService
  Op->>A: Clic factura / inscripció (AL-16)
  A->>B: POST view_by_enrollment
  B-->>A: UUID únic o alternatives
  A->>A: Enllaç factura i modal (AL-17)
  opt Document disponible i descarrega (AL-18/F07)
    A->>D: POST documentId
    D->>API: POST HMAC actor autenticat
    API->>S: download(actor, documentId)
    S-->>A: Bytes o denegació, via API/bridge
  end
```

**Limitació de l'estat ACTUAL:** és la frontera desenvolupada del repositori; la càrrega efectiva dels assets a preproducció i el clic E2E són **NO VERIFICATS**.

## 5. Activitats ACTUAL / FINAL, desglossades per funcionalitat

### F01/F02/F03/F04 — ACTUAL DESENVOLUPAT

```mermaid
flowchart TD
 A[Carregar alumnes-factura.php F01] --> B[Cerca UUID / número / inscripció F02]
 B --> C{Bridge SIF habilitat?}
 C -->|si| D[Search SIF + projecció]
 C -->|no| L[Fallback llegat explícit]
 D --> E{Resultat autoritzat?}
 E -->|si| F[Selector F03 i llista F04]
 E -->|cap resultat| L
 E -->|denegació/error| X[Error visible]
 L --> F
```

### F01/F02/F03/F04 — FINAL

```mermaid
flowchart TD
 A[Carregar pantalla autenticada F01] --> B[Validar criteris F02]
 B --> C[Autoritzar actor]
 C --> D[Filtrar per objecte i projecció]
 D --> E[Paginar resultats autoritzats]
 E --> F[Selector F03 o llista F04]
 B -->|invalid| X[422]
 C -->|denegat| Y[403]
 D -->|error servei| Z[Error sense fallback insegur]
```

### F05/F06/F07 — ACTUAL DESENVOLUPAT i FINAL

```mermaid
flowchart TD
 A[Clic detall F05] --> B{Factura SIF?}
 B -->|si| C[Vista SIF read-only]
 B -->|no| L[Vista llegada en convivència]
 C --> D{Document present? F06}
 D -->|si| E[UC-080: autoritzar i validar hash F07]
 D -->|no| P[Informar pendent/absent]
 E -->|OK| O[Stream bytes + auditar]
 E -->|error| X[Denegar + auditar]
 L --> H[Previsualització llegada read-only]
 H --> I[Descàrrega llegada sense mutar generada]
```

**FINAL:** eliminar la possibilitat de mutació des de F05, mantenir informació d'estat quan els bytes no estan disponibles, i retirar el fallback només amb cobertura d'històrics demostrada.

### AL-16/17/18 — FINAL

```mermaid
flowchart TD
 A[Clic a la fitxa alumne] --> B[Consultar per ID_INSC AL-16]
 B --> C{Quantes factures visibles?}
 C -->|0| N[Cap factura]
 C -->|1| V[Obrir UUID i modal AL-17]
 C -->|més d'una| S[Selector]
 S --> V
 V --> D{Descàrrega AL-18?}
 D -->|si| E[UC-080 autorització per document]
 D -->|no| F[Fi read-only]
 E --> F
```

## 6. Estats documentals (contracte FINAL UC-080)

```mermaid
stateDiagram-v2
  [*] --> NO_DOCUMENT
  NO_DOCUMENT --> PENDING: generació per UC-055/078 (extern UC-007)
  PENDING --> READY: document custodiat i verificat
  READY --> AUTHORIZED: actor/objecte vàlids
  READY --> DENIED: autorització/hash/storage incorrectes
  AUTHORIZED --> AUDITED_DOWNLOAD: bytes lliurats i traça
  DENIED --> AUDITED_FAILURE: denegació i traça
```

Aquest és **un model de criteris d'acceptació**, no una afirmació que aquestes siguin etiquetes d'estat literals de les taules.

## 7. Matriu UC → acció → pàgina → codi → dades → diagrama → prova → evidència

| Cas / acció | Pàgina / fitxer | Dades / mètode | UML | Proves versionades | Estat |
|---|---|---|---|---|---|
| F01 càrrega | `alumnes-factura.php` línia 61 | asset JS versió 1.5 a main | F01 | `Uc007IntranetBoundaryTest` | Implementat codi; runtime NO VERIFICAT |
| F02 cerca | `js/alumnes-factura.js` + `sifFactures.php` | `searchInvoices`, `InvoiceQueryService::search` | S1 / F02 | `InvoiceQueryServiceTest` | Paginació segura pendent |
| F03 coincidències | JS, wrapper consulta relacionada | ID_INSC, UUID_FACTURA | F03 | `Uc007IntranetBoundaryTest` | E2E pendent |
| F04 llista | JS i wrapper `mostrarTotesFacturesUsuari_Factures.php` | `Intranet.php`, `fact_rels` | S1 / F04 | boundary | GET fallback encara candidat al canvi |
| F05 detall | `query.php`, `InvoiceQueryGateway` | `view`, `factura`, `payment_allocation`, AEAT | S2 / F05 | `InvoiceQueryServiceTest` | SIF implementat; preprod pendent |
| F06 document | modal prev + model consulta | metadata `factura_documents` | F06 | `InvoiceQueryServiceTest` | bytes no acreditats |
| F07 descàrrega | `sifDocument.php`, `download.php` | `InvoiceDocumentAccessService::download` | S3 / F07 | `InvoiceDocumentAccessServiceTest` | runtime storage pendent |
| AL-16/17 | `alumnes-mostrar-alumne.js` | `view_by_enrollment`, modal | S3 / AL16–17 | `StudentEconomicMostrarAlumneBoundaryTest` | E2E pendent |
| AL-18 | JS fitxa alumne, `sifDocument.php` | documentId/actor | S3 / AL18 | `Uc007IntranetBoundaryTest` | E2E pendent |
| Rol FULL/MINIMAL | `InternalInvoiceScopeResolver` | `resolve`/policy | Classes/S2 | `InternalInvoiceScopeResolverTest` | Corregit i provat aïlladament en aquesta branca |
| Cadenes R1→R2 | `InvoiceReadRepository::findResolvedRelations` | `factura_rectificacio`, `fact_rels` | S2 | `InvoiceQueryServiceTest` | #219 candidat, MySQL pendent |

**Prova existent ≠ execució actual ≠ resultat verificat.** Per dades de prova i gates consulti's `02-proves-evidencies-i-gates.md`.
