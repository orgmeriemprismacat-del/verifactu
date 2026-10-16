# UC-011 — UML contrastats: ORIGINAL, DESENVOLUPAT a main i FINAL candidat

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-011.** La importació històrica ha de conservar l'origen i el tractament NO_VERIFACTU del builder, sense convertir la consulta d'un document antic en emissió nova.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

## Addenda UML contrastat 10/10/2026 — PR #338, sense integrar a main

**ACTUAL de codi:** `main@b0e78ccddde6be4e216fa4e75a60441e480bd65e`. **DESENVOLUPAT CANDIDAT:** `#338@f230c15551d81e39cec0e878aa3b82052433aebf` (draft). **ACTUAL PRODUCCIÓ: NO VERIFICAT.** U-09, U-10 i U-11 són només diagrames del desenvolupament candidat; no s'han d'interpretar com a classes/DDL de main ni com a flux desplegat.

### U-09 — Classes per identitat i preflight (DESENVOLUPAT #338, NO MAIN)

```mermaid
classDiagram
  class HistoricalInvoiceMigrationService {
    +importHistoricalInvoice(input) array
    -assertLegacySourceBinding(payload) int
    -reconcileLegacyIdentity(db,payload,result) void
    -reconcileBeforePaymentCoverage(db,payload,result) void
  }
  class HistoricalInvoiceLegacyCoverageRepository {
    +findClaim(db,legacyInvoiceId) array
    +claim(db,legacyInvoiceId,uuidFactura,idempotencyKey) void
  }
  class HistoricalInvoiceLegacyCoveragePreflight {
    +inspect(db) array
    -tableExists(db,table) bool
    -count(db,sql) int
  }
  class MigrationRunner {
    +migrate(db) array
    +files() array
    +inspect(db) array
  }
  class HistoricalInvoiceMigrationRepository
  class TransactionRunner
  HistoricalInvoiceMigrationService --> TransactionRunner
  HistoricalInvoiceMigrationService --> HistoricalInvoiceMigrationRepository
  HistoricalInvoiceMigrationService --> HistoricalInvoiceLegacyCoverageRepository
  MigrationRunner --> HistoricalInvoiceLegacyCoveragePreflight : gate només migració UC-011
```

**Fonts:** `HistoricalInvoiceMigrationService.php` blob `e9a7c8d87b3e00212fa3740d75671955d331363c`; `HistoricalInvoiceLegacyCoverageRepository.php` blob `d3bd6c0b0a4c5cf56b4392e42ee84025c373d395`; `HistoricalInvoiceLegacyCoveragePreflight.php` blob `4501cb6a259510c1590e53a44774970542340f3b`; `MigrationRunner.php` blob `d896ab8be5ddc173bd3e8696d013a5420e3c763b`. No duplicar classes de `sif/` ni utilitzar aquestes classes com a si ja fossin a `main`.

### U-10 — Seqüència importació i reclamació d'origen (DESENVOLUPAT #338)

```mermaid
sequenceDiagram
  autonumber
  actor Operador as Operador CLI
  participant CLI as process-historical-invoice-migration.php
  participant S as HistoricalInvoiceMigrationService
  participant B as HistoricalInvoicePayloadBuilder
  participant P as HistoricalInvoiceMigrationPreflight
  participant R as HistoricalInvoiceMigrationRepository
  participant L as HistoricalInvoiceLegacyCoverageRepository
  participant DB as PDO/TransactionRunner
  Operador->>CLI: payload JSON (no production)
  CLI->>S: importHistoricalInvoice(input)
  S->>B: build(input)
  S->>S: assertLegacySourceBinding(payload)
  alt alias contradictori o 0/no exactament una relació
    S--xCLI: validation abans de BEGIN
  else un origen coherent
    S->>DB: BEGIN
    S->>P: assertSafe(db,payload)
    S->>R: importHistoricalInvoice(db,payload)
    R-->>S: CREATED o REUSED
    S->>L: findClaim(db,legacyId) FOR UPDATE
    alt claim absent
      S->>L: claim(db,legacyId,uuid,idempotencyKey)
      Note right of L: tres UNIQUE impedeixen doble origen
    else claim existent coherent
      L-->>S: reutilitzar claim
    else claim de factura o clau diferent
      S--xDB: conflict 409
      DB-->>CLI: ROLLBACK
    end
    S->>S: reconcileBeforePaymentCoverage (E_FACT)
    S->>DB: appendAudit i COMMIT
    S-->>CLI: UUID i resultat o error
  end
```

