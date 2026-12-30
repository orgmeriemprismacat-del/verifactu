# UC-044 — UML complementari vigent sobre main (29/10/2026)

**Tall verificat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`; integració funcional per [#1329](https://github.com/orgmeriemprismacat-del/verifactu/pull/1329), merge `76261957de7c39f780273b360e017fcf69965779`. Aquest fitxer complementa els tres diagrames existents de [01 — Implementació del manteniment WEB](01-manteniment-mapping-web-2026-10-16.md), sense duplicar-los. Estat documental: en branca fins al merge de la PR documental.

> **Validació sintàctica complementària (02/11/2026):** les 4 fonts Mermaid d'aquest annex i les 3 del dossier 01 han passat un parser local de Mermaid 11.12.2, **7/7 PASS**, després de corregir un separador de sentències al diagrama de seqüència de 01. Vegeu [18 — evidència exacta, empremtes i límits](18-validacio-sintactica-mermaid-2026-11-02.md). **No** s'ha verificat el render SVG/visual de GitHub ni una execució E2E.

**Precisió de notació:** el bloc de casos d'ús és un **flowchart funcional d'actors i funcions**, no un diagrama UML de casos d'ús formal; l'`erDiagram` és un **model ER lògic**, no UML ni un esquema de claus foranes físiques. Les notacions de classes, seqüència i estats són les aproximacions UML Mermaid presents als dossiers 01/13. Aquesta distinció evita comptar set blocs Mermaid com set UML formals.

## Abast i criteri de selecció

- **Necessaris, reutilitzats del dossier 01:** activitat (aprovació/alternatives/error/reintent), seqüència (Intranet→SIF→WEB, dues transaccions i rebut), classes/components (policy/service/store). Tot i que la capçalera antiga del dossier 01 es refereix a #930, els components PHP d'aquestes representacions es troben a `main` via #1329.
- **Necessaris, afegits aquí:** casos d'ús i actors interns, estats del comandament i del vincle WEB, relacions de dades SIF/WEB.
- **No necessari com a diagrama UC separat:** desplegament: la UC usa les fronteres ja definides d'Intranet/SIF/WEB, sense nova topologia. Vegeu [ENVIRONMENTS](../../../sif/config/ENVIRONMENTS.md), tot distingint aquesta arquitectura del desplegament real encara no verificat.

## 1. Casos d'ús i actors reals

```mermaid
flowchart LR
    O["Operador autenticat amb permís de consulta"]
    M["Operador amb ACL d'edició i rol UC044"]
    subgraph INTRA["Intranet: UC-044"]
        V(["Consultar origen i mapping"])
        H(["Consultar historial"])
        P(["Previsualitzar manteniment"])
        C(["Confirmar manteniment"])
    end
    subgraph SIF["SIF: API signada i política"]
        A(["Validar autenticació i rols"])
        X(["Revalidar orígens SIF/WEB"])
        R(["Persistir intenció, resultat i auditoria"])
    end
    E["UC-074: classificar error d'origen fiscal"]
    W["UC-053 / writer #838: reparar projecció absent"]
    O --> V
    O --> H
    M --> P
    M --> C
    V --> A
    H --> A
    P --> A
    C --> A
    P --> X
    C --> X
    C --> R
    X -.->|Origen fiscal incompatible| E
    X -.->|Enllaç absent| W
```

L'alumne **no** és actor d'UC044: accés a la seva factura/document segueix UC007/080, amb autorització individual independent. La rectificativa es gestiona només com a document referit, mai com a acció d'emissió d'UC044.

## 2. Estat de la comanda UC044 (SIF)

```mermaid
stateDiagram-v2
    [*] --> PREPARED: confirmació valida, intenció persistent
    PREPARED --> APPLIED: canvi WEB i rebut confirmats, terminal SIF
    PREPARED --> NO_CHANGE: postcondició ja satisfeta, rebut confirmat
    PREPARED --> REVIEW_REQUIRED: conflicte de dades o negoci classificat
    PREPARED --> PREPARED: interrupció transitòria abans de terminal
    APPLIED --> APPLIED: replay històric, mateixa ordre
    NO_CHANGE --> NO_CHANGE: replay històric, mateixa ordre
    REVIEW_REQUIRED --> REVIEW_REQUIRED: replay històric, mateixa ordre
    APPLIED --> [*]
    NO_CHANGE --> [*]
    REVIEW_REQUIRED --> [*]
