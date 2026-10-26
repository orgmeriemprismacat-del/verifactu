# UC-054 — UML i traçabilitat de l'operació de cua fiscal AEAT

**Tall canònic de lectura (18/10/2026):** `main@569ab4a566a066a446ffef265636c451f74da4ee`.
**Canvis encara NO integrats:** PR #924, branca `audit/uc054-queue-review-preflight-20261015`, correcció CLI i API de diagnòstic de la cua.
**Perspectives:** els nodes «main» indiquen codi integrat però no un servei desplegat; els nodes «#924» indiquen només codi en branca. **NO-GO PRE/PROD** fins a proves i activació autoritzades.

## 1. Actors, casos d'ús i fronteres

```mermaid
flowchart LR
  CRON["Cron / procés autoritzat"] --> PRE["UC-054: preflight CLI i seguiment de cua"]
  CRON --> WORK["UC-009: remissió individual serial"]
  OPER["Responsable amb permisos"] --> UI["Panell intranet (503 a main)"]
  UI -.-> BRIDGE["Bridge intern amb sessió/CSRF"]
  BRIDGE -.-> API["API AEAT HMAC + READ / RECONCILE"]
  API --> READ["UC-054: summary, list, detail i preflight"]
  API --> RECON["UC-054: conciliació REVIEW amb prova"]
  WORK --> AEAT["AEAT: resposta de registre"]
  WORK --> INC["UC-008 / UC-081: incidències"]
  WORK --> RETRY["UC-077: retry i dead-letter"]
  RECON --> INC
  INC -.-> MSG["Notificacions (dependència, no acreditades E2E)"]
  RECON -.-> CORR["UC-005/030/031: classificació fiscal separada"]
```

El panell `intranet/sif-registres-aeat.php` i el bridge segueixen amb barreres HTTP 503 al codi de `main`; el diagrama de consulta és una **ruta programada/no activada**, no una prova de sessió, permisos o notificacions funcionals. No hi ha una ruta de segon enviament SOAP des de `reconcile` o `reconcile_evidence`.

## 2. Seqüència A — consulta i preflight (main + extensió #924)

```mermaid
sequenceDiagram
  actor O as Responsable tècnica
  participant UI as Intranet [503 actual]
  participant B as Bridge/sessió (inactiu)
  participant API as operations.php (#924)
  participant PRE as AeatPreflight
  participant DB as MySQL SIF
  participant S as FiscalQueueMetricsRepository
  participant AL as AeatQueueOperationalAlerts (#924)
  O->>UI: Obrir panell (actualment 503)
  Note over UI,B: La resta només s'executa després de cutover autoritzat
  opt Ruta protegida activa en un entorn verificat
    UI->>B: POST /ajax/sif/sifAeat.php + sessió
    B->>API: POST HMAC, actor i rols READ
    API->>PRE: check(config) (requisits locals)
    API->>DB: MigrationRunner.inspect() (read-only)
    API->>DB: audit() F3 fora d'abast
    alt schema i F3 vàlids
      API->>S: snapshot(PDO) (SELECT)
      S->>DB: counts, due, stale_locks
      S-->>API: mètriques
      API->>AL: evaluate(metrics, llindars)
      AL-->>API: alertes incloent AEAT_REVIEW_REQUIRED
    end
    API-->>B: ready = prerequisits && queueReady
    B-->>UI: checks, required_checks, queue_alerts
  end
```

**Contracte:** `queue_operationally_ready=false` si l'esquema, l'abast fiscal o l'avaluació de cua no permeten donar diagnòstic verd. Un `REVIEW>0` provoca `AEAT_REVIEW_REQUIRED` **fins i tot amb `due=0`**. L'API no pot crear ni reprendre enviaments. El CLI `sif/scripts/preflight-aeat-worker.php` utilitza la mateixa política de #924 però manté la seva sortida `ready_to_send`; el worker de remissió continua amb control independent.

## 3. Seqüència B — remissió, error i recuperació (main)