**Nota:** la seqüència mostra els mètodes del servei candidat. `process-historical-invoice-migration.php` roman a main amb bloqueig de producció, i el candidat #338 no el modifica. Les comprovacions reals de concurrència/retry i rollback MySQL no estan acreditades.

### U-11 — Activitats per esquema/preflight (DESENVOLUPAT #338, sense aprovació productiva)

```mermaid
flowchart TD
  START([Inici MigrationRunner.migrate]) --> LEDGER[Validar ledger i SHA de totes les migracions]
  LEDGER --> NEXT{Migració pendent?}
  NEXT -- no --> SKIP[Ometre fitxer ja aplicat]
  NEXT -- sí --> UC{És UC-011 legacy identity?}
  UC -- no --> OTHER[Aplicar migració ordinària sota controls generals]
  UC -- sí --> PF[HistoricalInvoiceLegacyCoveragePreflight.inspect - SELECT]
  PF --> CLEAN{schema_state NOT_APPLIED i blocking_count 0?}
  CLEAN -- no --> STOP([Bloquejar abans del DDL])
  CLEAN -- sí --> DDL[CREATE TABLE i backfill amb UNIQUE - CHECK - FK]
  DDL --> ERR{SQL falla?}
  ERR -- sí --> PARTIAL([NO-GO: possible DDL parcial sense ledger])
  ERR -- no --> RECORD[Registrar SHA al ledger]
  RECORD --> NEXT
  OTHER --> NEXT
  SKIP --> FIN([Fi o següent migració])
```

**Limitacions comprovades:** el preflight detecta orfes, duplicats, absències de relació origen i discrepàncies de ledger, però l'interval entre comprovació i DDL no és atòmic. Exigeix congelar mutacions i provar recuperació en MySQL 8 abans d'activar la migració. SQL candidat: `2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql` blob `60f5281411f27442afe8833560b9d01886fac6db`.

**Cobertura revisada:** 3 diagrames nous U-09/U-10/U-11, contrastats estàticament amb blobs #338. **No** render Mermaid executat, **no** diagrames runtime de producció, **no** prova E2E. Les U-01–U-08 conservades descriuen el tall de `main` i els objectius candidats #222 segons les seves etiquetes.

---


**Tall de codi:** `main@f237ad44d5728f9ee6a0f530fe60087fd363307b`. **Candidat de disseny/implementació no integrada:** PR #222, head `25dc437a2fd91dfa2630fb18ac0480fd6db48154`. **ACTUAL PRODUCCIÓ: NO VERIFICAT.** Diagrames estàtics no substitueixen proves ni desplegaments.

La versió històrica dels UML continua a `documentacio-pendent-validacio/07-uml-integrat/uc-011-*.md`. Les relacions d'aquest document s'han separat perquè un UML “ACTUAL” no pugui contenir classes que només existeixen a la PR #222. Les etiquetes U-01...U-07 corresponen a la [matriu de traçabilitat](01-fitxa-i-tracabilitat-2026-10-09.md).

## U-01 — Casos d'ús i actors per canal

```mermaid
flowchart LR
    OP["Operador tècnic CLI"] --> PRE["Preview de JSON / A-01"]
    OP --> RUN["Importar / reutilitzar / A-02"]
    OP --> INV["Inventari i preflight / A-05/A-06"]
    OP --> DOC["Custodiar originals / A-07"]
    ACC["Operador intranet"] --> VISTA["Consultar factura / UC-007 / A-09"]
    VISTA --> GUARD["Prohibir mutació legacy coberta / A-08"]
    FISC["Responsable fiscal / FINAL"] --> APR["Aprovar lot + release + evidència / A-14"]
    APR --> RUNPROD["Executar migració amb gate / FINAL"]
    RUNPROD --> REC["Conciliar evidència material / A-15"]
```

- **MAIN**: A-01/A-02/A-05/A-06/A-07 CLI no-production; el guard de la intranet és un component compartit i no un executor de migració.
- **#222**: autorització productiva, unicitat per legacy_id i conciliació material; **pendent merge/test/prod**.
- **ORIGINAL**: el flux d'edició/anul·lació de factura té botons/modal i endpoints GET, però no realitza importació UC-011 al SIF.

## U-02 — Classes DESENVOLUPADES / main

