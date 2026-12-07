# UC-076 — UML revalidat al codi de 26/10/2026

> Fotografia anterior a la implementació de font/ingrés/recuperació. **SUPERADA
> PARCIALMENT PER** [seqüència executiva i contracte posterior](03-implementacio-reconstruccio-snapshot-2026-10-26.md).
> Es conserva la distinció main/branca/producció i el perímetre de cada diagrama.

Base main i correccions: [dossier i SHA](01-auditoria-consolidacio-2026-10-26.md).
**DESENVOLUPAT, no ACTUAL PRODUCCIÓ.** Diagrames nous contrastats amb PHP;
no són una promoció dels diagrames històrics. Mermaid no s'ha renderitzat en
aquest lot; estructura revisada estàticament.

## Casos d'ús i frontera de responsabilitat

```mermaid
flowchart LR
  Operator[Operador fiscal autoritzat] --> Classify[UC-074: cas, proposta i confirmació]
  Classify -. contracte incomplet .-> Correct[UC-076: registre corrector]
  Classify -. altra sortida .-> Cancel[UC-075: anul·lació de registre]
  Classify -. altra sortida .-> Rectify[UC-005: factura rectificativa]
  Correct --> Queue[UC-077/054: cua ordenada i intents]
  Queue --> AEAT[AEAT: resultat correlacionat]
  Queue --> Review[UC-008/081: incidència i revisió]
  Read[UC-007/009: consulta autoritzada] --> Correct
```

La fletxa de consulta expressa lectura de l'estat, no execució. UC-031 és l'acció
funcional associada a la subsanació; no crea un segon executor.

## Classes del codi integrat i corregit en aquest lot

```mermaid
classDiagram
  class FiscalRecordService {
    +createSubsanationByUuid(uuid, input) array
    +createSubsanationByNumVisible(number, input) array
  }
  class TransactionRunner {
    +run(callback) mixed
  }
  class FiscalRecordPayloadBuilder {
    +subsanation(invoice, previous, input) array
    +idempotencyKey(type, invoice, payload, input) string
  }
  class FiscalRecordTransitionValidator {
    +validate(invoice, previous, payload) void
  }
  class FiscalRecordRepository {
    +latestForInvoice(db, uuid, lock) array
    +queueStateForRecord(db, uuid, order, lock) array
    +findQueuedResult(db, key, lock, hash) array
    +create(db, invoice, type, key, payload, cancel) array
  }
  class RecordFactory {
    +correct(original, fields, previous, mode, time) array
  }
  FiscalRecordService --> TransactionRunner
  FiscalRecordService --> FiscalRecordPayloadBuilder
  FiscalRecordService --> FiscalRecordTransitionValidator
  FiscalRecordService --> FiscalRecordRepository
  FiscalRecordRepository --> RecordFactory
  FiscalRecordRepository --> RegistrationSnapshot
  FiscalRecordRepository --> HashCalculator
  RecordFactory --> RecordHash
  RecordFactory --> XmlCodec
  XmlCodec --> SchemaManifest
```

Les classes UC-074 d'aprovació, evidence guard i source verifier de #1316 encara
no són dependències integrades de `FiscalRecordService` a la base main.

## Seqüència del CLI integrat: nominal, reús i error

```mermaid
sequenceDiagram
  participant C as CLI process-fiscal-record
  participant A as FiscalRecordArguments
  participant S as FiscalRecordService
  participant T as TransactionRunner
  participant R as FiscalRecordRepository
  participant DB as MySQL (no executat)
  C->>A: parse(type, selector, reason, kind, local JSON)
  A-->>C: selector exclusiu i input
  C->>S: createSubsanationByUuid / ByNumVisible
  S->>T: run(callback)
  T->>DB: BEGIN
  alt BEGIN=false
    T-->>C: 503, callback no invocat
  else Transacció iniciada
    S->>DB: factura, registre i cua amb locks
    S->>S: payload + request_hash + clau
    S->>R: findQueuedResult(clau, hash)
    alt Mateixa petició existent
      R-->>S: resultat immutable reutilitzat
    else Nova petició
      S->>S: validate(transició)
      S->>R: create(SUBSANACIO, markCancelled=false)
      R->>DB: lock cadena global
      R->>R: RegistroAlta, XML/XSD, huella i hash intern
      R->>DB: INSERT registre + cua; UPDATE cadena
    end
    T->>DB: COMMIT
    alt COMMIT confirmat
      T-->>C: resultat creat o reutilitzat
    else COMMIT=false o excepció
      T->>DB: rollback best effort si activa
      T-->>C: error primari, reconciliar, sense reexecutar callback
    end
  end
```