```mermaid
sequenceDiagram
  actor C as Cron / operador CLI
  participant RUN as run-aeat-worker.php
  participant SW as SerialWorker
  participant Q as FiscalQueueRepository
  participant PROC as FiscalQueueProcessor
  participant A as AeatSubmissionAttemptRepository
  participant T as SoapTransport
  participant AEAT as AEAT
  participant DB as MySQL / custòdia privada
  C->>RUN: --send-test / --send-production
  RUN->>RUN: mode, endpoint, release gate i preflight
  RUN->>DB: inspect(schema), audit(F3)
  alt gate bloquejat
    RUN-->>C: FAIL CLOSED (cap SOAP)
  else prerequisits complets
    RUN->>SW: runOnce(recoverStale?)
    SW->>DB: GET_LOCK global per BD
    opt recoverStale
      SW->>Q: PROCESSING caducat -> REVIEW
    end
    SW->>Q: claimNext() primer no SENT, FOR UPDATE
    alt capçal REVIEW / PROCESSING / DEAD_LETTER
      Q-->>SW: cap job reclamable
      SW-->>C: HEAD_REQUIRES_REVIEW
    else capçal PENDING / RETRY vençut
      SW->>PROC: processNext()
      PROC->>Q: assertImmutablePayload + hash
      PROC->>A: begin() intent persistent abans de xarxa
      PROC->>T: send(payload congelat)
      T->>AEAT: SOAP autenticat + evidència
      alt resultat terminal i commit complet
        AEAT-->>T: ACCEPTED / ACCEPTED_WITH_ERRORS / REJECTED
        PROC->>Q: complete() amb token
        Q->>DB: cua SENT + estat AEAT individual + prova
      else lliurament incert / commit fallit
        PROC->>Q: holdForReview()
        Q->>DB: REVIEW i incidència; mai retry cec
      else error recuperable acreditat
        PROC->>Q: fail() amb backoff o DEAD_LETTER
      end
    end
    SW->>DB: RELEASE_LOCK
  end
```

`SENT` és estat del **transport local** i no significa que AEAT hagi acceptat el registre: cal `factura_registres.ESTAT_AEAT`. Errors d'integritat s'aïllen; una resposta incerta no demostra no-recepció. La reconciliació `AeatReviewReconciliationService` o `AeatEvidenceReconciliationService` només tanca `REVIEW` sobre resposta/evidència correlacionades, amb actor autoritzat i auditoria, sense un segon SOAP.

## 4. Estat de cua vs. resultat remot

```mermaid
stateDiagram-v2
  [*] --> PENDING: registre fiscal congelat
  PENDING --> PROCESSING: claim + token
  RETRY --> PROCESSING: vençut i elegible
  PROCESSING --> SENT: resposta terminal persistent
  PROCESSING --> RETRY: error recuperable acreditat
  PROCESSING --> DEAD_LETTER: intents esgotats o integritat
  PROCESSING --> REVIEW: resultat incert / lock caducat
  REVIEW --> SENT: conciliació terminal acreditada
  REVIEW --> REVIEW: evidència insuficient
  DEAD_LETTER --> DEAD_LETTER: quarantena fins decisió
```

| `fiscal_queue.STATUS` | Estat remot | Interpretació operativa |
| --- | --- | --- |
| `PENDING` | Sense resposta | Pendent d'enviament |
| `PROCESSING` | Pot ser desconegut | No assumir que el SOAP ha fallat |
| `RETRY` | Fallada recuperable acreditada | Només segons política i ordre |
| `REVIEW` | Incert o conciliació pendent | Retenció, no segon enviament |
| `SENT` | `ACCEPTED` | Resultat acceptat segons resposta emmagatzemada |
| `SENT` | `REJECTED` o `ACCEPTED_WITH_ERRORS` | Transport complet; classificar incidència fiscal separadament |
| `DEAD_LETTER` | No resolt | Quarantena, no reactivar automàticament |

## 5. Classes i serveis principals

