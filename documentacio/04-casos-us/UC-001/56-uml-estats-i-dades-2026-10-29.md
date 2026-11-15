# UC-001 · UML consolidat de dades, concurrència, estats i recuperació

**Base inspeccionada:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`, 29/10/2026. **Estat:** Mermaid preparada en PR documental, font versionable; representacions **de desenvolupament** i relacions **de l'SQL inspeccionat**, no mapa de BD instal·lada ni validació de render. Vegeu [UML base 02](02-uml-actual-desenvolupat-i-final.md), [delta 52](52-uml-delta-main-2026-10-29.md) i [documentació de dades SIF](../../../sif/database/README.md). Aquesta vista amplia les relacions del delta 52, sense substituir el dossier compartit de PDF/AEAT.

## 1. ER físic focal del nucli d'emissió

La representació manté **PK físics vs claus úniques** de la [migració base](../../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql), [auditoria/control/job](../../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql), [operació comercial](../../../sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql) i [outbox WEB](../../../sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_outbox.sql). La relació entre `fiscal_sequence`/`fiscal_chain_state` i el graf és **lògica i transaccional, no FK**.

~~~mermaid
erDiagram
    factura {
        bigint ID PK
        string UUID_FACTURA UK
        string IDEMPOTENCY_KEY UK
        string NUM_VISIBLE UK
        string TIPUS_SERIE
        int ANY_FACT
        int NUM_SEQ
        datetime DATA_EMISSIO
    }
    factura_linia {
        bigint ID PK
        string UUID_FACTURA FK
        int ORDRE
        decimal TOTAL
    }
    factura_registres {
        bigint ID PK
        string UUID_FACTURA FK
        bigint FISCAL_ORDER UK
        string HASH_FACT
        string HASH_FACT_ANT
    }
    factura_registre_control {
        bigint ID PK
        bigint FACTURA_REGISTRE_ID FK, UK
        bigint PREVIOUS_REGISTRE_ID FK
        string RECORD_ACTION
    }
    fiscal_queue {
        bigint ID PK
        string UUID_FACTURA FK
        string IDEMPOTENCY_KEY UK
        string STATUS
    }
    factura_documents {
        bigint ID PK
        string UUID_FACTURA FK
        string HASH_FITXER
        string ESTAT
    }
    document_job {
        bigint ID PK
        string UUID_JOB UK
        string UUID_FACTURA FK
        bigint FACTURA_DOCUMENT_ID FK
        string IDEMPOTENCY_KEY UK
        string STATUS
    }
    fact_rels {
        bigint ID PK
        string UUID_FACTURA FK
        bigint ID_FACTURA_LINIA FK
        string SOURCE_TYPE
        bigint SOURCE_ID
    }
    payment_transaction {
        bigint ID PK
        string UUID_PAYMENT UK
        string IDEMPOTENCY_KEY UK
    }
    payment_allocation {
        bigint ID PK
        string UUID_PAYMENT FK
        string UUID_FACTURA FK
        decimal IMPORT_ASSIGNAT
    }
    commercial_operation {
        string UUID_OPERATION PK
        string UUID_FACTURA FK
        string UUID_PAYMENT FK
        string STATUS
    }
    web_invoice_relation_outbox {
        string UUID_FACTURA PK, FK
        string STATUS
    }

    factura ||--o{ factura_linia : "UUID_FACTURA"
    factura ||--o{ factura_registres : "UUID_FACTURA"
    factura_registres ||--o| factura_registre_control : "FACTURA_REGISTRE_ID"
    factura_registres |o--o{ factura_registre_control : "PREVIOUS_REGISTRE_ID"
    factura ||--o{ fiscal_queue : "UUID_FACTURA"
    factura ||--o{ fact_rels : "UUID_FACTURA"
    factura_linia |o--o{ fact_rels : "ID_FACTURA_LINIA"
    factura ||--o{ factura_documents : "UUID_FACTURA"
    factura ||--o{ document_job : "UUID_FACTURA"
    factura_documents |o--o{ document_job : "FACTURA_DOCUMENT_ID"
    payment_transaction ||--o{ payment_allocation : "UUID_PAYMENT"
    factura ||--o{ payment_allocation : "UUID_FACTURA"
    factura |o--o{ commercial_operation : "UUID_FACTURA"
    payment_transaction |o--o{ commercial_operation : "UUID_PAYMENT"
    factura ||--o| web_invoice_relation_outbox : "UUID_FACTURA"
~~~

**Criteri de lectures de cardinalitat:** les línies són el model físic de FK i unicitat consultada, no garanteixen que cada fila de factura tingui *sempre* N relacions/assignacions/documents. La columna `FACTURA_REGISTRE_ID` de `factura_registre_control` és **UNIQUE i FK**, de manera que cada registre fiscal té com a màxim un control; també hi ha una referència opcional a un registre anterior; les relacions conceptuals i cardinalitats finals s'han de revalidar contra esquemes alterats i dades.

**No inventar FK de origen WEB:** `fact_rels.SOURCE_TYPE/SOURCE_ID` són una referència polimòrfica; NO són una FK física obligatòria a `WEB.inscripcions`. `web_invoice_relation_outbox` està dins la BD SIF i el worker fa després la projecció a WEB, sense transacció distribuïda. `commercial_operation` i document_job poden incorporar altres camps/migracions posteriors no mostrats.

### Ampliació semàntica del model fiscal: fraccionaments

L'ER anterior és **focal** i no representa totes les taules econòmiques de les variants especialitzades. A [`2026_10_11_000002_add_commercial_course_invoice_coverage.sql`](../../../sif/database/migrations/2026_10_11_000002_add_commercial_course_invoice_coverage.sql), `commercial_course_invoice_coverage.UUID_FACTURA` és PK i FK a factura, però `SOURCE_TYPE,SOURCE_ID` és índex **no únic**. Això permet N factures parcials per una mateixa inscripció; `commercial_operation.UUID_FACTURA` pot continuar representant la primera factura per compatibilitat. A [`2026_10_11_000003_course_receipt_invoice_allocations.sql`](../../../sif/database/migrations/2026_10_11_000003_course_receipt_invoice_allocations.sql), la PK `(DS_ORDER,UUID_FACTURA)` d'`course_payment_fiscal_allocation` permet diverses factures per rebut validat. La cardinalitat de l'origen comercial no es pot inferir de `fact_rels` ni d'`IDPAG`. Vegeu [61 — ordre i gates d'outbox / fraccionament](61-ordre-migracions-i-gates-outbox-2026-10-29.md). No es crea un segon ER complet de la UC-023/088, que tenen l'autoritat sobre aquests subfluxos.

## 2. Locks i no-duplicació d'emissió

~~~mermaid
sequenceDiagram
    autonumber
    participant A as Caller A
    participant B as Caller B
    participant S as InvoiceService
    participant DB as MySQL SIF
    A->>S: emitir key K payload P
    S->>DB: BEGIN + locks fonts/inscripcions
    S->>DB: SELECT factura key K FOR UPDATE
    DB-->>S: absent
    S->>DB: lock cobertura comercial si aplicable
    S->>DB: fiscal_sequence serie/any FOR UPDATE
    S->>DB: fiscal_chain_state ID 1 FOR UPDATE
    S->>DB: insertar factura/graf/cua/job/auditoria
    B->>S: emitir key K payload P o Q
    Note over B,DB: Espera/conflicte de locks segons MySQL
    S->>DB: COMMIT
    alt B amb P equivalent i nou UUID HMAC
        S->>DB: rellegir factura i hash
        S-->>B: mateixa UUID i numero, idempotency_reused true
    else B amb Q diferent
        S-->>B: conflicte 409
    end
~~~

**Font:** [InvoiceService](../../../sif/src/Service/InvoiceService.php) (`createOrReuseInvoice`, `reuseInvoiceAfterDuplicateKey`), [FiscalSequenceRepository](../../../sif/src/Repository/FiscalSequenceRepository.php), [InvoiceRepository](../../../sif/src/Repository/InvoiceRepository.php). Cal separar `FOR UPDATE` i índexs reals de les eventuals esperes SQL del runtime. La prova sintètica [InvoiceIssueContentionTest](../../../sif/tests/Integration/InvoiceIssueContentionTest.php) sí que codifica dues connexions, però **no s'ha executat en aquesta auditoria**.

## 3. Estat del procés de comandament UC-001 (no estat de totes les taules)

~~~mermaid
stateDiagram-v2
    [*] --> PeticioSignada
    PeticioSignada --> Rebutjada: HMAC / rol / policy invalida
    PeticioSignada --> Validada: actor i payload validats
    Validada --> EnTransaccio: BEGIN
    EnTransaccio --> Reutilitzada: key i hash originals coherents
    EnTransaccio --> NovaFactura: cobertura / seq / chain correctes
    EnTransaccio --> Rebutjada: validacio / conflicte / rollback
    NovaFactura --> Confirmada: COMMIT confirmat
    Reutilitzada --> Confirmada: COMMIT confirmat
    NovaFactura --> Incerta: ACK commit no confirmat
    Reutilitzada --> Incerta: ACK commit no confirmat
    Incerta --> Conciliacio: consultar clau original i graf
    Conciliacio --> Confirmada: factura persistent trobada
    Conciliacio --> ReintentIdempotent: factura absent acreditada
    ReintentIdempotent --> PeticioSignada: nou UUID HMAC / mateixa key comercial
    Rebutjada --> [*]
    Confirmada --> [*]
~~~

Aquest dibuix representa un **procés de recuperació de comandaments**. No inferir un estat persistent `INCERTA` a `factura.ESTAT_FACTURA`; és la situació de resposta desconeguda del consumidor. Tampoc afirma que la conciliació remota estigui implementada com un endpoint públic en UC-001. La factura existent conserva número i registre originals.

## 4. Estat de `document_job` (parcial, verificat al repositori)

~~~mermaid
stateDiagram-v2
    [*] --> PENDING: ensurePending
    PENDING --> PROCESSING: claimNext, lease i ATTEMPTS incrementat
    RETRY --> PROCESSING: claimNext quan toca
    PROCESSING --> COMPLETED: complete, bytes/hash i lease valida
    PROCESSING --> RETRY: fail, queden intents
    PROCESSING --> ERROR: fail, intents esgotats
    note right of PROCESSING
      Lease perduda: conflicte o outcome STALE del processador,
      no transicio SQL STATUS acreditada en aquest diagrama.
    end note
    COMPLETED --> [*]
    ERROR --> [*]
~~~

**Atenció:** `STALE` és una **classificació d'outcome del processador**, no un valor SQL de `document_job.STATUS` acreditat pel repositori inspeccionat. El repositori [DocumentJobRepository](../../../sif/src/Repository/DocumentJobRepository.php) acredita `PENDING`, `PROCESSING`, `RETRY`, `COMPLETED` i `ERROR`, amb intents/lease; els camins de crash recovery, estats de `factura_documents` i alteracions de `document_job` són propietat de UC-080 i les migracions corresponents. Aquesta representació conceptual exigeix validar cada branca amb tests abans de publicar-la com a màquina d'estats exhaustiva.

## 5. Estats independents del SIF — no reduir-los a un únic «pagat/enviat»

| Dimensió | Persistència font | Projecció JSON `status` | Notes |
|---|---|---|---|
| Factura | `factura.ESTAT_FACTURA` | `invoice` | Emissió normal crea `ISSUED`, no implica cobrament |
| Cobrament | `factura.ESTAT_COBRAMENT` + `payment_transaction/payment_allocation` | `payment` | `PENDING` o altre segons ledger; no modificar per intuïció |
| AEAT | `factura.ESTAT_AEAT` i `factura_registres` | `aeat` | Inicialment `PENDING` al codi d'emissió |
| Cua fiscal | `fiscal_queue.STATUS` | `fiscal_queue` | Inicialment `PENDING`; reintents/respostes són d'UC-008/009 |
| Treball PDF | `document_job.STATUS` | `pdf` | Per manca de job i PDF READY: `NOT_ENQUEUED`, si READY històric pot ser READY |
| Document custodiat | `factura_documents.ESTAT` | `document` | Pot ser `null` abans de render, no confondre amb PDF job |

**Font:** `InvoiceRepository::statusProjection` i [55 fiscal](55-matriu-fiscal-traçabilitat-2026-10-29.md). `issue.php` retorna aquests eixos, no el diagrama de fases d'una operació UI.

## 6. Projecte de desplegament compartit (sense UML local duplicat)

- [Separació WWW/PAY](../../01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md): processos WEB/INTRANET/PAY independents, secrets fora de public, consulta interna signada.
- [SIF/ENVIRONMENTS](../../../sif/config/ENVIRONMENTS.md): noms BD, hosts i modes; no són la configuració instal·lada.
- [UC-080](../UC-080/README.md), [UC-008](../UC-008/README.md) i [UC-009](../UC-009/README.md) si les rutes existeixen al repo; en cas de ruta absent, cercar l'índex global abans de crear cap duplicació. Les cadenes AEAT, PDF, cues i workers no es redibuixen exhaustivament aquí.

## 7. Límit i validació pendent

1. Reconciliar PK/UK/FK de totes les migracions posteriors, en particular `factura_registre_control`, `document_job`, `commercial_operation`, `web_invoice_relation_outbox`, abans de donar l'ER per final.
2. Comprovar render de tots els diagrames amb Mermaid/GitHub; revisar les cardinalitats conceptuals i l'etiqueta STALE contra el worker.
3. Traçar `fiscal_queue`, `factura_documents`, `payment_transaction` i AEAT en els seus dossiers especialitzats; no generar un segon estàndard de dades.
4. Executar suites a MySQL 8, concurrència real i resposta perduda; documentar SHA/entorn/exit code. **Cap prova executada en aquest canvi exclusivament documental**.
