# UC-001 — Delta UML del codi main (29/10/2026)

**Tall auditat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Naturalesa:** addenda al [UML principal històric 02](02-uml-actual-desenvolupat-i-final.md), als [diagrames 21](21-uml-quatre-perspectives-2026-10-12.md) i als [diagrames 26](26-uml-canal-actual-final-2026-10-12.md), sense duplicar tot el seu contingut. **Estat:** diagrames documentals PREPARATS EN BRANCA; concordança parcial confirmada estàticament en els fitxers citats; **render, MySQL, HTTP i E2E no executats**. No usar com a diagrama de producció.

## 1. Dependències de casos d'ús i fronteres

~~~mermaid
flowchart LR
    WEB[WEB / ecommerce] --> BUY[UC-014 / UC-015 / UC-016]
    BUY --> RED[UC-003 / Redsys validat]
    RED --> INV[UC-001 Emissió o reutilització]
    MAN[UC-002 / UC-023 cobrament manual] --> INV
    PRE[UC-004 factura abans de cobrament] --> INV
    INV --> DB[(SIF: factura i registres)]
    DB --> PDF[UC-080 documents PDF i QR]
    DB --> AEAT[UC-008 / UC-009 cua i transport AEAT]
    INV --> REL[Projecció WEB postcommit]
    INTRA[Intranet operador] --> QUERY[UC-007 lectura autoritzada]
    QUERY --> DB
    RECT[UC-005 / UC-074 rectificativa autoritzada] --> SIFSH[Serveis SIF compartits]
    SIFSH --> DB
~~~

**Lectura:** l'emissor genèric intern no és una porta oberta a Redsys, rectificació o facturació abans de pagar. Les rutes específiques fan les validacions pròpies i després poden compartir components interns del SIF. Les arestes entre UC són de dependència funcional, no representen cap HTTP endpoint addicional.

## 2. Seqüència real del POST d'emissió i dels seus efectes

~~~mermaid
sequenceDiagram
    autonumber
    participant C as Adaptador intern autenticable
    participant API as sif/public/api/factures/issue.php
    participant H as InternalApiAuthenticator
    participant GW as PaymentActionGateway
    participant P as Scope i PayloadPolicy
    participant S as InvoiceService
    participant SQL as MySQL SIF
    participant R as InvoiceRepository
    participant D as Worker PDF
    participant A as Worker AEAT
    participant W as Worker projecció WEB

    C->>API: POST JSON + cos cru signat
    API->>H: autenticar HMAC / actor / antireplay
    H->>SQL: registrar/verificar nonce
    alt signatura o actor rebutjat
        API-->>C: rebuig, sense factura
    else actor identificat
        opt payload conté payment
            API->>GW: begin audit context UC-086
            GW->>SQL: REQUESTED durable abans del BEGIN fiscal
        end
        API->>P: validar rol, prohibir Redsys/UC004/rectificativa genèrica
        alt payload no autoritzat
            API-->>C: excepció SIF / error HTTP
        else payload autoritzat
            API->>S: issueInvoice(payload, beforeCommit opcional)
            S->>SQL: BEGIN + bloqueigs / idempotència
            alt mateixa clau / negoci equivalent
                SQL-->>S: mateixa factura i eventual payment
            else factura nova
                S->>SQL: cobertura comercial si aplica
                S->>SQL: reserva any fiscal, numeració i cadena
                S->>R: createInvoiceGraph
                R->>SQL: factura, línies, registre fiscal, control, cua, relacions
                opt payment inicial
                    S->>SQL: payment_transaction + payment_allocation
                end
                S->>SQL: auditories i document_job/outbox segons configuració
            end
            opt payload conté payment, tant emissió com replay
                GW->>SQL: event terminal UC-086 pel beforeCommit, mateix BEGIN
            end
            S->>SQL: COMMIT o ROLLBACK
            S-->>API: UUID / estat o excepció
            API-->>C: resposta JSON
        end
    end
    Note over D,W: Workers independents del POST i activats nomes quan hi ha feines confirmades
    opt existeixen jobs pendents i els workers estan habilitats
        D->>SQL: consumir treball documental pendent
        A->>SQL: reclamar fiscal_queue i registrar resultats
        W->>SQL: consumir outbox de projecció WEB
    end
~~~

**Distinció temporal:** en una petició que conté `payment`, el gateway UC-086 escriu el seu `REQUESTED` abans de la política i de la transacció fiscal, mentre que el terminal d'èxit o reutilització es completa pel callback `beforeCommit` tant en emissió nova com en replay coherent. Si hi ha rebuig o COMMIT incert, la persistència de l'estat terminal depèn de les regles del gateway; no assumir que tot s'ha desfet ni que tot s'ha confirmat. La documentació de la UC-086 és la font autoritativa del journal.

**Correspondència inspeccionada:** [issue.php](../../../sif/public/api/factures/issue.php), [InternalInvoiceIssuePayloadPolicy](../../../sif/src/Service/InternalInvoiceIssuePayloadPolicy.php), [InvoiceService](../../../sif/src/Service/InvoiceService.php), [InvoiceRepository](../../../sif/src/Repository/InvoiceRepository.php). L'activació i seqüència exacta dels workers dependents són propietat documental de les UC corresponents. El diagrama no afirma que les tres cues s'hagin executat ni que hagin tingut èxit en cap entorn. El nonce HMAC pot generar una escriptura de seguretat encara que la política fiscal rebutgi la petició.