```mermaid
classDiagram
  class FiscalQueueMetricsRepository {
    +snapshot(PDO, staleLockSeconds) array
  }
  class AeatQueueOperationalAlerts {
    +evaluate(metrics, deadThreshold, dueThreshold) array
  }
  class AeatPreflight {
    +check(config) array
  }
  class SerialWorker {
    +runOnce(recoverStale) array
  }
  class FiscalQueueProcessor {
    +processNext() array
  }
  class FiscalQueueRepository {
    +claimNext(PDO, maxAttempts) array
    +recoverStaleLocks(PDO, before) int
    +complete(PDO, item, status, response, XML)
    +holdForReview(PDO, item, reason)
  }
  class AeatSubmissionAttemptRepository
  class AeatReviewReconciliationService
  class AeatEvidenceReconciliationService
  class AeatOperationsReadRepository
  SerialWorker --> FiscalQueueProcessor
  FiscalQueueProcessor --> FiscalQueueRepository
  FiscalQueueProcessor --> AeatSubmissionAttemptRepository
  AeatOperationsReadRepository --> FiscalQueueMetricsRepository
  AeatReviewReconciliationService --> FiscalQueueRepository
  AeatEvidenceReconciliationService --> AeatSubmissionAttemptRepository
  AeatQueueOperationalAlerts ..> FiscalQueueMetricsRepository : consumes snapshot (CLI/API)
  AeatPreflight ..> SerialWorker : prerequisits CLI
```

La classe d'alertes és de **#924**, no de `main`. El vincle `AeatPreflight ..> SerialWorker` representa un control del script que el construeix, no una invocació directa entre aquestes classes.

## 6. Rutes, dades, permisos i proves

| Superfície | Implementació | Persistència / seguretat | Estat |
| --- | --- | --- | --- |
| `sif/scripts/preflight-aeat-worker.php` | MigrationRunner, tipus F3, mètriques i alertes | SELECT, sense SOAP ni migració | A `main` sense alerta REVIEW; corregit en #924 |
| `sif/scripts/run-aeat-worker.php` | `SerialWorker::runOnce` | locks, claims, intents, transport, evidència | A `main`, no verifica enviament real |
| `sif/public/api/aeat/operations.php` | summary/list/detail/preflight/reconcile/reconcile_evidence | HMAC + READ; RECONCILE addicional, auditoria | A `main`; preflight de cua ampliat en #924 |
| `intranet/sif-registres-aeat.php` i `intranet/ajax/sif/sifAeat.php` | shell i bridge prevists | sessió, CSRF, HMAC, rols | Barrera 503; dependència UC-009 #995 |
| `sif/src/Repository/AeatOperationsReadRepository.php` | lectura de cua/intents/incidències | `fiscal_queue`, `factura_registres`, `aeat_submission_attempt`, `errors_verifactu` | Main; millores separades #922 |

**Proves de codi:** `php sif/tests/run-uc054-queue-alerts-pure.php` (sense BD); `php sif/tests/run-uc054-preflight-contract-no-db.php` (contractes estátics, sense BD); `php sif/tests/run-uc009-tests.php` (MySQL i fixtures **destructius**, només en `sif_test*` autoritzat). Els tests de codi no són comprovació dels rols, certificat, hosting, temps de xarxa ni acceptació AEAT.

**Frontera documental:** la fitxa `documentacio-pendent-validacio/06-fitxes-funcionals/uc-054.md` és una font històrica, i `documentacio-pendent-validacio/07-uml-integrat/uc-054-operar-cua-fiscal-respostes.md` és **SUPERADA PARCIALMENT PER** el codi canònic pel que fa a `PROCESSING -> RETRY` i a la limitació antiga del transport només TEST. No moure, esborrar ni revalidar en bloc els documents històrics. Les decisions fiscals d'UC-005/030/031 i autoritzacions d'entorn romanen independents.


## 7. Addenda de codi: capçal fiscal i alertes de mètriques — 18/10/2026

