# UC-001 — UML ACTUAL (codi desenvolupat a main) i FINAL (09/10/2026)

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-001.** Emissió i reús són responsabilitat del nucli; document, cobrament i acceptació AEAT tenen estats separats. La fitxa no pot presentar la disponibilitat del PDF com a condició equivalent a factura emesa.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**NOTA OBLIGATÒRIA:** ACTUAL en aquests diagrames significa **codi observat al repositori** `main@3951b6a0d2e4513b7b65e92f855929c87371e8f8`, **no** versió desplegada. FINAL inclou parts pendents. Fonts i línies a [01-inventari-i-tracabilitat](01-inventari-i-tracabilitat-2026-10-09.md). Validació gràfica/render de Mermaid i acceptació funcional d'entorn: **PENDENTS**.

## D-00 · Casos d'ús / actors i fronteres

```mermaid
flowchart LR
  Portal["Ecommerce / intranet"] --> Adaptador["Adaptadors autoritzats"]
  Operator["Operador intranet"] --> Adaptador
  Redsys["Redsys: callback validat"] --> W["Worker i handler Redsys"]
  W --> S["UC-001 Emetre o reutilitzar factura"]
  Adaptador --> S
  UC004["UC-004 factura abans de cobrar"] --> S
  S --> UC008["UC-008 cua AEAT postcommit"]
  S --> UC002["UC-002 cobrament / conciliacio"]
  Consulta["UC-007 consulta, read-only"] --> SIFQ["Consulta SIF (separada d'emissio)"]
  Edicio["UC-005 rectificacions"] --> S
```

La línia d'UC-007 a consulta SIF és **lectura**, no la invocació del generic endpoint. L'actor navegador no pot cridar directament UC-001 com una API pública.

## D-01 · Seqüència ACTUAL de l'emissió genèrica (granularitat endpoint/servei)

```mermaid
sequenceDiagram
  autonumber
  participant A as Adaptador intern
  participant H as issue.php
  participant Auth as InternalApiAuthenticator
  participant Scope as InternalInvoiceIssueScopeResolver
  participant Pol as InternalInvoiceIssuePayloadPolicy
  participant S as InvoiceService
  participant V as InvoicePayloadValidator
  participant CO as CommercialOperationRepository
  participant FY as FiscalYearResolver
  participant Seq as FiscalSequenceRepository
  participant IR as InvoiceRepository
  participant DB as MySQL SIF
  A->>H: POST signat cos cru REQUEST_ID
  H->>Auth: authenticate(server, body, POST, signed_path)
  Auth->>DB: anti-replay
  Auth-->>H: actor
  H->>Scope: resolve(actor)
  H->>Pol: prepare(payload, actor)
  Note over H,Pol: bloqueja REDSYS/UC-004; AEAT natiu prohibit
  H->>S: issueInvoice(payload)
  S->>V: validate(payload)
  S->>DB: BEGIN
  S->>IR: findByIdempotencyKey(..., forUpdate)
  alt retry existent
    S->>S: withOriginalInvoiceFiscalYear
    S->>S: existingResultWithPaymentIfPresent
    Note over S: idempotencia/assignacio coherent o CONFLICT
  else nova factura
    S->>CO: assertCommercialCoverageAvailable (nomes amb uuid_operation)
    CO->>DB: findBySource ... FOR UPDATE
    S->>FY: resolveNewInvoiceYear
    S->>Seq: next(series, fiscalYear)
    S->>IR: lockChainState
    S->>IR: createInvoiceGraph
    IR->>DB: check issuedAt year i freeze fiscal snapshot
    IR->>DB: factura + linies + registre + control + cua + relacions
    opt uuid_operation_line
      IR->>DB: commercial_operation_line FOR UPDATE + link
    end
    S->>CO: linkInvoice si uuid_operation
    opt payment inicial
      S->>S: requiredInitialPaymentMovementDate
      S->>DB: payment_transaction + allocation
    end
    S->>DB: operational_event + sif_audit_event
  end
  S->>DB: COMMIT
  S-->>H: UUID i estats
  H-->>A: JSON
```

