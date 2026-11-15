# UC-055 — Fitxa funcional i UML vigents del codi auditat (29/10/2026)

> **Estat d'aquest document:** consolidació DOCUMENTAL en branca, pendent de revisió i merge. **Codi auditat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. No acredita desplegament, QA real ni compliment fiscal complet. La referència a `main` és una fotografia; cal revalidar davant canvis posteriors.
>
> **Codi UC-055 implementat a main** per #1170, #1177, #1289; documentació de postmerge #1305. L'auditoria de codi i els resultats previs són a [16-auditoria-postmerge-main-2026-10-24.md](16-auditoria-postmerge-main-2026-10-24.md), [evidència JSON](../../05-proves-i-evidencies/UC-055/2026-10-24-main-postmerge-static.json) i [issue operativa #1087](https://github.com/orgmeriemprismacat-del/verifactu/issues/1087).
>
> **Substitució de vigència, no supressió:** la [fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-055.md) i l'[UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-055-custodiar-reintentar-documents.md) són antecedents, no especificacions actuals. L'UML històric etiquetava components avui existents com a «DISSENY».

## 1. Identificació, objectiu i frontera

- **ID / nom:** UC-055 · Generar, reintentar i custodiar documents fiscals; frontera concreta: jobs, versions, publicació de bytes, custòdia privada, integritat i reconciliació d'incidències.
- **Objectiu:** produir i conservar una representació PDF amb QR d'una factura ja emesa i verificar-ne la integritat sense alterar la factura, el registre fiscal, la cadena AEAT o cap cobrament si la generació/reintent falla.
- **Actors:** productor fiscal automàtic SIF (disparador), worker documental CLI (execució), responsable d'operacions (diagnòstic/recovery autoritzat), servei consumidor SIF i canal INTRANET (consulta/descàrrega delegada a UC-080). No és un cas d'usuari de pantalla autònom.
- **Abast actual efectiu:** generació PDF amb QR integrat; job idempotent `document_job`; custòdia immutable; metadata `factura_documents`; reintent, expiració lease i incidència; lectura autoritzada i auditable per UC-080.
- **Fora de l'abast:** emissió/rectificació, pagament, XML de registre AEAT, Facturae/XML lliurable separat, PNG QR independent, correus efectivament lliurats, activar gates o fer desplegaments. Decisió de formats: [DEC-UC078-FORMATS](../../../00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md).
- **Impacte fiscal:** **indirecte i documental**. Es representa informació fiscal congelada i el QR exigible a la factura; UC-055 no crea registres fiscals d'ALTA/ANUL·LACIÓ ni encadena nous hashes tributaris en un retry. Emissió i AEAT pertanyen als serveis SIF compartits.

## 2. Contracte funcional ACTUAL

### Precondicions

1. Existeix `factura.UUID_FACTURA`, l'ALTA fiscal i el snapshot immutable coherent, recuperable per `InvoiceDocumentSnapshotRepository::loadFrozen`.
2. El productor central `InvoiceService::issueInvoice` ha encolat o reutilitzat el job PDF en la transacció de factura mitjançant `withPdfJob`. L'encolat de suport `InvoiceBeforePaymentDocumentQueueService::ensurePdf` també és idempotent.
3. `SIF_DOCUMENT_ROOT` resol en una carpeta privada escrivible fora del DocumentRoot; configuració del generador i renderer PDF/QR disponible. El worker no comença SQL si falla aquest guard.
4. Hi ha esquema i permisos per `document_job`, `factura_documents`, `fiscal_document_access` i incidències; **l'existència de les migracions a Git no verifica la BD de cap host**.

### Dades d'entrada, sortida i persistència