**Versió del codi de referència:** #924@2a466347044efebca93f0136ea41a44aa976243d; `main@bdc13ab8cb4e44711b4cda63e5d4a1a9d74cb653` **no conté aquests canvis**. Aquest apartat SUPERa les parts anteriors que no mostraven `head` i validaven només `counts.REVIEW/DEAD_LETTER`. No supera les barreres HTTP ni les decisions pendents.

```mermaid
sequenceDiagram
    participant CMD as Preflight CLI / API HMAC-READ
    participant M as FiscalQueueMetricsRepository
    participant DB as fiscal_queue
    participant A as AeatQueueOperationalAlerts
    CMD->>M: snapshot(PDO, staleLockSeconds)
    M->>DB: SELECT comptadors agrupats
    M->>DB: SELECT due i locks obsolets
    M->>DB: SELECT primer STATUS <> SENT ORDER BY ID LIMIT 1
    DB-->>M: ID, STATUS, ATTEMPTS, NEXT_RETRY_AT, LOCKED_AT
    M-->>CMD: counts, due, stale_locks, oldest_actionable_at, head
    CMD->>A: evaluate(metrics, thresholds)
    A->>A: valida 6 estats + counters i head
    alt REVIEW en recompte o al capçal
        A-->>CMD: AEAT_REVIEW_REQUIRED
        CMD-->>CMD: ready false
    else dades incompletes, desconegudes o corruptes
        A--xCMD: InvalidArgumentException
        CMD-->>CMD: fail-closed, sense SOAP
    else sense alertes
        A-->>CMD: []
        Note over CMD: check local; no autoritza send, GO o deploy
    end
```

**Concurrència:** les consultes són de lectura separada, no una instantània MySQL atòmica. Amb `counts.REVIEW=0` i `head.status=REVIEW`, la política ara bloqueja; si la cua canvia després de les dues consultes, només el worker amb `GET_LOCK` i transaccions pot decidir un claim. Un capçal `PROCESSING` no obsolet o `RETRY` no vençut pot ser una espera legítima, i `ready` del preflight no representa una promesa que avui hi hagi un registre enviable.

**Dades visibles:** `queue.head` i `queue_head` només aporten `queue_id, status, attempts, next_retry_at, locked_at`; no s'hi inclou payload, identitat fiscal, XML, request hash ni rutes privades de custòdia. La pantalla `intranet/sif-registres-aeat.php` i el bridge continuen retornant 503; representar aquestes dades visualment és dependència UC-009 de #975/#995.

**Llindar pendent:** `DEAD_LETTER` al capçal amb llindar 1 activa alerta encara que el primer recompte fos zero; si l'operació configura llindar superior a 1, el criteri de readiness davant un únic `DEAD_LETTER` continua pendent de decisió. No canviar-lo en silenci ni usar el preflight com a ordre d'activació o reenviament.


## 8. Complement del diagnòstic operatiu — HOLD AEAT i DEAD_LETTER de capçal

**Implementació candidata, només PR #924** (sense merge de codi a main). Veure [proposta operativa amb estats i exemples](2026-10-18-criteri-operatiu-capcal-i-flow-hold.md). El `FlowControlledTransport` ja inclòs a `main` escriu el sentinel de HOLD abans de SOAP i el `SerialWorker` es nega a enviar quan aquell sentinel persisteix.

```mermaid
flowchart TD
    START["Preflight CLI o API autenticada"] --> METRICS["SELECT counts + due + stale + head"]
    METRICS --> FLOW["SELECT aeat_worker_state.NEXT_SEND_AT"]
    FLOW --> VALID{"Mètriques vàlides?"}
    VALID -- No --> BLOCK["NO READY, error redaccionat"]
    VALID -- Sí --> DL{"Capçal DEAD_LETTER?"}
    DL -- Sí --> T{"Recompte DL arriba al llindar?"}
    T -- Sí --> TH["DEAD_LETTER_THRESHOLD"]
    T -- No --> HEAD["AEAT_DEAD_LETTER_HEAD_BLOCKED"]
    DL -- No --> R{"REVIEW al capçal o recompte?"}
    R -- Sí --> REVIEW["AEAT_REVIEW_REQUIRED"]
    R -- No --> HOLD{"HOLD persistent AEAT?"}
    HOLD -- Sí --> BH["AEAT_FLOW_CONTROL_HOLD"]
    HOLD -- No --> OTHER["Comprovar alertes due/stale i altres prerequisits"]
    TH --> BLOCK
    HEAD --> BLOCK
    REVIEW --> BLOCK
    BH --> BLOCK
    OTHER --> RESULT["Diagnòstic local, mai autorització d'enviament"]
```