**Detall crític:** el ramal `uuid_operation` absent no passa per coverage comercial global. La guarda de canvi d'any es fa dins `InvoiceRepository::createInvoiceGraph`, després de la reserva de seqüència i abans de persistir; el rollback manté consistència transaccional.

## D-02 · Components i integracions ACTUALS

```mermaid
flowchart TB
  API["API interna issue.php"] --> AUT["Auth HMAC + scope + policy"]
  AUT --> I["InvoiceService / TransactionRunner"]
  CURS["Checkout curs validat"] --> RED["Handlers Redsys"]
  PACK["Pack / Grup / Regal / USOC"] --> RED
  RED --> I
  MAN["Builders manuals"] --> I
  UC004["UC-004 coverage abans de pagament"] --> I
  I --> R["InvoiceRepository"]
  I --> C["CommercialOperationRepository"]
  I --> P["PaymentRepository"]
  R --> FS["FiscalSnapshotFactory"]
  FS --> RS["RegistrationSnapshot"]
  RS --> FM["Aeat FiscalMapper"]
  FM --> FC["Registre AEAT"]
  R --> T[("MySQL: factura, linia, registre, control, cadena, cua")]
  P --> T
  C --> T
  T --> AW["Worker AEAT postcommit"]
  AW --> AEAT["AEAT / resposta i evidencia"]
  WEB["alumnes-factura.js: UC-007"] --> CONSULTA["Proxy consulta SIF read-only"]
  WEB --> LEG["AJAX llegat editar / anul-lar"]
  LEG --> GUARD["LegacyInvoiceMutationAuthorization + SifLegacyInvoiceMutationGuard"]
  GUARD --> CONSULTA
```

**Límit de verificació:** per PACK/GRUP/REGAL/USOC/MANUAL és la convergència arquitectònica; no implica operació i línia comercial autoritatives de totes les variants.

## D-03 · Classes ACTUALS del core (mètodes contrastats)

```mermaid
classDiagram
  class InvoiceService {
    +issueInvoice(payload, beforeCommit) array
    -createOrReuseInvoice(payload, beforeCommit) array
    -assertCommercialCoverageAvailable(db, payload) void
    -requiredInitialPaymentMovementDate(payment) string
  }
  class InvoicePayloadValidator {
    +validate(payload) array
  }
  class FiscalYearResolver {
    +currentIssueYear() int
    +resolveNewInvoiceYear(requestedYear) int
  }
  class CommercialOperationRepository {
    +findBySource(db, sourceType, sourceId, forUpdate) array
    +findByUuid(db, uuid, forUpdate) array
    +linkInvoice(db, operationUuid, invoiceUuid) void
  }
  class FiscalSequenceRepository {
    +next(db, series, year) int
  }
  class InvoiceRepository {
    +findByIdempotencyKey(db, key, forUpdate) array
    +lockChainState(db) array
    +createInvoiceGraph(db, payload, seq, chainState) array
    -assertOperationLineMaterialization(db, payload, line, uuidLine) void
  }
  class FiscalSnapshotFactory {
    +freeze(payload, invoiceNumber, issuedAt) array
  }
  class RegistrationSnapshot {
    +invoice(db, chain, snapshot, issuedAt) array
  }
  class FiscalMapper {
    +map(snapshot) array
  }
  InvoiceService --> InvoicePayloadValidator
  InvoiceService --> FiscalYearResolver
  InvoiceService --> CommercialOperationRepository
  InvoiceService --> FiscalSequenceRepository
  InvoiceService --> InvoiceRepository
  InvoiceRepository --> FiscalSnapshotFactory
  InvoiceRepository --> RegistrationSnapshot
  RegistrationSnapshot --> FiscalMapper
```

### D-03F · Classes FINAL / extensió pendent

