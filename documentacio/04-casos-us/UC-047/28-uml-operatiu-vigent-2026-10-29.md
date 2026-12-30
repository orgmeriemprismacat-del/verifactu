# UC-047 — UML operatiu versionable, fotografia de main 29/10/2026

**Font de veritat de les responsabilitats:** main `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`; implementació integrada des de PR #946, ampliada pel postcommit conjunt #1331. Els diagrames reflecteixen **el codi integrat**, no acrediten l'execució física de DDL, MySQL, callbacks o desplegament. Diagramació Mermaid per a visualització nativa GitHub.

**Llegenda:** fletxa plena = relació/successió; opcions OFF/ON són gates del codi, no entorns certificats. `VERSION_NO` i `SNAPSHOT_HASH` aquí són revisions de **projecció**, no hash de registre de facturació.

## 1. Casos d'ús i actors

```mermaid
flowchart LR
  producer["Productor SIF: callback Redsys / CLI"] --> uc47["UC-047: projectar resum confirmat"]
  operator["Operador tècnic autoritzat"] --> recover["UC-047: inspeccionar / recuperar / reobrir"]
  uc47 --> version["Capturar revisió operativa"]
  uc47 --> journal["Registrar journal i ítems"]
  uc47 --> web["Projectar estat i història WEB"]
  uc47 --> verify["Postverificar fonts SIF"]
  recover --> verify
  verify --> journal
  consumer["Lector WEB REGAL/INSCRIPCIO"] --> read["Consultar estat estructurat"]
  web --> read
  other["UC-002 / UC-003 / UC-015 / UC-016 / UC-023"] --> producer
  uc47 -.->|incidència| uc53["UC-053: conciliació / investigació"]
  uc47 -.->|postcommit separat| uc58["UC-058: notificacions"]
```

**Límits:** Redsys emet l'esdeveniment/confirmació a través d'UC-003; UC-047 **no** captura cobrament ni envia notificacions. No s'infereix cap funcionalitat INTRANET activa a partir d'aquest diagrama.

## 2. Activitat — OFF, ON, alternatives i recuperació

```mermaid
flowchart TD
  A["SIF confirma commit de factura/pagament"] --> B{"Flag SIF_UC047_WEB_WRITE_ENABLED = '1'?"}
  B -->|No| OFF["Camí de resum legacy preexistent; sense journal UC-047 nou"]
  B -->|Sí| C{"Preflight: UUID, estat SIF, sessions i escriptor WEB separat?"}
  C -->|No| ERR["Error / recuperació externa; mai nou CHARGE"]
  C -->|Sí| L["GET_LOCK per UUID de factura"]
  L --> R["Llegir SIF: factura, fonts, assignacions"]
  R --> J["Capturar revisió i beginAttempt al journal SIF"]
  J --> W["BEGIN WEB: locks per font; escriure notes, state i history"]
  W --> D{"Escriptura i postcondicions WEB correctes?"}
  D -->|No| RB["ROLLBACK WEB; RETRY o REVIEW_REQUIRED si hi ha journal"]
  D -->|Sí| WC["COMMIT WEB"]
  WC --> P{"Postflight SIF: identitat i pagament encara vàlids?"}
  P -->|No: conflicte| REVIEW["REVIEW_REQUIRED amb causa"]
  P -->|No: dependència| RETRY["RETRY amb codi sanititzat"]
  P -->|Sí| VERIFIED["VERIFIED + ítems UPDATED / ALREADY_SYNCED"]
  VERIFIED --> N{"SIF ha canviat d'estat després del COMMIT WEB?"}
  N -->|No| OK["Resum operatiu visible al lector WEB"]
  N -->|Sí, menys de 3 passades| R
  N -->|Sí, límit| LIMIT["Error recuperable 503 després de 3 observacions; no implica RETRY ja desat"]
  RB --> REC["Recuperació per UUID / projection key"]
  REVIEW --> MAN{"Reobertura aprovada amb actor i motiu?"}
  MAN -->|No| STOP["Bloqueig i incidència revisable"]
  MAN -->|Sí| REC
  RETRY --> REC
  REC --> L
```

**Nota tècnica:** aquest diagrama conceptual no substitueix el punt exacte de captura de cursor ni la semàntica de fallada pre-journal; no s'afirma `RETRY` persistit si la fallada és anterior a `beginAttempt`.

## 3. Seqüència de responsabilitats (sense transacció distribuïda)