El diagrama simplifica la **presentació** d'alertes: a codi, els bloquejos múltiples es poden retornar junts, inclòs `AEAT_FLOW_CONTROL_HOLD` quan també hi ha `REVIEW` o `DEAD_LETTER`. Tots els SELECT són de diagnòstic i poden observar instants diferents. Cap resposta d'aquest circuit crea un nou `aeat_submission_attempt`, modifica `fiscal_queue` o fa una consulta remota AEAT. La vista intranet roman 503 fins a qualificació al front #995 i el JS propietari de visualització és #975.

**Regressions:** PHP exact-blob `13/13 PASS` a la política; runners totals de cua, PDO i source contract codificats però no reexecutats sobre el darrer HEAD; MySQL/HTTP/AEAT no verificats.


## 9. Addenda: comptar locks obsolets sense desajust horari

**Correcció només en #924:** `FiscalQueueMetricsRepository::snapshot()` llegeix `LOCKED_AT` amb el rellotge SQL `DATE_SUB(NOW(), INTERVAL ? SECOND)`. `LOCKED_AT` és enregistrat amb `NOW()` de la mateixa sessió MySQL en el claim; no es calcula el cutoff amb `DateTimeImmutable('now')` del servidor PHP.

```mermaid
sequenceDiagram
    participant C as CLI / API HMAC READ
    participant M as FiscalQueueMetricsRepository
    participant DB as MySQL SIF
    C->>M: snapshot(PDO, staleLockSeconds=900)
    M->>DB: SELECT ... LOCKED_AT < DATE_SUB(NOW(), INTERVAL ? SECOND)
    Note over DB: bind = [900]; mateix rellotge SQL que escriu LOCKED_AT
    DB-->>M: stale_locks
    M-->>C: mètriques i capçal read-only
    Note over C: diagnòstic, NO recuperar locks ni enviar SOAP
```

**Pendent de l'altre front:** `FiscalQueueProcessor::recoverStaleLocks()` encara usa el llindar temporal de PHP; pot divergir de les mètriques quan els fusos no són equivalents. Veure [incidència i proposta de prova UC-077](https://github.com/orgmeriemprismacat-del/verifactu/pull/922#issuecomment-6252773379). Preservar `REVIEW`, fencing i ledger, sense canviar-los dins d'UC-054.

**Prova real:** runner PDO read-only PHP 8.4.24 **6/6 PASS**, blobs Git exactes. **NO EXECUTAT:** test MySQL de boundary 901/899 segons, concurrència, recuperació i AEAT. [Evidència](../../05-proves-i-evidencies/UC-054/2026-10-18-stale-lock-mysql-clock-offline.json).

## 10. Addenda 20/10/2026 — Gate de capçal per pressupost d'intents

**SUPERADA PER aquesta addenda** l'absència del control `ATTEMPTS >= maxAttempts` en el preflight anterior. Implementat **només a #1147**, no a `main`. El mateix valor de `$config['aeat']['max_attempts']` arriba al worker serial i al preflight CLI/API.