```mermaid
classDiagram
  class CanonicalCommercialCoverage {
    <<PENDENT transversal>>
    +classifyFiscalObligation(source, product, lifecycle)
    +lockAndRejectDuplicateCoverage(db, obligation)
  }
  class CommercialOperationLineAdapter {
    <<PENDENT tots els productes>>
    +stageAuthoritativeLines(source)
  }
  class InvoiceService {
    <<IMPLEMENTAT core>>
    +issueInvoice(payload)
  }
  class FiscalYearResolver {
    <<IMPLEMENTAT F-107>>
  }
  class FiscalMapper {
    <<IMPLEMENTAT F-112>>
  }
  CanonicalCommercialCoverage --> InvoiceService
  CommercialOperationLineAdapter --> InvoiceService
  InvoiceService --> FiscalYearResolver
  InvoiceService --> FiscalMapper : via repository and snapshot
```

Els noms `CanonicalCommercialCoverage` i `CommercialOperationLineAdapter` són **responsabilitats proposades, no classes existents**. No utilitzar-los com a evidència d'implementació.

## D-04 · Activitat ACTUAL per acció d'emissió/reús

```mermaid
flowchart TD
  A["POST intern"] --> B{"Auth, rol i policy valids?"}
  B -- "No" --> E1["401/403/422: no emetre"]
  B -- "Si" --> C["Validar payload / total / AEAT server-owned"]
  C --> D{"Clau existent?"}
  D -- "Si" --> R{"Snapshot i payment originals coincideixen?"}
  R -- "No" --> E2["409 sense nova factura"]
  R -- "Si" --> U["Reutilitzar UUID; registrar traça"]
  D -- "No" --> G{"Coverage si uuid_operation disponible"}
  G -- "Ja cobert" --> E2
  G -- "No cobert o no aplicable" --> FY{"Any fiscal correcte?"}
  FY -- "No" --> E3["422; rollback"]
  FY -- "Si" --> N["Reservar sequencia i cadena"]
  N --> NC{"Any del registre coincideix amb sequencia?"}
  NC -- "No" --> E3
  NC -- "Si" --> I["Snapshot fiscal + mapper AEAT + registre/control/cua"]
  I --> L{"Linia comercial coherent si escau?"}
  L -- "No" --> E2
  L -- "Si" --> P{"Payment inicial?"}
  P -- "Si" --> M{"movement_date valida?"}
  M -- "No" --> E3
  M -- "Si" --> W["Persistir payment / allocation"]
  P -- "No" --> AU["Audit event i projeccio estats"]
  W --> AU
  AU --> COM["COMMIT"]
  U --> COM
  E2 --> RB["ROLLBACK si transaccio activa"]
  E3 --> RB
```

## D-05 · Activitats ACTUALS de la pàgina intranet / per apartat

```mermaid
flowchart TD
  U["Usuari a alumnes-factura.php"] --> JS["/js/alumnes-factura.js?ver=1.5"]
  JS --> S["Cerca: uc007SifSearch POST sifFactures.php"]
  S --> Q{"Resultat SIF?"}
  Q -- "Si" --> MOD["Modal consulta read-only"]
  MOD --> DOC["Descarregar: POST sifDocument.php"]
  MOD --> REC["Si UC-005 habilitat: preview/confirm rectificativa"]
  Q -- "No / no representable" --> LEG["Fallback cerca llegat"]
  LEG --> MODLEG["Modal consultiu: JS elimina .editar-apartat / .save-result / .cancelar-apartat"]
  LEG --> HIDE["Llistat: JS elimina .anula-factura"]
  OTHER["Altres consumidors potencials NO INVENTARIATS"] --> SAVE["POST guardarDadesFactura_Factures.php"]
  OTHER --> CANCEL["POST anularFactura_Factures.php"]
  SAVE --> GUARD["Sessio + rol + same-origin + guard SIF"]
  CANCEL --> GUARD
  GUARD --> ALLOW{"Factura SIF coberta? flags actius?"}
  ALLOW -- "Si" --> DENY["409 bloquejar mutacio llegada"]
  ALLOW -- "No" --> VAL["Només circuit legacy autoritzat"]
  ALLOW -- "Consulta SIF indisponible / flags actius" --> FAIL["503 fail-closed"]
```

