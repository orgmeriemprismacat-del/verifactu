# UC-051 — UML i diagrames contrastats després d'UC-086

**Tall de codi:** main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7 (29/10/2026).
**Estat:** diagrames DOCUMENTALS en candidata de PR; no es presenten com a validació executable ni com a model de dades desplegat.
**Fitxa de traçabilitat:** [Auditoria documental i matriu de cobertura](2026-10-29-auditoria-documental-traçabilitat-post-uc086.md).
**Regla:** s'utilitzen els noms de classes i taules existents, separant el receptor UC-051, el worker UC-003/052, el ledger d'auditoria UC-086 i el guard de revocació UC-013.

**Annexos de suport a aquesta UML:** [contracte HTTP i flux](2026-10-29-especificacio-funcional-i-contracte-http.md), [criteris de prova](2026-10-29-criteris-acceptacio-matriu-proves.md), [runbook de recuperació](2026-10-29-runbook-observabilitat-i-recuperacio.md), [encaix fiscal indirecte](2026-10-29-encaix-verifactu-sif-i-control-documental.md). Tots aquests fitxers són documents de la candidata, no de main, fins a fusió autoritzada.

## 1. Abast i justificació

La UC-051 és una frontera de seguretat i traçabilitat distribuïda en **dues fases de custòdia/operació i processos de cua**, de manera que són necessaris cinc diagrames específics: activitat, seqüència, estats, components i dades. El diagrama d'actors i límits de casos d'ús es comparteix amb UC-003/052/063 i no cal duplicar-lo; el desplegament segueix l'arquitectura PAY/SIF transversal. Les relacions a la figura ER són **lògiques, no afirmacions de claus foranes físicament instal·lades**.

El [UML antic pendent de validació](../../../documentacio-pendent-validacio/07-uml-integrat/uc-051-callback-redsys-anomal.md) està obsolet respecte de la caducitat comprovada, la quarantena de journal i la instrumentació UC-086 del 26/10. No es modifica, destrueix ni promociona mecànicament.

**Diagrames transversals reutilitzats amb control de vigència:**