```mermaid
flowchart TD
  P["Preflight CLI o API HMAC/READ"] --> M["FiscalQueueMetricsRepository: SELECT counts, due, head, HOLD"]
  M --> VALID{"Mètriques i maxAttempts vàlids?"}
  VALID -- No --> FAIL["Fail closed, sense dades sensibles"]
  VALID -- Sí --> H{"Capçal PENDING o RETRY?"}
  H -- Sí --> MAX{"head.attempts >= maxAttempts?"}
  MAX -- Sí --> ALERT["AEAT_HEAD_ATTEMPTS_EXHAUSTED"]
  ALERT --> NOTREADY["queue_operationally_ready=false, ready=false"]
  MAX -- No --> REST["Altres alertes REVIEW / DEAD_LETTER / HOLD / DUE / STALE"]
  H -- No --> REST
  REST --> RESULT["Diagnòstic, mai ordre de SOAP"]
  NOTREADY --> RESULT
```

**Contrast amb la màquina real:** `SerialWorker::runOnce()` converteix el capçal esgotat a `DEAD_LETTER` amb incidència i sense enviar SOAP. La comprovació de preflight és només SELECT i pot veure una fotografia canviant; el claim amb `GET_LOCK` i `FOR UPDATE` continua essent l'autoritat de transport. `PROCESSING` no pren l'alerta d'esgotament (és un altre circuit de lock); `REVIEW` no es reintenta. El JS de #1147 ja representa llista genèrica de `queue_alerts`, però pàgina i bridge continuen amb HTTP 503.

La proposta `PROP-UC054-QUEUE-HEAD-2026-10-18-01` per DEAD_LETTER fora de capçal continua sense ratificació. Veure [regla, proves i evidència](2026-10-20-correccio-pressupost-intents.md).


## 11. Gate d'operació: valors crus del worker AEAT (20/10/2026)

Aquest diagrama **afegeix** una comprovació obligatòria al `AeatPreflight` de la candidata #1147. No altera els diagrames històrics de claim, transport i conciliació.

```mermaid
sequenceDiagram
    actor O as Cron / procés autoritzat
    participant S as run-aeat-worker.php
    participant C as config/sif.php
    participant P as AeatPreflight
    participant L as AeatQueueOperationalAlerts
    participant T as SoapTransport
    O->>S: CLI --send-test / --send-production
    S->>C: llegir configuració (amb fallback legacy)
    S->>P: check(aeat)
    P->>L: configuredWorkerLimitsValid(aeat) + getenv cru
    alt 0 explícit, buit, decimal, desbordament o retards invertits
        L-->>P: false
        P-->>S: ready=false i aeat_worker_limits_valid=false
        S-->>O: bloqueig sense credencials ni SOAP
    else límits coherents
        L-->>P: true
        P-->>S: altres checks i gates pendents
        Note over S,T: Només després de tots els checks i gates
        S->>T: construir transport (no autoritzat per aquest diagrama)
    end
```

Els valors per defecte són 3 intents, 60 segons de retry base i 3600 segons de retry màxim. Cap resultat d'aquest nou check és un permís de reenviar un resultat `UNCERTAIN`, saltar `REVIEW` o reobrir un `DEAD_LETTER`. Els tests de runtime executats es documenten a [l'evidència offline](../../05-proves-i-evidencies/UC-054/2026-10-20-worker-config-guard-offline.json). `AeatPreflightTest` complet, HTTP, BD i AEAT **NO EXECUTATS**.

## 12. SUPERADA PER — parseig canònic de la configuració de reintents

La seqüència de l'apartat 11 que crida `AeatQueueOperationalAlerts::configuredWorkerLimitsValid` és **històrica i SUPERADA PER** el parseig fail-closed implementat a `sif/config/sif.php` dins de #1147. La comprovació estricta ara ocorre quan l'entrypoint construeix el `$config`, abans d'invocar `AeatPreflight` i abans de construir `SoapTransport`. En cas de `0` explícit, buit, decimal, negatiu, overflow o backoff invertit, el carregador llença `InvalidArgumentException` sense enviar SOAP ni obrir BD. La resta del diagrama original de cua/REVIEW/HOLD continua vàlid. [Document canònic](2026-10-20-validacio-configuracio-reintents.md).

## 13. Correcció de test, no del worker — 20/10/2026