```

**Semàntica del codi:** el comandament és únic per clau d'actor+idempotència. Un error després del commit WEB pot deixar `PREPARED`; la següent execució recupera `WEB.fact_relation_maintenance_event` pel mateix `UUID_ITEM` abans de rellegir l'origen. `REVIEW_REQUIRED` terminal és rebutjat/pendent de revisió, no una modificació fiscal.

## 3. Estat del vincle documental WEB

```mermaid
stateDiagram-v2
    [*] --> VERIFIED: alta nova acreditada pel writer #838
    [*] --> PENDING: vincle preexistent/importat no certificat
    [*] --> REVIEW_REQUIRED: vincle preexistent que exigeix revisio
    PENDING --> VERIFIED: writer #838 o UC044 VERIFY_LINK / REPAIR_GROUP
    PENDING --> REVIEW_REQUIRED: UC044 MARK_REVIEW
    VERIFIED --> REVIEW_REQUIRED: UC044 MARK_REVIEW
    REVIEW_REQUIRED --> VERIFIED: nomes UC044 VERIFY_LINK / REPAIR_GROUP
    REVIEW_REQUIRED --> REVIEW_REQUIRED: UC044 MARK_REVIEW sense canvi
    VERIFIED --> VERIFIED: UC044 VERIFY_LINK sense canvi