- [UC-003 — UML de receptor, worker, classes i estats de cua](../UC-003/02-uml-contrastats.md): document històric referit a `main@eda2f15f`; és útil com a **mapa de responsabilitats**, però les signatures/mètodes i etiquetes `ACTUAL` corresponen al seu tall, **no** certifiquen `main@6a92f061`. Contrast recent al [dossier UC-003 postmerge](../UC-003/23-consolidacio-postmerge-2026-10-18.md).
- [UC-052 — UML integrat al seu README de cua i incidents](../UC-052/README.md): responsabilitat de claim, retry, reaper i operació; els diagrames es llegeixen amb les notes postmerge del mateix fitxer, no com a autorització d'un replay manual d'INCIDENT.
- [UC-063 — UML de creació d'intents i retorn TPV](../UC-063/02-uml-actual-final.md): distingeix explícitament `ACTUAL_DESENVOLUPAT` i `FINAL`; cap estat FINAL no és prova de codi fusionat o validació.

Els cinc diagrames d'aquest document modelen **només** les transicions i dependències comprovades d'UC-051 al SHA de 29/10. No s'han duplicat els processos generals del checkout, els estats complets del worker ni el desplegament PAY. La representació `erDiagram` és lògica, no una migració SQL.


## 2. Diagrama d'activitat: notificació, alternatives i errors

~~~mermaid
flowchart TD
    A([Redsys envia callback]) --> B{Mètode POST?}
    B -- No --> X405[405 i sortida]
    B -- Sí --> C{Envelope i límits vàlids?}
    C -- No --> X4[Rebuig 4xx sense evidència de confiança]
    C -- Sí --> D{MAC V1/V2 validada?}
    D -- No --> X4
    D -- Sí --> E[Lock crític per DS_ORDER]
    E --> F[archiveVerified: COMMIT independent de rebut signat]
    E -. Fallada de lock .-> E500[500 sense custòdia nova]
    F --> G{Clau V1 retirada o journal REVIEW_REQUIRED?}
    F -. Error de custòdia .-> XERR[Error de fase sense acceptació]
    G -- Sí --> Q1[markReview: COMMIT propi REVIEW_REQUIRED]
    Q1 --> Q2[Reutilitzar o reparar incident amb auditoria UC-086]
    Q1 -. Error de quarentena .-> XERR
    Q2 --> QR[Retornar REVIEW; cap feina fiscal nova]
    Q2 -. Error d'auditoria o incident .-> XERR
    G -- No --> H[PaymentActionGateway: transacció d'auditoria UC-086]
    H --> I{Intenció / notificació coherents?}
    I -- Error tipificat conegut --> Q1
    I -- Error no recuperable --> XERR
    I -- Sí --> J{Resultat del banc i estat?}
    J -- Denegat --> K[redsys_notifications ERROR; cap job]
    J -- Primera autorització no PENDING o expirada --> L[Notificació REVIEW i incident canònic]
    L --> M[markReview journal]
    M --> QR
    M -. Fallada de marca REVIEW .-> XERR
    J -- Duplicat equivalent --> N[Consultar job existent; mai recrear-lo]
    J -- Primera autorització vigent --> O[Notificació VALIDATED i enqueue únic]
    K --> R[Alliberar lock]
    N --> R
    O --> R
    QR --> R
    R --> V{RELEASE_LOCK correcte?}
    V -- Sí --> Z([Resposta JSON única del resultat conservat])
    V -- No --> E500
    XERR --> RERR[Alliberar lock en finally]
    RERR --> X500[500 sanejat; no publicar èxit]
~~~

**Lectura:** una signatura correcta no autoritza per si sola factura, pagament, devolució ni cua AEAT. Els errors d'entrada malformada s'aturen abans de la custòdia de confiança. L'estat REVIEW imposa conciliació separada. L'excepció 405 del mètode no POST s'emet abans de la infraestructura JSON del callback.

## 3. Diagrama de seqüència: commits independents i auditoria

~~~mermaid
sequenceDiagram
    autonumber
    actor Redsys
    participant API as callback.php PAY
    participant V as RedsysSignatureValidator
    participant Lock as RedsysOrderCriticalSection
    participant J as RedsysSignedCallbackEvidenceRepository
    participant GW as PaymentActionGateway UC-086
    participant S as RedsysCallbackService
    participant Q as RedsysCallbackQueueRepository
    participant R as RedsysSignedCallbackReviewService
    participant DB as SIF MySQL
    participant Worker as Worker UC-003/052

    Redsys->>API: POST Ds_*
    API->>API: Validar tipus/mida i POST
    API->>V: decodeAndVerify
    V-->>API: DS_ORDER, MAC validada i identitat
    API->>Lock: acquire(DS_ORDER)
    API->>J: archiveVerified(payload, retiredKey)
    J->>DB: BEGIN, INSERT/lectura 1062, COMMIT
    J-->>API: CAPTURED o REVIEW_REQUIRED
    alt Clau retirada o evidència ja en REVIEW
        API->>R: quarantine(ordre, hash, motiu)
        R->>DB: BEGIN, markReview, COMMIT propi
        R->>GW: Registre audit d'intent i resultat
        GW->>DB: Incident canònic o reparació idempotent + terminal
        R-->>API: REVIEW sense cua
    else Primera entrada ordinària
        API->>GW: run(context, funció transaccional)
        GW->>S: receiveAuthorizedCallbackInTransaction
        S->>DB: SELECT intenció + notificació FOR UPDATE
        alt Autorització vigent PENDING
            S->>DB: INSERT notificació VALIDATED
            S->>Q: enqueue únic
            Q->>DB: INSERT job
        else Denegació bancària
            S->>DB: INSERT notificació ERROR
        else Autorització tardana/no PENDING
            S->>DB: Notificació REVIEW + incident canònic
        else Duplicat coherent
            S->>Q: findByNotificationId (no reenqueue)
        else Desajust / contradicció tipificada
            S--xGW: SifException / rollback fase canònica
        end
        GW->>DB: COMMIT o rollback transaccional
        alt Conflicte tipificat rescatat per API
            API->>R: quarantine en transaccions pròpies
        else Resultat REVIEW de la fase canònica
            API->>J: markReview
        end
    end
    API->>Lock: release
    API-->>Redsys: Un únic JSON o error sanejat
    Note over Q,Worker: Notificació VALIDATED pot generar job QUEUED, el worker el consumeix separadament
    Worker->>DB: assertWorkerMaySettle: revisió/revocació UC-013
    Note over Worker,DB: CHARGE, factura, AEAT i PDF pertanyen a altres UC, no verificats aquí
~~~

**Precisió:** el canvi a UC-086 del 26/10 afecta callback.php, RedsysCallbackService i RedsysSignedCallbackReviewService. El journal signat conserva el commit separat encara que la segona fase falli. El diagrama mostra el camí conceptual del worker, no un test E2E observat.

## 4. Diagrama d'estats: dues persistències diferents

~~~mermaid
stateDiagram-v2
    state "Custòdia signada" as Custodia {
        [*] --> CAPTURED: Evidència MAC validada amb clau vigent
        [*] --> REVIEW_REQUIRED: Signatura vàlida amb clau V1 retirada
        CAPTURED --> REVIEW_REQUIRED: marca de quarantena
        REVIEW_REQUIRED --> REVIEW_REQUIRED: replay idempotent/reparació
        CAPTURED --> CAPTURED: replay del mateix hash
    }

    state "Notificació Redsys" as Notificacio {
        [*] --> VALIDATED: Primera autorització PENDING vigent
        [*] --> ERROR: Denegació bancària
        [*] --> REVIEW: Autorització tardana/no PENDING
        VALIDATED --> VALIDATED: Replay equivalent, job conservat
        ERROR --> ERROR: Replay equivalent
        REVIEW --> REVIEW: Replay equivalent sense nou job
    }
~~~

No són dues màquines lligades per una FK obligatòria. Un callback signat amb journal CAPTURED pot trobar la seva notificació REVIEW i marcar el journal després. El cas de clau V1 retirada pot quedar en REVIEW_REQUIRED sense notificació canònica. Un callback contradictori **no** és una transició vàlida cap a una notificació nova: es conserva evidència i es tracta en quarantena. DUPLICATE és una **qualificació/resposta**, no l'estat persistent de la notificació. L'estat PROCESSED és del job de cua, no del rebut bancari.

## 5. Diagrama de components i responsabilitats

~~~mermaid
flowchart LR
    Redsys[Redsys] --> API[PAY: public/api/redsys/callback.php]
    API --> Validator[RedsysSignatureValidator]
    API --> OrderLock[RedsysOrderCriticalSection]
    API --> Evidence[RedsysSignedCallbackEvidenceRepository]
    API --> GW[PaymentActionGateway UC-086]
    API --> Review[RedsysSignedCallbackReviewService]
    GW --> Callback[RedsysCallbackService]
    Callback --> IntentRepo[RedsysPaymentIntentRepository]
    Callback --> NotificationRepo[RedsysNotificationRepository]
    Callback --> IncidentRepo[IncidentRepository]
    Callback --> QueueRepo[RedsysCallbackQueueRepository]
    Review --> Evidence
    Review --> IncidentRepo
    Review --> GW
    QueueRepo -. downstream .-> Worker[RedsysCallbackWorker UC-003/052]
    Worker --> Fence[assertWorkerMaySettle UC-013]
    Worker -. autoritzat i validat .-> Financial[Handlers econòmics / SIF fiscal altres UC]

    subgraph SQL[SIF MySQL privat]
        IntentTable[redsys_payment_intent]
        NotificationTable[redsys_notifications]
        EvidenceTable[redsys_signed_callback_evidence]
        QueueTable[redsys_callback_queue]
        IncidentTable[errors_verifactu]
        AuditTable[payment_action_event]
    end

    IntentRepo --> IntentTable
    NotificationRepo --> NotificationTable
    Evidence --> EvidenceTable
    QueueRepo --> QueueTable
    IncidentRepo --> IncidentTable
    GW --> AuditTable
~~~

WEB i INTRANET són canals de negoci i consultes d'altres UC, **no participants que puguin signar o recrear una notificació Redsys**. Les respostes documentades d'aquest callback no constitueixen una confirmació de liquidació del worker.

## 6. Diagrama ER lògic de les taules implicades

Per als camps físics, claus SQL i cardinalitats, consultar el [Diccionari de persistència, claus i transaccions](2026-11-02-diccionari-persistencia-i-fronteres-transaccionals.md); aquest ER és deliberadament conceptual.

~~~mermaid
erDiagram
    REDSYS_PAYMENT_INTENT {
        char36 UUID_INTENT PK
        varchar DS_ORDER UK
        int IDPAG
        varchar SOURCE_TYPE
        varchar SOURCE_ID
        decimal EXPECTED_AMOUNT
        varchar STATUS
        datetime EXPIRES_AT
    }
    REDSYS_NOTIFICATIONS {
        bigint ID PK
        varchar DS_ORDER
        decimal IMPORT
        varchar RESPONSE_CODE
        varchar STATUS
        varchar SIGNATURE_VERSION
        char64 PAYLOAD_HASH
    }
    REDSYS_SIGNED_CALLBACK_EVIDENCE {
        bigint ID PK
        varchar DS_ORDER
        char64 PAYLOAD_HASH
        json SIGNED_PAYLOAD_JSON
        varchar STATUS
    }
    REDSYS_CALLBACK_QUEUE {
        bigint ID PK
        bigint NOTIFICATION_ID
        char36 UUID_INTENT
        varchar STATUS
        int ATTEMPTS
    }
    ERRORS_VERIFACTU {
        varchar IDEMPOTENCY_KEY
        varchar SOURCE_TYPE
        varchar SOURCE_ID
        varchar TIPUS_INCIDENCIA
    }
    PAYMENT_ACTION_EVENT {
        varchar REQUEST_ID
        varchar CORRELATION_ID
        varchar RESULT
        boolean IS_TERMINAL
    }
    REDSYS_PAYMENT_INTENT ||--o| REDSYS_NOTIFICATIONS : "DS_ORDER, un registre logic"
    REDSYS_PAYMENT_INTENT o|--o{ REDSYS_SIGNED_CALLBACK_EVIDENCE : "DS_ORDER opcional, diversos hashes"
    REDSYS_NOTIFICATIONS ||--o| REDSYS_CALLBACK_QUEUE : "notification ID, zero o un job"
    REDSYS_NOTIFICATIONS o|--o{ ERRORS_VERIFACTU : "incidencia correlacionada opcional"
    REDSYS_PAYMENT_INTENT o|--o{ PAYMENT_ACTION_EVENT : "correlacio aplicativa, sense FK"
~~~

**No inferir DDL:** les dues darreres entitats (ERRORS_VERIFACTU, PAYMENT_ACTION_EVENT) són una **representació conceptual parcial**. A `payment_action_event` el DDL real defineix `RESULT` i `IS_TERMINAL` —**no** una columna `STATUS`— segons `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql`; els tipus resumits del diagrama no substitueixen la migració. En particular, els enllaços de DS_ORDER, notificació, incidència i auditoria poden ser **correlacions aplicatives, sense FK SQL**; no crear cap migració ni índex a partir del dibuix. Consulteu els SQL reals dels repositoris i migracions. El model inclou la custòdia d'una ordre desconeguda que, per definició, pot no tenir una fila d'intenció compatible. Per això la correlació d'intenció a journal és opcional, la notificació canònica és com a màxim una per DS_ORDER i el job és com a màxim un per notificació; les cardinalitats són lògiques i s'han de contrastar contra els índexs reals abans d'usar-les com a model físic.

## 7. Validació de la sintaxi Mermaid (02/11/2026)

**Execució real del parser Mermaid: 5/5 PASS** (activitat, seqüència, estats, components i ER). [Evidència JSON, checksum i tipus retornat](evidencia-mermaid-sintaxi-2026-11-02.json). Els blocs del Markdown es van comparar amb els parsejats mitjançant longitud UTF-16 i FNV32 del text exacte; el blob contrastat de l'UML és `bbecb5ec9a9cd1cc1d0c156ebb33963eb79bc59b`.

**Defecte reproduït i corregit:** en la primera passada, el diagrama de seqüència fallava perquè el parser interpretava els punts i coma en missatges i notes com a separadors de sentències. Substituïts per comes, la segona passada retorna **5/5 PASS**. La validació s'ha executat amb l'API `mermaid.parse()` d'un paquet Mermaid inclòs a les dependències Gradio i un harness Node que substitueix la sanitització DOM només per fer parsing sense navegador. **No s'ha executat el render gràfic de GitHub ni una auditoria de seguretat del HTML**, i per tant no es marca cap comprovació visual com a PASS.

## 8. Validació, dependències i límits documentals

| Diagrama | Necessari | Estat a main en el tall | Acció |
| --- | --- | --- | --- |
| Activitat | Sí | UML antic no canònic/desactualitzat | Preparat aquí, provar renderització després d'integració |
| Seqüència | Sí | UML antic no reflecteix UC-086 | Preparat aquí, revisar amb UC-003/052/086 |
| Estats | Sí | Descripció parcial, sense model contrastat del journal | Preparat aquí, provar casos REVIEW i retry |
| Components | Sí | Descripció textual disseminada | Preparat aquí, revisar classes realment actives |
| ER lògic | Sí | Migracions disponibles i model SIF compartit | Preparat aquí, mai substituir DDL |
| Casos d'ús | Reutilitzar | Enllaços UC-003/052/063 i UML històric | No duplicar; revisar el model compartit |
| Desplegament | No propi | Arquitectura PAY general / manifest | No duplicar el desplegament comú |

**Tests existents NO reexecutats en aquest treball:** suites UC-051 offline, run-redsys-callback-review-tests.php amb BD segregada, contracte del manifest i #1085. Evidència històrica 120/120 PHP dels blobs de 17/10 i 25/25 de la PR #1158 pendent: no certifiquen aquest SHA actual.

**GO/NO-GO:** aquests diagrames són documentació en una branca específica; fins que es revisin i fusionin són **NOMÉS EN PR**, no UML integrat a main. Les proves bancàries, MySQL8, concurrència, host i PRE/PROD segueixen **NO VERIFICADES**. No hi ha cap canvi de PHP, JavaScript, SQL, dades operatives, flags ni desplegament.