```mermaid
classDiagram
    class HistoricalInvoiceMigrationService {
      +importHistoricalInvoice(input) array
      -reconcileBeforePaymentCoverage(db,payload,result) void
      -appendAudit(db,payload,result) array
    }
    class HistoricalInvoicePayloadBuilder {
      +build(input) array
    }
    class HistoricalInvoiceMigrationPreflight {
      +assertSafe(db,payload) void
    }
    class HistoricalInvoiceMigrationRepository {
      +importHistoricalInvoice(db,payload) array
      +findByIdempotencyKey(db,key,forUpdate) array
    }
    class InvoiceBeforePaymentCoverageRepository
    class TransactionRunner
    class OperationalEventRepository
    class SifAuditEventRepository
    class PayloadIdempotencyValidator
    class UuidGenerator

    HistoricalInvoiceMigrationService --> HistoricalInvoicePayloadBuilder
    HistoricalInvoiceMigrationService --> HistoricalInvoiceMigrationPreflight
    HistoricalInvoiceMigrationService --> HistoricalInvoiceMigrationRepository
    HistoricalInvoiceMigrationService --> InvoiceBeforePaymentCoverageRepository
    HistoricalInvoiceMigrationService --> TransactionRunner
    HistoricalInvoiceMigrationService --> OperationalEventRepository
    HistoricalInvoiceMigrationService --> SifAuditEventRepository
    HistoricalInvoiceMigrationRepository --> PayloadIdempotencyValidator
    HistoricalInvoiceMigrationRepository --> UuidGenerator
```

Contrastat amb `sif/src/Service/HistoricalInvoiceMigrationService.php`, `sif/src/Service/HistoricalInvoiceMigrationPreflight.php`, `sif/src/Service/HistoricalInvoicePayloadBuilder.php`, `sif/src/Repository/HistoricalInvoiceMigrationRepository.php` a `main`. **Aquest UML no inclou les classes de claim `historical_invoice_legacy_coverage` que només són a #222.**

## U-03 — Seqüència DESENVOLUPADA / CLI process a main

```mermaid
sequenceDiagram
  autonumber
  actor Operador
  participant CLI as process-historical-invoice-migration.php
  participant S as HistoricalInvoiceMigrationService
  participant B as HistoricalInvoicePayloadBuilder
  participant T as TransactionRunner/DB
  participant P as HistoricalInvoiceMigrationPreflight
  participant R as HistoricalInvoiceMigrationRepository
  participant C as InvoiceBeforePaymentCoverageRepository
  participant A as OperationalEventRepository / SifAuditEventRepository
  Operador->>CLI: --payload-file=JSON
  CLI->>CLI: verificar PHP_SAPI=cli i env!=production
  CLI->>S: importHistoricalInvoice(input)
  S->>B: build(input)
  B-->>S: payload canònic o error
  S->>T: BEGIN
  S->>P: assertSafe(db,payload)
  P->>T: SELECT número/seqüència FOR UPDATE
  alt conflicte numeració o seqüència
    P--xS: error de domini
    T-->>Operador: rollback / sortida !=0
  else lliure o reús compatible
    S->>R: importHistoricalInvoice(db,payload)
    R->>T: SELECT IDEMPOTENCY_KEY FOR UPDATE
    alt mateixa clau i hash material equivalent
      R-->>S: REUSED
    else clau igual, material divergent
      R--xS: conflict
      T-->>Operador: rollback / sortida !=0
    else clau nova
      R->>T: INSERT factura, factura_linia, fact_rels, document metadata?
      R-->>S: CREATED UUID
    end
    opt legacy_e_fact=1
      S->>C: findClaims/claim sobre INSCRIPCIO
      C->>T: validar claims o CONFLICT
    end
    S->>A: append operational_event i sif_audit_event
    S->>T: COMMIT
    S-->>CLI: uuid, num_visible, AEAT=NO_VERIFACTU
    CLI-->>Operador: resposta JSON
  end
```

**No** `factura_registres`, `fiscal_queue`, `payment_transaction`, `fiscal_sequence.UPDATE`. La lectura de `fiscal_sequence` sí és pertinent. L'execució d'aquest diagrama en MySQL continua **NO VERIFICADA en aquest paquet**.

## U-04 — Activitats per acció CLI (main)

