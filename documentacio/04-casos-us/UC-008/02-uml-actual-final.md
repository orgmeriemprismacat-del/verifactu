# UC-008 · UML contrastats per pàgina, apartat i acció

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-008.** Existeixen lifecycle, API i panell; conservar els resultats històrics de proves amb el seu SHA. Tancar una incidència no corregeix automàticament la factura, la cua o el cobrament que l'originen.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Fonts DESENVOLUPAT/main:** `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`. Els diagrames «ACTUAL» **representen el codi que existeix al repositori**, no la producció desplegada, que segueix **NO VERIFICADA**. Els diagrames «FINAL» incorporen, com a objectiu *pendent d'integració i validació*, el delta de #236. Les classes/relacions reals es traçen a [01-tracabilitat](01-tracabilitat.md).

## 1. Casos d'ús: actors i subfuncions

```mermaid
flowchart LR
  Operador[Operador lectura] --> Resum[Consultar resum]
  Operador --> Llista[Llistar i filtrar incidències]
  Operador --> Detall[Consultar detall i timeline]
  Gestor[Gestor autoritzat] --> Assign[Assignar responsable]
  Gestor --> Evidence[Afegir evidència]
  Gestor --> Close[Resoldre o descartar]
  Gestor --> Reopen[Reobrir expedient]
  Integracio[API interna signada] --> Open[Obrir o reutilitzar incidència]
  Integracio --> Resum
  Workers[Workers Redsys i AEAT] --> Open
  Intranet[Usuari intranet autenticat] --> Resum
  Intranet --> Launch[Obrir panell SIF amb token]
  Launch --> Llista
```

## 2. Classes DESENVOLUPAT/main (codi contrastat)

```mermaid
classDiagram
  class IncidentLifecycleService {
    +list(actor,filters,limit)
    +summary(actor)
    +view(actor,incidentId)
    +open(actor,payload)
    +assign(actor,incidentId,payload)
    +addEvidence(actor,incidentId,payload)
    +resolve(actor,incidentId,payload)
    +dismiss(actor,incidentId,payload)
    +reopen(actor,incidentId,payload)
    -close(actor,incidentId,payload,target,action)
  }
  class IncidentRepository {
    +open(db,uuidFactura,type,message)
    +openDetailed(db,payload)
    +findById(db,id,lock)
    +list(db,filters,limit)
    +summary(db)
    +updateLifecycle(...)
    +resolveAeatQueueReview(...)
  }
  class IncidentActionRepository {
    +append(db,action)
    +listForIncident(db,id)
  }
  class TransactionRunner
  class InternalApiAuthenticator {
    +authenticate(...)
  }
  class IncidentPanelSession {
    +start()
    +actor()
    +assertCsrf(token)
  }
  class PanelLaunchAuthenticator
  class SifInternalIncidentClient {
    +request(actorId,roles,payload)
  }
  class SifPanelLaunchToken {
    +create(actorId,roles)
  }
  class PayloadIdempotencyValidator {
    +calculateHash(payload)
    +assertMatches(payload,hash)
  }
  class errors_verifactu
  class sif_incident_action
  IncidentLifecycleService --> TransactionRunner
  IncidentLifecycleService --> IncidentRepository
  IncidentLifecycleService --> IncidentActionRepository
  IncidentActionRepository --> PayloadIdempotencyValidator
  IncidentRepository --> errors_verifactu
  IncidentActionRepository --> sif_incident_action
  sif_incident_action --> errors_verifactu : INCIDENT_ID
  SifInternalIncidentClient ..> InternalApiAuthenticator : POST signed
  SifPanelLaunchToken ..> PanelLaunchAuthenticator : POST launch
  IncidentPanelSession ..> IncidentLifecycleService : panel actions
```

**Fonts:** `IncidentLifecycleService.php` l. 10–477, `IncidentRepository.php` l. 9–382, `IncidentActionRepository.php` l. 9–209; `sif/public/api/incidents/manage.php` i `sif/public/sif/incidencies/actions.php`. La relació entre els tokens de client/servidor es representa conceptualment, **no** com una crida directa entre les dues classes PHP.

## 3. Classes FINAL (delta pendent de #236)

```mermaid
classDiagram
  class IncidentLifecycleService {
    +open(actor,payload)
    -publicIncident(row)
    -publicAction(row)
  }
  class IncidentRepository {
    +openDetailedWithJournal(db,payload,actor)
    +aeatQueueReviewIncidentsForUpdate(db,uuidFactura,queueId)
  }
  class IncidentActionRepository {
    +append(db,action)
  }
  class SifInternalIncidentClient {
    -assertSecureUrl(url)
    +request(actorId,roles,payload)
  }
  class SifPanelLaunchToken {
    +create(actorId,roles)
    -validateEnvironmentHost()
  }
  class IncidentPanelSession
  IncidentLifecycleService --> IncidentRepository : obrir i registrar atomicament
  IncidentRepository --> IncidentActionRepository : journal en transaccio
  SifInternalIncidentClient ..> IncidentLifecycleService : endpoint HMAC
  SifPanelLaunchToken ..> IncidentPanelSession : autenticacio launch
```