| Element | Actual |
| --- | --- |
| Input d'encolat | `UUID_FACTURA`, tipus `PDF`, `GENERATOR_VERSION`, `CORRELATION_ID`; clau idempotent derivada pel repositori |
| Input del worker | Job elegible `PENDING/RETRY`, snapshot fiscal congelat, storage privat, versió i URL fiscal/QR |
| Sortida del worker | `COMPLETED` amb `FACTURA_DOCUMENT_ID`, `STORAGE_KEY`, `OUTPUT_HASH` o `RETRY/ERROR` i motiu/incidència |
| Metadades del document | `factura_documents`: el productor UC-055 persisteix `UUID_FACTURA`, `TIPUS`, `PATH_FITXER`, `HASH_FITXER`, `ESTAT`; la migració evolutiva afegeix camps **nullables** `STORAGE_REF`, `DOCUMENT_VERSION`, `QR_URL`, `QR_DATA_HASH`, `VERIFACTU_TEXT`, no emplenats per aquest `INSERT` |
| Consulta de disponibilitat | Projector exposa `document_status`, `download_available`, `document_id` (solament per `READY/ARCHIVED`) |
| Lectura | `POST /api/documents/download.php` rep `document_id`, signatura HMAC i context d'actor; retorna bytes o error |
| Audit d'accés | `fiscal_document_access` per document resolt; `sif_audit_event` per denegacions sense document resolt segons frontera UC-080 |

### Flux principal (codi actual)

1. El servei fiscal emet/reutilitza factura; en la mateixa transacció SQL deixa el `document_job` PDF idempotent. No espera PDF síncron per confirmar l'emissió.
2. `sif/scripts/run-document-worker.php` només funciona en CLI, comprova custòdia privada, inicialitza dependencies, i crida `FiscalDocumentJobProcessor::processNext()` filtrant PDF.
3. El repositori recupera leases antics i fa claim de la següent feina `PENDING/RETRY` amb `FOR UPDATE SKIP LOCKED`, augmentant `ATTEMPTS`; compara `UUID_JOB`, `STATUS` i generació de lease en completar.
4. `InvoiceDocumentSnapshotRepository` verifica les dades fiscals congelades; si hi ha bytes publicats del mateix job, els recupera/verifica abans de renderitzar de nou. Si no, `VerifactuFiscalPdfRenderer` genera el PDF+QR del snapshot.
5. `PrivateDocumentWriter` publica bytes no buits en una clau de custòdia privada, sense sobreescriure una representació immutable; comprova hash i evita paths/symlinks insegurs.
6. Després de publicar bytes, una **nova transacció SQL** registra `factura_documents(READY)` i completa `document_job(COMPLETED)` amb document ID, storage key i hash.
7. La projecció de disponibilitat UC-004 només considera `READY/ARCHIVED`; la descàrrega privada UC-080 exigeix HMAC, escop de factura/actor, ACL i hash/mida/path verificats abans de lliurar bytes; registra auditoria.

### Alternatives, errors i invariants

| Cas | Comportament verificat al codi |
| --- | --- |
| Job equivalent repetit | Reutilitza identitat; contradicció de factura/tipus/versió/clau/UUID retorna conflicte, no job aliè |
| Caiguda amb fitxer ja publicat | Revalida els **bytes originals** del mateix storage key; no es refia del nou render (que pot variar pels metadades del PDF) |
| Lease caducada | Recovery/reclaim amb generació `ATTEMPTS`; el worker amb lease antiga no pot completar ni fallar el job nou |
| Últim intent PROCESSING caducat amb bytes originals intactes | `recoverPublishedExhaustedJob()` intenta completar el mateix job **abans** del claim, sense render ni increment d'intents; si els bytes no són vàlids, segueix el sweeper/ERROR |
| Retries esgotats | `ERROR` terminal i incident `DOCUMENT_JOB_EXHAUSTED`; no rearma `ERROR` automàticament |
| Renderer o storage defectuós | `RETRY` amb retard/backoff o `ERROR`; ni factura nova, ni cobrament, ni registre AEAT nou |
| Bytes buits / PDO fals | `DocumentRepository` falla amb error; no atribuir `READY` fals a inserció fallida |
| Document `CREATED` | **NO descarregable**; guard de projecció #1289 i `InvoiceDocumentAccessService` només `READY/ARCHIVED` |
| Hash, symlink, mida, root o ACL invàlids | Denegació/indisponibilitat i auditoria segons la frontera UC-080 |
| Rectificativa | Factura i PDF propis; no se substitueix l'original |
| Recuperació de job absent | CLI `recover-missing-pdf-jobs.php` és dry-run per defecte; aplicar exigeix `--apply --confirm-env=...` |
| Comunicació per correu | **No acreditada com a lliurament de PDF**; no mostrar adjunt disponible per un job pendent |
| Consumidor factura prèvia | **`sif/public/api/factures/before-payment-document.php` retorna 503 i `return` al principi** en aquest SHA; codi de `status/download` posterior és inassolible per aquesta ruta |