A `FiscalQueueMetricsRepositoryTest::testStaleLocksUseDatabaseClockAcrossPhpTimezone` s'ha substituït el text literal `\\n` dins d'un comentari per salts reals, recuperant `$previousTimezone = date_default_timezone_get()` com a codi executable abans de canviar a `Pacific/Honolulu`. `finally` conserva la restauració. Un contracte PHP sense BD verifica el text fora de comentaris. **El test MySQL continua NO EXECUTAT**; no atribuir cap prova al host ni a AEAT. El defecte del rellotge de recuperació del worker real està separat a UC-077.

## 14. Validació de la instantània llegida de MySQL — 20/10/2026

A la candidata #1147, `FiscalQueueMetricsRepository::snapshot` valida el contracte de valors PDO abans de retornar comptadors i capçal, i no converteix silenciosament `'bad'` a `0`. És una protecció de **diagnòstic** sense DML: `SELECT counters/due/stale/head/HOLD` → validació enter decimal no negatiu/status/head → `AeatQueueOperationalAlerts` → `ready=false` si hi ha alerta o error. Les lectures continuen sense transacció atòmica, i `SerialWorker` continua sent l'únic executor fiscal. [Proves offline i límits](2026-10-20-metrics-fail-closed.md). **No s'han executat tests MySQL reals**.


## 15. Diagnòstic fail-closed de dates MySQL — 20/10/2026

Després de les lectures **SELECT** de `fiscal_queue` i `aeat_worker_state`, el repositori de mètriques comprova el format i calendari dels `DATETIME` de `head.next_retry_at`, `head.locked_at`, `oldest_actionable_at` i `NEXT_SEND_AT`. Data impossible → excepció → preflight no preparat; absència de fila de control de flux o NULL → no HOLD inicial; `9999-12-31 23:59:59` → HOLD durable (sense autoalliberament). No es fa DML, rescat de jobs ni SOAP. El treball UC-077 de recuperació real no queda cobert. [Dossier](2026-10-20-datetime-diagnostics.md).

## Implementació del rellotge compartit · 26/10/2026 · candidata #1297

**SUPERADA PER aquest recorregut en candidata** la dependència de codi pendent de cutoff PHP. Font propietària #922@`f346895b588499f97cc74f8ed74d84512c102a6e`, portada selectivament a #1297; main continua separat. [Detall de codi, prova i límits](2026-10-26-implementacio-recuperacio-i-retry.md).

```mermaid
sequenceDiagram
    participant W as SerialWorker
    participant P as FiscalQueueProcessor
    participant DB as MySQL sessió fiscal
    W->>P: recoverStaleLocks(900)
    P->>DB: BEGIN + SELECT DATE_SUB(NOW(), INTERVAL 900 SECOND)
    DB-->>P: cutoff únic
    P->>DB: SELECT PROCESSING anterior a cutoff FOR UPDATE
    P->>DB: STARTED → UNCERTAIN quan correspon
    P->>DB: PROCESSING → REVIEW amb el mateix cutoff
    P->>DB: journal OPEN d'incidència + COMMIT
    Note over W,DB: Cap autoreenviament d'un resultat incert
    W->>P: processNext()
    Note over P,DB: Claim, integritat i transport segons el recorregut anterior
    alt Error tècnic reintentable
        P->>DB: BEGIN + SELECT DATE_ADD(NOW(), INTERVAL delay SECOND)
        DB-->>P: deadline en zona de sessió
        P->>DB: UPDATE RETRY amb el mateix deadline + COMMIT
    else Pressupost esgotat
        P->>DB: DEAD_LETTER + journal atòmic, sense nou deadline
    else Resultat remot incert
        P->>DB: REVIEW / UNCERTAIN, sense segon SOAP
    end
```

Fallada de consulta/resultat de rellotge → rollback abans d'accedir a la cua de recuperació o actualitzar RETRY. Backoff enter saturat al màxim, sense augmentar intents. PDO offline PASS; SQL/MySQL/concurrència/HTTP/AEAT NO EXECUTATS i ajornats. Les dues entrades Intranet 503 i PROD OFF continuen.