**Atenció:** `validateEnvironmentHost()` és una **etiqueta de responsabilitat proposada** en el diagrama FINAL; la implementació #236 valida entorn dins del constructor de `SifPanelLaunchToken` (l. 16–78), **no conté aquest mètode com a tal**. No declarar aquest UML com a imatge exacta de codi executat. La resta del delta `openDetailedWithJournal` i `aeatQueueReviewIncidentsForUpdate` existeix al codi candidat #236, però no a `main`.

## 4. Seqüència ACTUAL · P-INC-04 intranet resum read-only

```mermaid
sequenceDiagram
  actor U as Usuari intranet
  participant Page as sif-verifactu.php
  participant JS as js/sif-verifactu.js
  participant Ajax as ajax/sif/sifIncidents.php
  participant Client as SifInternalIncidentClient
  participant API as api/incidents/manage.php
  participant Service as IncidentLifecycleService
  participant DB as errors_verifactu
  U->>Page: Accedir amb sessió
  Page->>JS: Bootstrap i CSRF sessió
  JS->>Ajax: POST summary/list + csrf_token
  Ajax->>Ajax: Validar sessió, CSRF i allow-list
  Ajax->>Client: request(actor,roles,payload)
  Client->>API: POST signat HMAC i request-id
  API->>API: authenticate + anti-replay
  API->>Service: summary()/list() + actor
  Service->>DB: SELECT filtrat
  DB-->>Service: Files
  Service-->>API: JSON read-only
  API-->>Ajax: JSON resposta
  Ajax-->>JS: Resultat i estats
  JS-->>U: Resum i llista recent
```

**Diferència FINAL per P-INC-04:** les rutes JS i assets han de ser same-origin i el client ha de fallar tancat si l'entorn/host de `pay-...` no correspon a `SIF_ENV`; **main encara usa URL de producció al JS**. No hi ha cap mutació d'incidència autoritzada des d'aquest endpoint.

## 5. Seqüència ACTUAL · Launch intranet → panell oficial

```mermaid
sequenceDiagram
  actor U as Usuari intranet
  participant JS as sif-verifactu.js
  participant Launch as ajax/sif/sifPanelLaunch.php
  participant Token as SifPanelLaunchToken
  participant Index as sif/incidencies/index.php
  participant Auth as PanelLaunchAuthenticator
  participant Session as IncidentPanelSession
  U->>JS: Click Obrir incidències SIF
  JS->>Launch: POST panel=incidents + csrf_token
  Launch->>Launch: Sessió + CSRF + rols
  Launch->>Token: create(actor,roles)
  Token-->>JS: URL + POST fields signats
  JS->>Index: Formulari POST launch
  Index->>Auth: Validar launch i anti-replay
  Auth-->>Index: Actor i rols
  Index->>Session: Iniciar sessió de panell
  Index-->>U: Panell SIF
```

**FINAL:** `preproduction → pay-pre`, `production → pay`, sense URL host extern arbitrari, secrets forts, path signat exacte, no fallback a PROD, comprovacions preflight i read-only reals. #236 candidat; desplegament no verificat.

## 6. Seqüència ACTUAL · P-INC-01/02 resum, llista, detall i timeline

```mermaid
sequenceDiagram
  actor U as Operador SIF
  participant UI as inciden./index.php + app.js
  participant Actions as inciden./actions.php
  participant Sess as IncidentPanelSession
  participant Service as IncidentLifecycleService
  participant Inc as IncidentRepository
  participant Journal as IncidentActionRepository
  U->>UI: Filtrar i actualitzar
  UI->>Actions: POST summary/list + X-CSRF-Token
  Actions->>Sess: actor() + assertCsrf()
  Actions->>Service: summary()/list()
  Service->>Inc: SELECT
  Inc-->>UI: JSON de files
  U->>UI: Obrir detall
  UI->>Actions: POST view incident_id
  Actions->>Service: view(actor,id)
  Service->>Inc: findById()
  Service->>Journal: listForIncident()
  Journal-->>UI: Timeline + historial
```

**Revisió pendent:** la #236 incorpora `publicIncident()` i `publicAction()` per delimitar camps retornats i el binding de l'host d'intranet per als enllaços de reparació. S'ha de revalidar que els camps que consumeix `app.js` segueixin presents.

## 7. Seqüència ACTUAL · P-INC-03A/B/C/D mutacions