### Postcondicions

- **Èxit documental:** un job de l'intent vigent `COMPLETED` referenciat a metadata `READY`, hash dels bytes custodiats coherent i fitxer privat; factura fiscal/registre preexistents intactes.
- **Error:** `RETRY/ERROR` i diagnòstic/incidència, sense declarar document descarregable; conservar factura, hash fiscal i pagaments.
- **Accés:** la disponibilitat per metadata no substitueix ni el control d'actor ni la verificació dels bytes de UC-080.

### 2.1. Representació vigent i versió del generador

La clau idempotent de `document_job` depèn de **UUID_FACTURA + DOCUMENT_TYPE + GENERATOR_VERSION**. Un replay amb aquesta mateixa identitat reutilitza el job, inclòs l'ERROR terminal; una **versió de generador nova**, si l'ordena un productor autoritzat, pot originar un altre job sense reemetre factura fiscal. La clau física de custòdia incorpora hash de versió i UUID_JOB. El backfill `recover-missing-pdf-jobs.php` **no és l'eina per migrar versions**, perquè exigeix que no existeixi cap job PDF de qualsevol versió.

El projector de disponibilitat d'UC-004 pren l'últim job PDF; un **nou PENDING/RETRY bloqueja el READY anterior** com a representació actual. Sense job, el darrer document PDF `CREATED` impedeix el fallback a un PDF READY més antic. `assertCurrentDownload` verifica l'ID de la representació actual en el **codi de la ruta UC-004 que avui és inabastable (503 inicial)**.

**No confondre amb UC-080:** `InvoiceDocumentAccessService::download` resol el document específic per ID i comprova permisos, PDF, `READY/ARCHIVED`, hash, path i auditoria; **no crida** `assertCurrentDownload`. Un document anterior encara pot ser llegible per un actor legítim sota UC-080. També existeix una asimetria de lectura sense job: el projector UC-004 accepta `ARCHIVED` com a fallback READY, mentre `InvoiceReadRepository::latestPdfStatus` només fa fallback a un document SQL `READY`. Acreditar la política de cada consumidor abans de publicar UI; la comparació estàtica és a [UC-055/19 §4.1](19-contractes-api-cli-persistencia-2026-10-29.md).

## 3. Responsabilitats, contractes i límits

| Component/contracte real | Responsabilitat |
| --- | --- |
| `sif/src/Service/InvoiceService.php` | `withPdfJob` dins la transacció fiscal, inclòs replay |
| `sif/src/Repository/DocumentJobRepository.php` | `ensurePending`, claim, reclaim, `complete/fail`, identitat idempotent |
| `sif/src/Repository/InvoiceDocumentSnapshotRepository.php` | Snapshot fiscal congelat i control de hash |
| `sif/src/Service/FiscalDocumentJobProcessor.php` | Orquestració, recuperació, retry i incident |
| `sif/src/Service/VerifactuFiscalPdfRenderer.php` | PDF amb QR integrat, configuració de format fiscal |
| `sif/src/Service/PrivateDocumentWriter.php` | Publicació/custòdia privada immutable |
| `sif/src/Repository/DocumentRepository.php` | Metadades/hash/ID documental |
| `sif/src/Service/InvoiceBeforePaymentDocumentProjectionService.php` | Disponibilitat PDF actual `READY/ARCHIVED` per UC-004 |
| `sif/public/api/documents/download.php`, `InvoiceDocumentAccessService`, `PrivateDocumentStore` | POST HMAC, lectura privada, ACL, hash, auditoria (UC-080) |
| `intranet/ajax/alumnes/sifDocument.php` | Consumidor sota `SIF_UC080_DOCUMENT_ENABLED` (gate OFF fins a activació) |
| `intranet/ajax/alumnes/descarregaFactura.php` | Descàrrega legacy retirada (HTTP 410) |
| `sif/scripts/recover-missing-pdf-jobs.php` | Backfill explícit governat i dry-run |
| `sif/config/ENVIRONMENTS.md`, `sif/config/pay-domain-deployment.json` | Topologia DEV/TEST/PRE/PROD i manifest selectiu (no prova de publicació) |