```mermaid
flowchart TD
  S([Inici]) --> MODE{Canal CLI i no PROD?}
  MODE -- no --> STOP([Error / NO-GO])
  MODE -- sí --> ACTION{Acció}
  ACTION -- Preview A-01 --> JSON[Carregar JSON]
  JSON --> BUILD[Builder: validesa, dates, sèrie, fiscalitat]
  BUILD -->|invàlid| STOP
  BUILD -->|vàlid| OUTPUT[Mostrar payload normalitzat sense DB]
  ACTION -- Inventari A-05 --> READ[SELECT read-only web.factures i SIF]
  READ --> DIFF[Classificar ambigüitats, omissions, discrepàncies]
  DIFF --> REPORT[Resum agregat i indicadors]
  ACTION -- Preflight A-06 --> CHECK[Inventari + storage + flags cut-over]
  CHECK --> READY{Checks satisfactoris?}
  READY -- no --> WAIT([NO-GO / exit 2])
  READY -- sí --> OK([Aptitud tècnica condicionada, no PROD])
  ACTION -- Importar A-02 --> PROCESS[Transacció U-03]
  PROCESS --> FIN([Resultat o rollback])
```

## U-05 — Documents i custòdia

```mermaid
flowchart TD
  SRC[PDF/XML original local o font controlada] --> CT["HistoricalInvoiceDocumentCustodyService::custody"]
  CT --> FS{Arxiu vàlid, límit, hash i root privat?}
  FS -- no --> DENY([Rebutjar sense donar-lo per custodiat])
  FS -- sí --> STORE[PrivateDocumentStore / còpia privada i STORAGE_REF]
  STORE --> META[Enllaçar factura_documents i registrar auditoria]
  META --> CHECK[Inventari verifica storage/hash i contingut si disponible]
  CHECK --> MATCH{Coincideixen els bytes d'origen?}
  MATCH -- no --> BLOCK([No reconciliat])
  MATCH -- sí --> COMPLETE([Custòdia local acreditable amb evidència])
```

A **main** existeix custòdia CLI no-production; l'evidència de bytes originals reals i l'aprovació fiscal **no** s'han aportat al tall. El `HistoricalInvoiceCustodyProductionGate` apareix només a **#222**. La verificació material completa requereix un lot real, no un diagrama.

## U-06 — Original / consulta i cut-over (no executor UC-011)

```mermaid
sequenceDiagram
  autonumber
  actor U as Usuari intranet
  participant O as original/alumnes-factura.js
  participant L as original/guardarDadesFactura_Factures.php o anularFactura_Factures.php
  participant N as codi-drive/alumnes-factura.js (còpia)
  participant Q as alumnes/sifFactures.php
  participant G as intranet/SifLegacyInvoiceMutationGuard.php
  participant S as SIF consulta UC-007
  Note over O,L: ORIGINAL snapshot: edició/anul·lació legacy via GET
  U->>O: clic editar/anul·lar
  O->>L: GET amb paràmetres de mutació
  Note over N,S: DESENVOLUPAT en còpia, NO acredita PROD
  U->>N: cercar factura
  N->>Q: POST cerca SIF-first
  Q->>S: consulta SIF
  S-->>Q: resultat o estat d'error
  Q-->>N: resposta
  opt intent de mutar un origen governat pel SIF, si flags actius
    L->>G: assertLegacyMutationAllowed(actor,legacy_id)
    G->>S: comprovar cobertura
    alt factura coberta
      G--xL: bloquejar (409)
    else consulta no disponible
      G--xL: fail-closed (503)
    else lliure segons governança
      G-->>L: continuar flux llegat
    end
  end
```

L'opt del guard descriu el **flux objectiu governat** i la seva superfície de codi desenvolupat; **no pressuposa que el fitxer original conté el guard** ni que el cut-over hagi estat desplegat. La comprovació dels endpoints modificats en `codi-drive/`/PR d'altres UC i la prova `sif_pre` són necessàries.

## U-07 — FINAL candidat a PR #222 (encara no main)