```mermaid
sequenceDiagram
  actor G as Gestor
  participant UI as index.php/app.js
  participant Action as actions.php
  participant Session as IncidentPanelSession
  participant Service as IncidentLifecycleService
  participant DB as PDO/TransactionRunner
  participant Repo as IncidentRepository
  participant History as IncidentActionRepository
  G->>UI: ASSIGN / EVIDENCE / RESOLVE / DISMISS / REOPEN
  UI->>Action: POST action, incident_id, reason, idempotency_key, correlation, payload
  Action->>Session: Validar sessió i CSRF
  Action->>Service: Mètode de lifecycle
  Service->>Service: assertManage() i validar camps
  Service->>DB: Transacció
  Service->>Repo: findById FOR UPDATE
  Service->>History: append() + hash payload
  alt Clau idempotent reutilitzada amb mateix payload
    History-->>Service: reused = true
  else Acció nova i transició permesa
    Service->>Repo: updateLifecycle()
    Service->>DB: COMMIT
  else Invariant o payload incorrectes
    Service->>DB: ROLLBACK
  end
  Service-->>Action: Resultat o excepció
  Action-->>UI: JSON
  UI-->>G: Feedback i refrescar detall
```

**Límits:** `RESOLVE` requereix motiu, notes i criteris de tancament, i evidència; `REOPEN` només des de `RESOLVED/DISMISSED`. En codi `main`, el `TransactionRunner` controla la transacció; el retry especial del `OPEN` i el journal atòmic dins del repositori són candidats de #236.

## 8. Diagrames d'activitats ACTUAL per apartat

### P-INC-01/02 · llista i detall

```mermaid
flowchart TD
  A[Entrar al panell amb sessió] --> B[Validar actor i CSRF]
  B --> C{Rol lectura?}
  C -- No --> X[Denegar]
  C -- Si --> D[summary + list amb filtres]
  D --> E[Renderitzar files]
  E --> F{Seleccionar incidència?}
  F -- Si --> G[view + journal]
  G --> H[Mostrar camps, timeline i enllaços]
  F -- No --> I[Fi de consulta]
```

### P-INC-03A/B/C/D · operacions de gestor

```mermaid
flowchart TD
  A[Formulari de mutació] --> B[POST JSON + sessió i CSRF]
  B --> C{Rol gestor?}
  C -- No --> Z[Denegar]
  C -- Si --> D[Validar clau, correlació, motiu i dades]
  D --> E[SELECT FOR UPDATE]
  E --> F{Acció idempotent existent?}
  F -- Si mateix payload --> R[Reutilitzar resultat]
  F -- Si altre payload --> K[Conflicte + rollback]
  F -- No --> G{Transició permesa i evidència suficient?}
  G -- No --> K
  G -- Si --> H[Append journal + updateLifecycle]
  H --> I[Commit]
  I --> J[Resultat al panell]
  R --> J
```

### P-INC-04 · intranet + launch

```mermaid
flowchart TD
  A[Accedir a sif-verifactu.php] --> B[Auth intranet + CSRF]
  B --> C[POST summary/list a AJAX same-origin - FINAL]
  C --> D[Client HMAC cap a host entorn - FINAL]
  D --> E{Host/path/rol/sig vàlids?}
  E -- No --> F[Fallada tancada]
  E -- Si --> G[Resum read-only]
  G --> H{Obrir panell?}
  H -- Si --> I[Launch signat i anti-replay]
  I --> J[Panell SIF host correcte]
```

**Observació:** els nodes amb `FINAL` de l'últim diagrama són objectiu sobre #236; a `main` les URLs AJAX són absolutes cap a producció. Aquesta anotació evita atribuir same-origin a codi actual.

## 9. Diagrama d'estats · contracte compartit amb UC-081

```mermaid
stateDiagram-v2
  [*] --> OPEN: OPEN
  OPEN --> IN_PROGRESS: ASSIGN
  IN_PROGRESS --> IN_PROGRESS: ADD_EVIDENCE / ASSIGN
  OPEN --> OPEN: ADD_EVIDENCE
  OPEN --> RESOLVED: RESOLVE amb requisits
  IN_PROGRESS --> RESOLVED: RESOLVE amb requisits
  OPEN --> DISMISSED: DISMISS justificat
  IN_PROGRESS --> DISMISSED: DISMISS justificat
  RESOLVED --> OPEN: REOPEN
  DISMISSED --> OPEN: REOPEN
```

El diagrama il·lustra les transicions funcionals; el codi decideix cada cas sota lock i amb claus idempotents. No introdueix transicions de reparació de factura o de pagament.

## 10. Integracions i dades

```mermaid
flowchart LR
  Browser[Intranet / AJAX read-only] -->|HMAC POST| Api[API incidents/manage.php]
  Panel[Panell SIF / CSRF] -->|POST| Actions[actions.php]
  Api --> Service[IncidentLifecycleService]
  Actions --> Service
  Redsys[Worker Redsys] --> Repo[IncidentRepository]
  AEAT[Worker / reconciliació AEAT] --> Repo
  Service --> Repo
  Service --> Journal[IncidentActionRepository]
  Repo --> Header[(errors_verifactu)]
  Journal --> Events[(sif_incident_action)]
  Events --> Header
  Service -. NO mutar factura directament .-> Fiscal[(Factures / pagaments / AEAT)]
```

**Verificació a fer abans de lliurament:** revisar un cop integrada l'extracció selectiva de #236, regenerar SHA/línies, provar cada transició, validar els UML amb el codi final i arxivar evidències. Els diagrames no fan funció de prova de runtime.