**Transaccions:** la cua PDF es registra amb la factura. El filesystem NO és part de la transacció SQL; per això la publicació de bytes i la transacció posterior READY/COMPLETED són fases diferenciades amb reconciliació. **No** és una transacció atòmica SQL+filesystem.

**HTTP, errors:** `documents/download.php` només accepta POST, màxim 128 KiB de cos, autentica HMAC abans d'interpretar document ID i retorna bytes o 4xx/5xx sanejats; codis possibles segons fallada: 400/403/404/405/409/413/422/503. El detall de cap codi no és garantia E2E sense proves HTTP. La ruta `before-payment-document.php` és **503 incondicional abans del seu contracte potencial** i no s'ha d'anunciar com a endpoint disponible.

**Taules i migracions:** `sif/database/migrations/2026_06_02_000001_create_sif_core.sql` (factura, factura_documents), `2026_09_15_000003_add_functional_audit_control.sql` (document_job, fiscal_document_access i auditoria), i `2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql` (camps estesos nullables de factura_documents, incloent `STORAGE_REF` i `DOCUMENT_VERSION`). **La lectura actual SELECTa `STORAGE_REF`**: és una dependència real de la migració evolutiva, encara que la inserció documental del worker només escriu els cinc camps bàsics. No s'ha verificat aplicació real al hosting. [Detall de la divergència](19-contractes-api-cli-persistencia-2026-10-29.md#5-model-de-dades-i-migracions).

**Seguretat:** fitxer privat fora `sif/public`; evitar credencials i paths exposats en errors; accés només via servei autenticat; actor i correlació en auditoria; no restaurar `original/` ni `codi-drive/` a runtime.

## 4. UML ACTUAL basat en components reals

> Són diagrames d'enginyeria del **codi al SHA auditat**, no proves d'execució a servidor. El diagrama de desplegament és **compartit**: [sif/config/ENVIRONMENTS.md](../../../sif/config/ENVIRONMENTS.md); no se'n duplica un per aquesta UC.

### 4.1. Casos d'ús i dependències (vista equivalent UML)

```mermaid
flowchart LR
  Emissor["Servei emissor SIF"] --> Encola["UC-055: Encolar PDF idempotent"]
  Operador["Responsable d'operacions"] --> Backfill["UC-055: Backfill governat si no hi ha job ni PDF READY"]
  Backfill --> Encola
  Worker["Worker documental CLI"] --> Processa["UC-055: Processar, recuperar i custodiar"]
  Encola --> Processa
  U36["UC-036 / UC-078: Producció del PDF/QR"] -.-> Processa
  Consultor["UC-007 / UC-004: Consulta"] --> Access["UC-080: Autoritzar i auditar descàrrega"]
  Processa -.->|"Document READY / ARCHIVED; no concedeix permís"| Access
  Avis["UC-049 / UC-058: Comunicacions"] -.->|"Només després de disponibilitat i permisos verificats"| Access
```

**Frontera:** `Backfill` és el CLI independent `recover-missing-pdf-jobs.php`; la reconciliació de bytes ja publicats és una branca **interna** de `FiscalDocumentJobProcessor::processNext()`, no un nou cas d'ús que reemeti factura.