```mermaid
sequenceDiagram
  autonumber
  actor OP as Operador autoritzat
  participant I as Inventari/Preflight per candidat
  participant B as PayloadBuilderFactory single-issuer
  participant L as HistoricalInvoiceLegacyCoverageRepository
  participant E as PreflightEvidenceVerifier
  participant AU as InternalApiAuthenticator
  participant G as HistoricalInvoiceProductionGate
  participant M as HistoricalInvoiceMigrationService
  participant V as Material/ReconciliationEvidenceVerifier
  OP->>I: inventari i payload de lot en sif_pre
  I->>B: validar/normalitzar emissor i dades
  I->>L: verificar origin legacy_id i E_FACT
  I-->>OP: preflight per candidat / SHA-256 exacte
  OP->>AU: actor/rol/request/timestamp + HMAC
  AU-->>OP: context autentificat (o 401/403)
  OP->>E: prova sif_pre aprovada i hash exacte
  E-->>OP: evidència verificada (o error)
  OP->>G: release, lot, hash, emissor, rol, aprovació
  alt falta evidència, flag PROD, expiració o mismatch
    G--xOP: DENEGAR
  else gate obert i autoritzat
    OP->>M: importHistoricalInvoice(payload)
    M->>L: claim únic dins transacció
    M-->>OP: UUID, estats, audit (o rollback)
    OP->>V: verificació material + storage + lot complet
    V-->>OP: fully_reconciled o NO-GO
  end
```

Aquest és un **FINAL candidat**, no afirmació d'execució ni permís productiu. Les classes de #222 existeixen en blobs, però requereixen reconciliar 62 fitxers, migrations, seguretat i proves. La política **single issuer** és explícita: no interpretar-la com a suport multiemissor.

## U-08 — Estats i dades d'importació / objectiu

```mermaid
stateDiagram-v2
  [*] --> ORIGINAL_ISSUED: factura emesa abans del SIF
  ORIGINAL_ISSUED --> INVENTORIED: inventari read-only
  INVENTORIED --> BLOCKED: ambigüitat, seqüència, document o fiscalitat
  INVENTORIED --> PREFLIGHT_OK: controls superats
  PREFLIGHT_OK --> IMPORTED: CREATE idempotent
  PREFLIGHT_OK --> IMPORTED: REUSE mateix origen/material
  PREFLIGHT_OK --> BLOCKED: conflicte 409 / rollback
  IMPORTED --> MATERIAL_PENDING: pendent original físic/evidència
  MATERIAL_PENDING --> RECONCILED: storage + hash + origen + lot aprovats
  MATERIAL_PENDING --> BLOCKED: diferència material o prova caducada
  RECONCILED --> [*]: només amb evidència de lot
```

Aquests són estats **del procés de governança** per facilitar el control, **no una columna d'estats implementada literalment**. L'estat fiscal persistit de la factura importada continua sent `HISTORICAL / NO_VERIFACTU`.

```mermaid
erDiagram
  LEGACY_FACTURES ||--o| HISTORICAL_INVOICE_LEGACY_COVERAGE : "1 origen = 1 claim FINAL #222"
  FACTURA ||--o{ FACTURA_LINIA : contains
  FACTURA ||--o{ FACT_RELS : links
  FACTURA ||--o{ FACTURA_DOCUMENTS : archives
  FACTURA ||--o{ OPERATIONAL_EVENT : logs
  FACTURA ||--o{ SIF_AUDIT_EVENT : audits
  FACTURA ||--o{ INVOICE_BEFORE_PAYMENT_COVERAGE : "E_FACT / ORIGIN"
  HISTORICAL_INVOICE_LEGACY_COVERAGE }o--|| FACTURA : "UUID_FACTURA"
```

**Important:** el diagrama ER és conceptual per a la relació amb el llegat i les traces: `LEGACY_FACTURES` és en una altra BD i els esdeveniments poden referenciar per identificador lògic; **no pressuposa FK física cross-DB ni en les taules d'auditoria**. `historical_invoice_legacy_coverage` només existeix a #222. Per a SQL real, veure la migració d'aquesta PR i els repositoris versionats.

## Estat de validació dels UML

| Diagrama | Contrast de fitxers | Prova runtime | Desplegament |
|---|---|---|---|
| U-01/U-02/U-03/U-04 | Acreditat estàticament contra classes i scripts de `main` | **NO EXECUTADA** | **NO VERIFICAT** |
| U-05/U-06 | Fonts original, main i codi-drive; no s'han equiparat a PROD | **NO EXECUTADA** | **NO VERIFICAT** |
| U-07 | Blobs de PR #222 i metadades del draft | **NO EXECUTADA** | **NO VERIFICAT** |
| U-08 | Model conceptual amb etiquetes explícites de fase | **NO EXECUTADA** | **NO VERIFICAT** |

**Criteri de tancament dels diagrames:** executar les proves dirigides, validar noms de mètodes/DDL en candidata reconciliada i conservar hash, context, resultat i evidència `sif_pre`. L'existència del diagrama no acredita l'acceptació productiva.