SQLSTATE 23000: el servei només intenta rellegir el mateix resultat; si falta o
canvia el fingerprint, falla. El diagrama no implica que s'hagin provat locks,
atomicitat real o durabilitat MySQL.

## Activitat per entrada/apartat

```mermaid
flowchart TD
  Entry{Entrada revisada} -->|Consulta Intranet| ReadGate[Gates UC001/007, sessió, origen i rol]
  ReadGate --> Hmac[Client HMAC a query.php]
  Hmac --> ReadOnly[Factura, últim registre i documents; sense mutar]
  Entry -->|Preview CLI| Args[Parser compartit i lectures]
  Args --> Valid[Idempotència, transició i XML/XSD]
  Valid --> Advisory[Retorn consultiu; cap escriptura]
  Entry -->|Procés CLI main| Writer[Servei transaccional antic]
  Writer --> Result[Clau, ordre i hash; pendent de transport]
  Entry -->|HTTP de la branca 1316| Strict[Contracte tipificat]
  Strict --> Source{SUBSANACIO?}
  Source -->|Sí| Block[503: falta font autoritativa; abans de DB]
  Source -->|No| Other[UC075 sota guards de la candidata]
  Entry -->|Anul·lació legacy| Retired[410]
```

No hi ha formulari executable de subsanació a main. Proposta/confirmació de la
pantalla Intranet resten pendents del contracte comú; no es modelen com a botons actius.

## Estats d'entrega i recuperació

```mermaid
stateDiagram-v2
  [*] --> PENDING: mateix registre i job congelats
  PENDING --> PROCESSING: claim amb token i intent durable
  RETRY --> PROCESSING: backoff vençut, mateix job
  PROCESSING --> SENT: resultat terminal correlacionat
  PROCESSING --> REVIEW: incertesa, evidència incompleta o lock caducat
  PROCESSING --> RETRY: error inequívocament reintentable
  RETRY --> DEAD_LETTER: pressupost esgotat
  REVIEW --> SENT: reconciliació autoritzada amb evidència
  SENT --> [*]
```

SENT pot portar ACCEPTED, ACCEPTED_WITH_ERRORS o REJECTED. REVIEW/DEAD_LETTER i
HOLD de flux impedeixen saltar el capçal. No es representa un botó «reenviar»
que elimini aquesta barrera. Reconciliació UC-009 i incidències tenen fronts propis.

## Objectiu funcional pendent de codi

```mermaid
sequenceDiagram
  participant I as Procés Intranet d'origen
  participant U as UC-074 canònic
  participant F as Font autoritativa de correcció
  participant E as Executor UC-076 existent
  I->>U: cas autoritatiu + actor + evidència
  U->>F: recuperar i versionar dades corregides
  F-->>U: dades verificades o bloqueig
  U-->>I: proposta justificada, font i versió
  I->>U: confirmació amb permís
  U->>E: ordre aprovada vinculada a decisió
  E->>F: revalidar sota transacció
  E-->>U: registre creat/reutilitzat + clau + estat
  U-->>I: resultat correlacionat consultable i recuperable
```

**FINAL pendent:** la font funcional real, el contracte general UC-074, la
projecció tipificada i el consumidor/represa no queden implementats per aquest
diagrama ni per l'existència del default verifier de #1316. Tampoc es deriven
comunicacions noves, retorn de diners o documents al destinatari.