```

**Precondició de les transicions:** el diagrama només representa links WEB estructuralment vàlids (inclòs `FACTURA_RELACIONADA` positiu). `FactRelationMaintenancePolicy::link()` rebutja links amb grup NULL/incomplet fins i tot per a `MARK_REVIEW`; no existeix una transició implícita de «quarantena universal». Vegeu [guia d'operador 17](17-guia-operador-i-incidencies-2026-10-29.md).

**Validació contra el writer de main:** `sif/src/Service/WebInvoiceRelationWriter.php` fa `INSERT INTO fact_rels ... SYNC_STATE='VERIFIED'` quan l'evidència SIF i el scope WEB han estat revalidats sota locks; també passa un vincle `PENDING` a `VERIFIED`. **No** revalida automàticament un vincle `REVIEW_REQUIRED`: l'escriptor el rebutja amb `EXISTING_LINK_REQUIRES_REVIEW`. Les transicions que parteixen de `REVIEW_REQUIRED` cap a `VERIFIED` del diagrama són, per tant, exclusivament de manteniment manual UC044 amb política i confirmació, no del writer. El diagrama previ, que dibuixava `PENDING` com a estat inicial universal, era inexacte i queda **SUPERAT PER** aquest contrast.

**Limitació de propietat:** UC044 només escriu `SYNC_STATE` i, quan és justificat, `FACTURA_RELACIONADA`; alta inicial de vincle és funció del writer/outbox de #838, no d'UC044. Estat `VERIFIED` no concedeix accés a PDF ni propietat fiscal individual.

## 4. Esquema de dades i enllaços persistents

```mermaid
erDiagram
    SIF_FACTURA ||--o{ SIF_FACT_RELS : "origen documental"
    SIF_FACTURA ||--o{ SIF_UC044_COMMAND : "UUID_FACTURA logic"
    SIF_UC044_COMMAND ||--o| WEB_UC044_EVENT : "UUID_ITEM logic"
    WEB_INSCRIPCIONS }o--o{ WEB_FACT_RELS : "FACTURA_RELACIONADA logic"
    SIF_UC044_COMMAND ||--o{ SIF_AUDIT_EVENT : "correlacio logica"
    SIF_UC044_COMMAND ||--o{ SIF_OPERATIONAL_EVENT : "correlacio logica"
    SIF_FACTURA {
        char36 UUID_FACTURA PK
        string TIPUS_FACTURA
        string ESTAT_FACTURA
        string ESTAT_AEAT
    }
    SIF_FACT_RELS {
        bigint ID PK
        char36 UUID_FACTURA
        string SOURCE_TYPE
        bigint SOURCE_ID
        bigint FACTURA_RELACIONADA
        bigint ID_FACTURA_LINIA
    }
    WEB_INSCRIPCIONS {
        bigint ID PK
        bigint FACTURA_RELACIONADA
        string ANY
        bigint ENTITAT
    }
    WEB_FACT_RELS {
        bigint ID PK
        bigint FACTURA_RELACIONADA
        char36 SIF_UUID_FACTURA
        string TIPUS_DOCUMENT
        string SYNC_STATE
        string IDEMPOTENCY_KEY
    }
    SIF_UC044_COMMAND {
        char36 UUID_ITEM PK
        char36 UUID_RUN UK
        char64 KEY_HASH UK
        char36 UUID_FACTURA
        char64 INPUT_HASH
        json INTENT_JSON
        string STATUS
        json RESULT_JSON
    }
    WEB_UC044_EVENT {
        char36 UUID_ITEM PK
        char36 UUID_RUN
        char36 UUID_FACTURA
        char64 INPUT_HASH
        string ACTOR_ID
        string ACTOR_ROLE
        string REASON_CODE
        string CORRELATION_ID
        json BEFORE_JSON
        json AFTER_JSON
        json RESULT_JSON
    }
```

**Important:** línies entre esquemes SIF i WEB representen relacions **lògiques entre serveis**, no claus foranes ni transacció distribuïda. Les entitats d'auditoria estan simplificades deliberadament, sense inventar-ne columnes: consulteu l'esquema complet dels repositoris d'auditoria. Els DDL UC044 exactes són [SIF](../../../sif/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_commands.sql) i [WEB](../../../web/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_history.sql). **No s'ha verificat aplicació a les BD reals.**

## 5. Contrast amb codi, fluxos alternatius i proves

| Element UML | Component canònic a main | Comprovació |
|---|---|---|
| Actors/rols i frontera | `intranet/SifFactRelationAccess.php`, `intranet/ajax/sif/sifFactRelations.php`, `sif/public/api/fact-relations/manage.php` | `intranet/tests/uc044-access.php` i tests d'entry gates |
| Política de verificació i grup | `sif/src/Service/FactRelationMaintenancePolicy.php` i `WebSifInvoiceBridgePlanner.php` | `sif/tests/run-uc044-policy-smoke-no-db.php`, `WebSifInvoiceBridgePlannerTest.php` |
| Comandaments i recuperació | `sif/src/Repository/PdoFactRelationMaintenanceStore.php` | `sif/tests/run-uc044-maintenance-no-db.php`, `run-uc044-mysql.php` |
| Escriptura històrica única | `WEB.fact_rels` + `fact_relation_maintenance_event` en mateix commit WEB | DDL WEB, tests MySQL i assert de postcondició |
| Impacte fiscal/monetari nul | Política, store i privilegis mínims; sense mutació `factura_registres`/`payment_*` | assertions MySQL en suite UC044; QA hosting no acreditada |

**Criteris de coherència:** un conflicte de grup mixt NULL/conegut (#1293), una rectificativa sense vincle explícit, una línia no corresponent, una matrícula absent o un fingerprint caducat impedeixen VERIFY/REPAIR; MARK_REVIEW conserva el document. El replay de rebut després de commit WEB no implica un segon UPDATE ni una nova verificació del mapping. Cap d'aquests diagrames representa emissió de factura, remissió AEAT o autorització de cobrament.

**Dependències transversals:** [contracte de grup/document](../../05-bases-de-dades/CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md), [dossier UC044 actual](README.md), [matriu de traçabilitat d'aquest tall](12-auditoria-documental-i-matriu-2026-10-29.md), [dossier 01 amb seqüència/activitat/classes](01-manteniment-mapping-web-2026-10-16.md). Les vistes UML a `documentacio-pendent-validacio/` són històriques i no s'han reciclat com a model actual.