```mermaid
sequenceDiagram
  autonumber
  participant P as Productor/worker postcommit
  participant S as SIF: factura i payments
  participant R as LegacySummaryRecoveryService
  participant J as RevisionRepository + ProjectionJournal (SIF)
  participant V as LegacySyncPostCommitVerifier
  participant W as WEB InnoDB
  participant LEGACY as LegacySyncRepository (SIF/PAY PHP)
  participant C as SifLegacySummaryReader
  P->>S: F1 / CHARGE ja confirmats (fora d'UC-047)
  S-->>P: UUID_FACTURA, UUID_PAYMENT
  alt Gate OFF
    P->>LEGACY: Resum legacy compatible (sense journal nou)
  else Gate ON i escriptor WEB separat validat
    P->>R: project / refresh (sessions SIF i WEB independents)
    R->>S: GET_LOCK, llegir factura i assignacions CONFIRMED
    S-->>R: Estat vigent i fonts
    R->>J: capture revisió i beginAttempt durable
    R->>V: sync(..., version)
    V->>W: BEGIN, SELECT FOR UPDATE, notes i state/history
    W-->>V: COMMIT WEB i outcomes
    V-->>R: UPDATED / ALREADY_SYNCED
    R->>S: Revalidar fonts/estat després del COMMIT WEB
    alt Fonts intactes
      R->>J: VERIFIED + checkpoints
      alt Estat SIF avançat
        R->>S: Repetir observació fins a 3 passades
      end
    else Conflicte o dependència fallida
      R->>J: REVIEW_REQUIRED / RETRY (quan journal existent)
    end
    R-->>P: Resultat o error, mai nou pagament
    R->>S: RELEASE_LOCK
  end
  C->>W: SELECT state, i history quan manca state
  W-->>C: Revisió estructurada o error explícit
```

## 4. Diagrama d'estats del journal

```mermaid
stateDiagram-v2
  [*] --> PENDING: beginAttempt
  PENDING --> VERIFIED: postcondicions WEB + SIF correctes
  PENDING --> RETRY: indisponibilitat recuperable
  PENDING --> REVIEW_REQUIRED: conflicte / postcondició no verificable
  RETRY --> PENDING: nou intent
  REVIEW_REQUIRED --> RETRY: reopen(actor, reason)
  VERIFIED --> PENDING: beginAttempt reutilitza petició verificada (no inspect)
  VERIFIED --> SUPERSEDED: nova revisió VERIFIED de la mateixa factura
```

**Guard important:** `inspect()` és una consulta read-only, **mai una transició**. `SUPERSEDED` conserva la petició i els esdeveniments, sense esborrat. Aquesta és una vista de lectura; les transicions exactes per `beginAttempt`, `finish`, `reopen` i `supersede` estan condicionades pels guards de `LegacySummaryProjectionJournal.php`. `VERIFIED` pot ser objecte de revalidació, però no es permet fer retrocedir `REVIEW_REQUIRED` ni `SUPERSEDED` sense els controls exigits pel repositori. La petició i la traça antiga no s'esborren.

## 5. Diagrama de components

```mermaid
flowchart LR
  subgraph PAY["PAY/SIF: codi PHP executor"]
    BOOT["Bootstrap callback / CLI"] --> WKR["RedsysLegacySyncingProcessor"]
    WKR --> LSS["LegacySyncService"]
    LSS --> REC["LegacySummaryRecoveryService"]
    REC --> REV["LegacySummaryRevisionRepository"]
    REC --> JOR["LegacySummaryProjectionJournal"]
    REC --> VER["LegacySyncPostCommitVerifier"]
    VER --> REP["VersionedLegacySummaryRepository"]
    VER --> LEGREP["LegacySyncRepository"]
    BOOT --> WR["Uc047LegacyWebWriterConnection"]
    WR -.->|"PDO WEB separat"| VER
  end
  subgraph SIFSTORE["Base de dades SIF"]
    SIFDB[("factura, fact_rels, payments, journal, revision")]
  end
  subgraph WEBSTORE["Base de dades WEB"]
    WEBDB[("inscripcions, regal, state, history")]
  end
  subgraph WEBCODE["WEB: codi consumidor"]
    READER["SifLegacySummaryReader (read-only)"]
  end
  REV --> SIFDB
  JOR --> SIFDB
  REC --> SIFDB
  REP --> WEBDB
  LEGREP --> WEBDB
  READER --> WEBDB
```