### 4.2. Activitat: generació i errors (ordre real de `processNext()`)

```mermaid
flowchart TD
  Start["Job PDF existent o worker en polling"] --> Root{"Arrel privada vàlida fora de public?"}
  Root -- "No" --> FailRoot["Fallar abans d'obrir SQL o reclamar job"]
  Root -- "Sí" --> Last["Examinar PROCESSING stale amb últim intent esgotat"]
  Last --> LastOk{"Bytes originals verificats i mateixa lease?"}
  LastOk -- "Sí" --> LastDone["Transacció: registrar READY i completar job existent"]
  LastDone --> Done["COMPLETED; sense nou render ni factura"]
  LastOk -- "No" --> Sweep["Recuperar PROCESSING stale: RETRY o ERROR"]
  Sweep --> Inc["Registrar incidències terminals mancants"]
  Inc --> Claim["claimNext PENDING / RETRY amb lock"]
  Claim --> Found{"Job disponible?"}
  Found -- "No" --> Idle["IDLE"]
  Found -- "Sí" --> Snap["Carregar ALTA i validar snapshot/hash fiscal immutable"]
  Snap --> Bytes{"Bytes originals del storage key?"}
  Bytes -- "Sí" --> Reuse["Revalidar hash i signatura PDF; reutilitzar"]
  Bytes -- "No" --> Render["Renderitzar PDF i QR amb versió del job"]
  Reuse --> Publish["writeVerified: custòdia immutable"]
  Render --> Publish
  Publish --> Race{"Conflicte de publicació concurrent 409?"}
  Race -- "Sí" --> ReadRace["Recuperar bytes guanyadors i verificar"]
  ReadRace --> Publish2["Verificar publicació sense sobreescriure"]
  Race -- "No" --> Commit["Transacció: verificar UUID_JOB i ATTEMPTS, registrar READY, completar"]
  Publish2 --> Commit
  Commit --> Done
  Snap -.->|Error| Failure["Registrar fallada a la lease actual"]
  Reuse -.->|Error| Failure
  Render -.->|Error| Failure
  Publish -.->|Error| Failure
  Commit -.->|Error| Failure
  Failure --> Loss{"Lease perduda: conflicte 409?"}
  Loss -- "Sí" --> Stale["Resultat STALE; no és estat persistent del job"]
  Loss -- "No" --> Term{"S'han esgotat intents?"}
  Term -- "No" --> Retry["RETRY amb backoff; nou poll posterior"]
  Term -- "Sí" --> Err["ERROR terminal + incidència idempotent"]
```

**Precisió:** la branca `recoverPublishedExhaustedJob()` és anterior a `recoverStaleProcessing()`; un job d'últim intent amb bytes íntegres pot arribar a `COMPLETED` sense tornar a renderitzar ni augmentar `ATTEMPTS`. Si no és recuperable, el sweeper el pot marcar `ERROR`. Les fletxes puntejades «Error» mostren excepcions, no transicions directes de base de dades. El worker CLI real filtra a **PDF**.

### 4.3. Seqüència d'emissió, worker i descàrrega