**Important:** gràfic de **còpia desenvolupada a `codi-drive/`**, no desplegada ni promoguda a `intranet/`. En el JS examinat (`alumnes-factura.js` aprox. línies 919–980), els resultats eliminen `.anula-factura` i el modal elimina `.editar-apartat`, `.save-result` i `.cancelar-apartat`. Això NO permet concloure que els endpoints mutadors no tinguin altres consumidors; s'han de localitzar abans de promocionar-los. Quan el SIF no respon i el guard és actiu el flux ha de ser fail-closed, no bypass. Desplegament NO VERIFICAT.

### D-05F · Activitat FINAL de cobertura universal

```mermaid
flowchart TD
  A["Canal: curs / pack / grup / regal / USOC / manual"] --> B["Determinar obligacio comercial i lifecycle"]
  B --> C["Persistir operacio i linies comercials autoritatives"]
  C --> D{"Operacio existent / origen ja facturat?"}
  D -- "Equivalent" --> R["Retornar mateixa factura"]
  D -- "Duplicacio conflictiva" --> X["409 + incidencia traçada"]
  D -- "Nova" --> E["InvoiceService: transaccio, fiscal year, numero, AEAT snapshot"]
  E --> F["Links operacio - linies - factura"]
  F --> G["Commit: audit + cua AEAT"]
  G --> H["Evidencia de preproduccio per canal"]
```

Aquest flux FINAL és **parcialment implementat**; en especial la materialització comercial universal encara no està acreditada.

## D-06 · Estats diferenciats

```mermaid
stateDiagram-v2
  [*] --> Validacio
  Validacio --> Rebutjat: auth, payload, coverage o any incorrectes
  Validacio --> Reutilitzat: idempotencia equivalent
  Validacio --> TransaccioNova: nova factura valida
  TransaccioNova --> Rebutjat: rollback o conflicte
  TransaccioNova --> EmesaLocal: commit fiscal correcte
  EmesaLocal --> EnCuaAEAT: outbox fiscal
  EnCuaAEAT --> EnRevisio: resultat remot incert
  EnCuaAEAT --> RespostaAEAT: resposta/evidencia terminal
  EnRevisio --> RespostaAEAT: reconciliacio amb evidencia
  RespostaAEAT --> DocumentPendent: generacio document independent
  DocumentPendent --> DocumentDisponible: worker documental
```

Aquest diagrama separa **estat fiscal local, intent remot AEAT, cobrament i document**; no obliga que els passos finals succeeixin síncronament ni declara verificat el contacte real amb AEAT.

## Contrastos / pendents de validació UML

- `D-01/D-03/D-04`: funcions confrontades amb `sif/src/Service/InvoiceService.php@4aeade7...`, `sif/src/Repository/InvoiceRepository.php@8979d8...`, `FiscalYearResolver@74970ea...` i `CommercialOperationRepository@b3d646...`.
- `D-02`: cal inspecció de tots els handlers/callers transversals i dels seus tests, especialment variants Redsys.
- `D-05`: codis `codi-drive/intranet-actual` contrastats parcialment amb `original/intranet/`; dependències i E2E no tancats.
- Render Mermaid, resultat real de les proves, permisos amb sessió, MySQL concurrència i manifests de desplegament: **PENDENTS**. No etiquetar aquests diagrames com a 'VERIFICATS' fins superar els gates.

## D-07 — Frontera CSRF de mutació, DESENVOLUPAT aïllat vs FINAL connectat

El nou `intranet/IntranetMutationCsrf.php` aporta **només** `token($scope)` i `assertValid($scope, $server)`. El `main` de partida no incorpora encara cap pàgina/JS/endpoint que els invoqui. Per tant no s'ha d'afegir aquest control als fluxos ACTUAL de les pantalles. Vegeu els [dos diagrames de seqüència per acció del lot 4](07-csrf-preparacio-i-integracio-2026-10-09.md): primer prova CLI de la classe desenvolupada i després target FINAL (token pàgina → header JS → assert servidor → guard SIF → writer sota control de concurrència). **Render i HTTP pendents.**