Les classes `VersionedLegacySummaryRepository`, `LegacySyncRepository` i `Uc047LegacyWebWriterConnection` s'executen dins de PAY/SIF i actuen sobre una **connexió a la BD WEB**: no són codi allotjat al procés PHP de WEB. El lector `SifLegacySummaryReader` sí pertany a `web/inc/`. L'executor monetari/AEAT és extern a aquesta UC. Les migracions corresponen a ambdós servidors i no s'apliquen amb aquest document.

## 6. ER lògic acotat als objectes UC-047

```mermaid
erDiagram
  SIF_FACTURA ||--o| SIF_LEGACY_SUMMARY_REVISION : "UUID_FACTURA"
  SIF_FACTURA ||--o{ SIF_LEGACY_SUMMARY_PROJECTION : "UUID_FACTURA"
  PAYMENT_TRANSACTION |o--o{ SIF_LEGACY_SUMMARY_PROJECTION : "UUID_PAYMENT opcional"
  SIF_LEGACY_SUMMARY_PROJECTION ||--o{ SIF_LEGACY_SUMMARY_PROJECTION_ITEM : "PROJECTION_KEY"
  SIF_LEGACY_SUMMARY_PROJECTION ||--o{ SIF_LEGACY_SUMMARY_PROJECTION_EVENT : "PROJECTION_KEY"
  SIF_LEGACY_SUMMARY_PROJECTION {
    char64 PROJECTION_KEY PK
    char36 UUID_FACTURA FK
    char36 UUID_PAYMENT FK
    varchar STATUS
    int ATTEMPTS
    varchar LAST_ERROR_CODE
  }
  SIF_LEGACY_SUMMARY_REVISION {
    char36 UUID_FACTURA PK
    bigint VERSION_NO
    char64 SNAPSHOT_HASH
  }
  WEB_SIF_LEGACY_SUMMARY_STATE {
    char36 UUID_FACTURA PK
    varchar SOURCE_TYPE PK
    bigint SOURCE_ID PK
    bigint VERSION_NO
    char64 PROJECTION_KEY
  }
  WEB_SIF_LEGACY_SUMMARY_HISTORY {
    char36 UUID_FACTURA PK
    varchar SOURCE_TYPE PK
    bigint SOURCE_ID PK
    bigint VERSION_NO PK
    char64 PROJECTION_KEY
  }
  WEB_SIF_LEGACY_SUMMARY_STATE |o..o{ WEB_SIF_LEGACY_SUMMARY_HISTORY : "mateixa clau de font; relacio logica"
```

**ER:** noms de nodes abreujats per evitar ambigüitat de servidor; consultar els noms físics reals de [migració journal](../../../sif/database/migrations/2026_10_16_000047_add_legacy_summary_projection_journal.sql), [revisions](../../../sif/database/migrations/2026_10_16_000048_add_legacy_summary_revisions.sql), [estat/història WEB](../../../web/database/migrations/2026_10_16_000047_add_sif_summary_state.sql). **No existeix FK entre SIF i WEB**; la relació WEB state/history del diagrama és lògica. Les FKs que sí declara SQL viuen dins SIF.

## 7. Desplegament, estats de verificació i reutilització

Un diagrama de desplegament **específic** no és necessari: el component usa la topologia general [ENVIRONMENTS](../../../sif/config/ENVIRONMENTS.md) i la separació PAY/WEB; la particularitat d'UC-047 és el writer WEB restringit a DEV/TEST/PRE sota gate OFF per defecte, **no** un host nou.

Reutilització: [seqüència/recuperació anterior](04-sequencia-postcommit-i-errors-2026-10-18.md) i [dossier històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-047-sincronitzar-estat-cap-llegat.md) són antecedents; el segon **no** és canònic perquè no modela els serveis actuals de revisió i journal. Els sis fragments Mermaid s'han validat en un parser local (**6/6 PASS**) amb font comprovada contra el Git blob `1d91888f508e60bdabac559570ddf2e6978e46f3`: [evidència parser Mermaid 6/6](../../05-proves-i-evidencies/UC-047/2026-10-29-mermaid-syntax-parser.json). La validació va utilitzar un adaptador temporal per suplir el DOM/sanejament absent de Node i **no acredita el render SVG, el sanejament HTML ni la revisió visual**. Continua pendent la visualització real a GitHub abans de la fusió documental.