```mermaid
sequenceDiagram
  autonumber
  participant Em as InvoiceService
  participant DB as SIF SQL
  participant W as FiscalDocumentJobProcessor
  participant FS as PrivateDocumentWriter
  participant Reader as PrivateDocumentStore
  participant R as Renderer PDF/QR
  participant API as API UC-080
  participant U as Client intern autoritzat
  Em->>DB: BEGIN, factura + ensurePending(PDF, versio)
  DB-->>Em: COMMIT fiscal i document_job
  W->>W: Worker CLI comprova SIF_DOCUMENT_ROOT abans de SQL
  W->>DB: findStaleExhaustedForDocumentRecovery(PDF)
  alt Últim intent caducat i bytes originals íntegres
    W->>DB: FOR UPDATE, revalidar ALTA immutable
    W->>FS: readVerifiedIfExists i writeVerified sense sobreescriptura
    W->>DB: registerDocument READY + complete mateix ATTEMPTS, COMMIT
    DB-->>W: COMPLETED sense nou render
  else Sense recuperació de darrer intent
    W->>DB: recoverStaleProcessing + claimNext amb lock
    DB-->>W: Job PENDING/RETRY reclamat, ATTEMPTS incrementat o IDLE
    opt Hi ha job reclamat
      W->>DB: loadFrozen + comprovar hash ALTA
      W->>FS: readVerifiedIfExists(storageKey)
      alt Bytes anteriors vàlids
        FS-->>W: Bytes SHA-256 originals
      else Sense bytes
        W->>R: render(snapshot fiscal, job)
        R-->>W: PDF amb QR
      end
      W->>FS: writeVerified(storageKey, bytes)
      FS-->>W: storage key + hash
      alt Lease encara pròpia
        W->>DB: BEGIN, comparar UUID_JOB + ATTEMPTS
        W->>DB: registerDocument READY + complete COMPLETED
        DB-->>W: COMMIT metadata+job
      else Lease perduda o error
        W->>DB: fail(jobId, ATTEMPTS)
        DB-->>W: STALE (conflicte) o RETRY/ERROR
      end
    end
  end
  opt Descàrrega posterior independent i autoritzada
    U->>API: POST /api/documents/download.php signat
    API->>DB: Autenticar HMAC/replay i verificar scope, ACL, READY/ARCHIVED
    API->>Reader: Llegir i validar path, mida i hash; després servei valida PDF
    Reader-->>API: Bytes verificats
    API->>DB: Persistir auditoria durable
    API-->>U: PDF o denegació
  end
```

**Abast del diagrama:** representa els camins principals. La lectura HTTP usa `PrivateDocumentStore` independentment del `PrivateDocumentWriter` que publica o recupera bytes del worker; `InvoiceDocumentAccessService` comprova a més la signatura PDF i registra auditoria abans de retornar contingut. La cursa de publicació amb conflicte 409 torna a llegir els bytes guanyadors abans de finalitzar; la recuperació de fallades terminals obre incidència idempotent. La ruta específica de factura prèvia `before-payment-document.php` continua bloquejada pel `503` inicial i **no** és el client actiu representat.

### 4.4. Estats del `document_job` (estats SQL, no respostes HTTP)

```mermaid
stateDiagram-v2
  [*] --> PENDING: ensurePending
  PENDING --> PROCESSING: claimNext
  RETRY --> PROCESSING: claimNext
  PROCESSING --> COMPLETED: metadata READY i complete
  PROCESSING --> COMPLETED: bytes finals verificats recuperats del darrer intent
  PROCESSING --> RETRY: fail recuperable / lease stale amb intents disponibles
  PROCESSING --> ERROR: fail esgota MAX_ATTEMPTS / stale terminal
  COMPLETED --> [*]
  ERROR --> [*]
```

**Dues precisions:** `STALE` és un **resultat retornat** pel processador quan perd la lease (`DOCUMENT_JOB_LEASE_LOST`), **no** un valor persistent de `document_job.STATUS`. `READY`, `CREATED` i `ARCHIVED` corresponen a `factura_documents.ESTAT`, no a `document_job.STATUS`; `CREATED` no autoritza descàrrega i `READY/ARCHIVED` exigeixen igualment ACL i lectura íntegra.

### 4.5. Components i relacions

```mermaid
flowchart LR
  Invoice["InvoiceService"] --> JobRepo["DocumentJobRepository"]
  JobRepo --> DB[("document_job")]
  Worker["FiscalDocumentJobProcessor"] --> JobRepo
  Worker --> Snap["InvoiceDocumentSnapshotRepository"]
  Snap --> Fact[("factura + factura_registres")]
  Worker --> Render["VerifactuFiscalPdfRenderer"]
  Worker --> Writer["PrivateDocumentWriter"]
  Writer --> Store[("Custòdia privada")]
  Worker --> DocRepo["DocumentRepository"]
  DocRepo --> Doc[("factura_documents")]
  Access["InvoiceDocumentAccessService / UC-080"] --> Doc
  Access --> Store
  Access --> Audit[("fiscal_document_access")]
```