## 3. Control d'accés Intranet i relacions llegades

~~~mermaid
flowchart TD
    U[Usuari Intranet] --> P{Preflight pàgina UC001 i UC007, pins i rols}
    P -->|no validat| E[503 / denegació sense lectura]
    P -->|validat| Q[UC007 consulta read-only SIF]
    Q --> S{Cobertura SIF per origen?}
    S -->|sí| B[Bloquejar qualsevol mutació legacy]
    S -->|no| L[Consultar referència legacy]
    L -->|NULL, zero, cadena buida| N[Sense relació legacy]
    L -->|ID enter positiu| X[Segona consulta SIF pel relacionat]
    L -->|invàlid / error MySQLi| F[503 fail-closed]
    X -->|factura SIF trobada| B
    X -->|sense cobertura acreditada| N
    Q --> M{Edició UC005 habilitada i autoritzada?}
    M -->|no| R[Només lectura, sense CSRF d'edició]
    M -->|sí| T[Rectificació UC005 amb control propi]
    OLD[Endpoints antics editar/anul·lar] --> G[HTTP 410]
~~~

L'arbre de decisions **no** representa un permís de mutació fiscal en la branca «sense relació»: només explica el resultat del guard. L'endpoint antic està retirat. Font de semàntica: [DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02](../../../00-control/01-governanca/DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02.md); codi [SifLegacyInvoiceMutationGuard](../../../intranet/SifLegacyInvoiceMutationGuard.php), [Uc001InvoicePageCutoverGate](../../../intranet/Uc001InvoicePageCutoverGate.php). El gate actual conté 46 dependències de lectura, en lloc del recompte 33/35 dels diagrames antics.

## 4. ER focal verificat contra SQL versionat

~~~mermaid
erDiagram
    factura ||--o{ factura_linia : "FK UUID_FACTURA"
    factura ||--o{ factura_registres : "FK UUID_FACTURA"
    factura ||--o{ fact_rels : "FK UUID_FACTURA"
    factura_linia |o--o{ fact_rels : "FK ID_FACTURA_LINIA opcional"
    factura ||--o{ payment_allocation : "FK UUID_FACTURA"
    factura ||--o| web_invoice_relation_outbox : "FK UUID_FACTURA, PK"
    factura {
        bigint ID PK
        char UUID_FACTURA UK
        varchar TIPUS_FACTURA
        varchar ESTAT_FACTURA
    }
    factura_linia {
        bigint ID PK
        char UUID_FACTURA FK
    }
    factura_registres {
        bigint ID PK
        char UUID_FACTURA FK
        char HASH_FACT
        char HASH_FACT_ANT
    }
    fact_rels {
        bigint ID PK
        char UUID_FACTURA FK
        bigint ID_FACTURA_LINIA FK
    }
    payment_allocation {
        bigint ID PK
        char UUID_FACTURA FK
    }
    web_invoice_relation_outbox {
        char UUID_FACTURA PK, FK
    }
~~~

**Correcció de cardinalitats del 29/10/2026:** `web_invoice_relation_outbox.UUID_FACTURA` és PK i FK, per això hi ha com a màxim una fila de projecció per factura. `fact_rels.ID_FACTURA_LINIA` és nullable i no implica sempre una línia enllaçada. La declaració de claus múltiples `PK, FK` segueix la sintaxi Mermaid documentada.

**Limitació expressa:** és **un ER parcial** de relacions verificades a [SQL base](../../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) i [outbox WEB](../../../sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_outbox.sql). No representa la resta de les migracions, altres claus, triggers ni esquema desplegat. `fiscal_sequence` i `fiscal_chain_state` són recursos de bloqueig/serialització i no es dibuixen com FK inventades a factura. La factura té **PK físic `ID`** i `UUID_FACTURA` és UNIQUE (UK); el diagrama respecta aquesta distinció. L'SQL continua sent l'autoritat sobre claus, índexs i restriccions.

## 5. Estats i desplegament

El diagrama d'estats D-06 de [02](02-uml-actual-desenvolupat-i-final.md) és útil com a model del procés, però els estats fiscals, AEAT, PDF i de cobrament són dimensions separades; un COMMIT local no és acceptació AEAT. Els cicles detallats de `fiscal_queue`, `document_job`, `payment_transaction` i del worker de WEB pertanyen a les UC i documents compartits del SIF i **no es dupliquen aquí**.

No es crea un diagrama de desplegament UC-001 separat: [separació WWW/PAY](../../01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md) i [entorns SIF](../../../sif/config/ENVIRONMENTS.md) són fonts comunes. Ni un SHA de Git ni un Mermaid demostren que `web-dev`, `pay-dev`, PRE o PROD estiguin al dia.

## 6. Revalidació pendent

1. Renderitzar Mermaid a GitHub i comprovar sintaxi i navegació de tots els enllaços.
2. Contrastar migracions addicionals, constraints i estats de BD del sistema instal·lat; corregir el diagrama ER conceptual per reflectir amb precisió PK/FK (és una vista reduïda).
3. Afegir proves d'execució per cada branca d'errors i per concurrència; fixar SHA/entorn/exit code, sense atribuir els PASS històrics al nou commit.
4. Reconciliar [UML 02](02-uml-actual-desenvolupat-i-final.md), [21](21-uml-quatre-perspectives-2026-10-12.md) i [26](26-uml-canal-actual-final-2026-10-12.md) abans de considerar-los finals.