### 4.6. Model ER mínim afectat

```mermaid
erDiagram
  factura ||--o{ document_job : "UUID_FACTURA"
  factura ||--o{ factura_documents : "UUID_FACTURA"
  factura_documents |o--o{ document_job : "FACTURA_DOCUMENT_ID nullable"
  factura ||--o{ fiscal_document_access : "UUID_FACTURA"
  factura_documents |o--o{ fiscal_document_access : "FACTURA_DOCUMENT_ID nullable"
  factura {
    string UUID_FACTURA PK
  }
  document_job {
    bigint ID PK
    string UUID_JOB UK
    string UUID_FACTURA FK
    string DOCUMENT_TYPE
    string IDEMPOTENCY_KEY UK
    string GENERATOR_VERSION
    string STATUS
    int ATTEMPTS
    bigint FACTURA_DOCUMENT_ID FK
    string STORAGE_KEY
    string OUTPUT_HASH
  }
  factura_documents {
    bigint ID PK
    string UUID_FACTURA FK
    string TIPUS
    string PATH_FITXER
    string STORAGE_REF
    string HASH_FITXER
    string DOCUMENT_VERSION
    string QR_URL
    string QR_DATA_HASH
    string VERIFACTU_TEXT
    string ESTAT
  }
  fiscal_document_access {
    bigint ID PK
    string UUID_FACTURA FK
    bigint FACTURA_DOCUMENT_ID FK
    string ACTION
    string RESULT
    string REQUEST_ID
  }
```

> **Contractes tècnics detallats:** [API, CLI, cues i persistència](19-contractes-api-cli-persistencia-2026-10-29.md). **Procediment de QA i operació:** [pla de proves, QR i recuperació](20-pla-proves-i-operacio-2026-10-29.md). Aquests documents són annexos tècnics d'aquesta fitxa, no implementacions noves.

**Nota ER:** els camps `STORAGE_REF`, `DOCUMENT_VERSION`, `QR_URL`, `QR_DATA_HASH`, `VERIFACTU_TEXT` pertanyen a la migració evolutiva `2026_09_16_000004...` i són nullables. El diagrama els mostra com a **esquema declarat**, no com a camps sempre emplenats en la fila que crea el worker UC-055. `DocumentRepository::registerDocument` encara insereix només les metadades bàsiques.

## 5. Dependències i estat de validació

- **UC-001/004/005/014/023 i fluxos equivalents** produeixen factures per `InvoiceService`; **UC-036/078** defineixen representació i PDF/QR; **UC-007/080** consulta/accedeix; **UC-049/058** notificacions; **UC-008/060** incidències/operació. **UC-011** té una via separada de custòdia d'originals històrics (`HISTORICAL/NO_VERIFACTU`, document `ARCHIVED`), expressament exclosa del backfill PDF ordinari; [vegeu contracte UC-055/19 §6.1](19-contractes-api-cli-persistencia-2026-10-29.md). Cap d'aquests vincles acredita E2E de l'altra UC.
- **Proves existents:** cinc runners `sif/tests/run-uc055-*-no-db.php` i workflow `.github/workflows/uc055-document-boundaries.yml`. Evidència local històrica 78/78 PHP en subconjunt de fonts i 19/19 comprovacions estàtiques; **NO** checkout complet, ni MySQL8/locks, HMAC HTTP, QR òptic final o hosting. GitHub Actions amb `steps=[]` no és execució PHP acreditada.
- **Pendents operatius:** issue [#1087](https://github.com/orgmeriemprismacat-del/verifactu/issues/1087); crash físic [#696](https://github.com/orgmeriemprismacat-del/verifactu/issues/696) ajornat. Gates i desplegaments no activats.
- **Traçabilitat requisit → document → UML → codi → prova → estat:** [18-matriu-tracabilitat-i-compliment-2026-10-29.md](18-matriu-tracabilitat-i-compliment-2026-10-29.md).
