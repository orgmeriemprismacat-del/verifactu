# UC-010 · Diagrames de seqüència ACTUAL / FINAL

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-010.** El servei de versions i les rutes del panell existeixen. Registrar runtime, adjuntar declaració, comprovar evidències i activar són passos diferents; una activació en BD no prova el codi servit al hosting.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

> **Annex històric portat des de la PR #320 (11/10/2026).** El contingut descriu el seu tall d'auditoria, UML i disseny candidat: les migracions, triggers, serveis i gates de la #320 **no s'han integrat** per aquest port. No és prova que l'estat FINAL estigui desplegat ni autorització de producció.


> **Procedència auditada · 2026-10-09:** text reconciliat des de PR #212 (head `f0557e789adb3468103e8e7a9a3e2ebfea4b1f31`) sobre `main` de 2026-10-09. Els passatges **FINAL** descriuen també canvis encara en revisió, no desplegats. **ACTUAL** quan es fa servir com a baseline històric no significa producció observada. Hardening UC-010 i E2E d'entorn **PENDENTS DE VALIDACIÓ**. No autoritza producció.


## 1. ACTUAL — abans del circuit executable

No existia una seqüència executable UC-010. El màxim acreditable era persistència parcial i un procés de deploy extern sense un servei que relacionés bytes/config/esquema/declaració amb l'estat actiu.

```mermaid
sequenceDiagram
autonumber
actor T as Responsable tècnica
participant Git as Repositori Git
participant Env as Servidor
participant DB as sif_version / sif_declaration

T->>Git: Preparar canvi
T->>Env: Desplegament fora d'UC-010
Note over Env,DB: no gate executable de bytes/config/esquema
opt Registre manual/futur
  T->>DB: metadades de versió
end
Note over DB: STATUS no garanteix exclusivitat ni runtime real
```

## 2. FINAL A — launch HMAC des de la intranet

```mermaid
sequenceDiagram
autonumber
actor U as Usuari intranet
participant IJ as intranet/js/sif-verifactu.js
participant LA as ajax/sif/sifPanelLaunch.php
participant LT as SifPanelLaunchToken
participant VP as /sif/versions/index.php
participant PA as PanelLaunchAuthenticator
participant RR as InternalApiRequestRepository
participant VS as VersionPanelSession

U->>IJ: Configuració i versions
IJ->>LA: POST panel=versions + CSRF
LA->>LA: sessió intranet + target allowlist
LA->>LT: create(actorId,roles)
LT->>LT: validar HTTPS + host + path
LT-->>LA: URL + fields HMAC + request UUIDv4
LA-->>IJ: launch
IJ->>VP: POST autoform signat
VP->>PA: authenticate(fields,/sif/versions/)
PA->>RR: claim(request_id)
alt replay/signatura/path invàlid
  RR-->>VP: 401/409
else vàlid
  PA-->>VP: actor
  VP->>VS: establish(actor)
  VP-->>U: 303 GET /sif/versions/
end
```

## 3. FINAL B — consultar runtime, llistat i detall

```mermaid
sequenceDiagram
autonumber
actor U as Auditor/Responsable
participant JS as versions/app.js
participant API as actions.php
participant S as SifVersionService
participant I as RuntimeVersionInspector
participant V as SifVersionRepository
participant D as SifDeclarationRepository
participant A as SifVersionActivationRepository

U->>JS: obrir/refrescar
JS->>API: runtime + CSRF
API->>S: runtime(actor)
S->>I: inspect(DB,config)
I-->>S: runtime observat
S-->>JS: runtime mínim

JS->>API: list
API->>S: list(actor)
S->>V: list + state
S-->>JS: versions

U->>JS: veure UUID
JS->>API: view
API->>S: view(actor,uuid)
S->>V: find version
S->>D: latest APPROVED
S->>A: activation journal
S-->>JS: detall projectat
```

## 4. FINAL C — registrar candidata des del runtime observat

```mermaid
sequenceDiagram
autonumber
actor U as Responsable tècnica
participant JS as versions/app.js
participant API as actions.php
participant S as SifVersionService
participant I as RuntimeVersionInspector
participant M as ReleaseManifestVerifier
participant CF as RuntimeConfigFingerprint
participant MR as MigrationRunner
participant VR as SifVersionRepository
participant AU as Audit repositories
participant DB as MySQL SIF

U->>JS: VERSION_CODE
JS->>API: register_current + ids + CSRF
API->>S: registerCurrentRuntime(actor,input)
S->>VR: fast replay per idempotency key
alt replay equivalent
  VR-->>S: candidata existent
  S-->>JS: reused=true
else key nova
  S->>I: inspect(DB,config)
  I->>M: verificar manifest vs bytes
  I->>CF: fingerprint config
  I->>MR: ledger + schema + guards UC-010
  I-->>S: git/artifact/config/db
  alt runtime incomplet
    S-->>API: 503
  else runtime complet
    S->>DB: BEGIN
    S->>VR: registerCandidate(observed values)
    VR->>DB: INSERT DRAFT
    S->>AU: audit + operational event
    S->>DB: COMMIT
    S-->>JS: candidata
  end
end
```

## 5. FINAL D — vincular declaració física

```mermaid
sequenceDiagram
autonumber
actor U as Responsable autoritzada
participant JS as versions/app.js
participant API as actions.php
participant S as SifVersionService
participant FS as SIF_DECLARATION_ROOT
participant DR as SifDeclarationRepository
participant DB as MySQL SIF

U->>JS: declaration_version + storage_key
JS->>API: attach_declaration + ids
API->>S: attachDeclaration(actor,uuid,input)
S->>DR: fast replay per key
S->>DB: comprovar candidata DRAFT
S->>FS: realpath sota root privat fora release
alt traversal/absent/no DRAFT
  S-->>API: 404/409/422
else document vàlid
  S->>FS: SHA-256(bytes)
  S->>DB: BEGIN
  S->>DB: lock candidata
  S->>DR: appendApproved(...)
  DR->>DB: INSERT APPROVED idempotent
  S->>DB: audit + operational_event
  S->>DB: COMMIT
  S-->>JS: declaració
end
```

## 6. FINAL E — preflight i activació serialitzada

```mermaid
sequenceDiagram
autonumber
actor U as Responsable tècnica
participant S as SifVersionService
participant I as RuntimeVersionInspector
participant DR as SifDeclarationRepository
participant BR as BackupRestoreEvidenceRepository
participant VR as SifVersionRepository
participant AR as SifVersionActivationRepository
participant DB as MySQL SIF
participant Env as Runtime físic

U->>S: activate(uuid, backup?, ids)
S->>I: inspect
I->>Env: bytes/config/schema
S->>DR: latest APPROVED
S->>Env: recalcular hash declaració
opt backup obligatori
  S->>BR: find + isAcceptable
end
S->>VR: state + ACTIVE rows
alt qualsevol check falla
  S-->>U: 409 NO-GO
else preflight GO
  S->>DB: BEGIN
  S->>VR: lockState() FOR UPDATE
  S->>AR: replay autoritatiu sota lock
  alt replay equivalent
    AR-->>S: activation existent
    S-->>U: reused=true
  else nova activació
    S->>VR: lock candidata + ACTIVE rows
    alt pointer incoherent / >1 ACTIVE / candidata no DRAFT
      S-->>DB: ROLLBACK
      S-->>U: 409
    else coherent
      S->>I: re-preflight sota lock
      S->>VR: SUPERSEDED old + ACTIVE candidate + singleton
      S->>AR: append immutable activation + runtime snapshot
      S->>DB: audit + operational_event
      S->>DB: COMMIT
      S-->>U: ACTIVATED
    end
  end
end
```

## 7. FINAL F — replay idempotent

```mermaid
sequenceDiagram
autonumber
actor C as Client/panell
participant S as SifVersionService
participant R as Repository
participant IV as PayloadIdempotencyValidator

C->>S: mutation(key K,payload P)
S->>R: find K
alt K existeix
  R->>IV: assertMatches(P,storedHash)
  alt mateix payload semàntic
    S-->>C: reused=true
  else payload diferent
    S-->>C: 409
  end
else K no existeix
  S->>R: persist + canonical payload hash
  S-->>C: resultat nou
end
```

## 8. FINAL G — construir manifest fail-closed

```mermaid
sequenceDiagram
autonumber
actor O as Operador/deploy
participant CLI as build-release-manifest.php
participant B as ReleaseManifestBuilder
participant V as ReleaseManifestVerifier
participant FS as Filesystem

O->>CLI: executar després del deploy
CLI->>B: build(sifRoot,destination,gitRevision)
B->>V: governedRoots()
B->>FS: recórrer roots
alt destination dins release
  B-->>CLI: error
else symlink detectat
  B-->>CLI: error
else git revision invàlida
  B-->>CLI: error
else bytes normals
  B->>FS: SHA-256 per fitxer
  B->>FS: write manifest amb git_revision + artifact_hash
  B->>FS: rename atomic
  B-->>CLI: git_revision + artifact_hash + file_count
end
```

## 9. FINAL H — verificar evidència postactivació

```mermaid
sequenceDiagram
autonumber
actor O as Auditor/Operador
participant CLI as verify-version-governance-evidence.php
participant EV as SifVersionEvidenceVerifier
participant I as RuntimeVersionInspector
participant DB as MySQL SIF
participant FS as Storage privat

O->>CLI: UUID_VERSION
CLI->>EV: verify(DB,uuid)
EV->>DB: version + singleton + activation
EV->>DB: declaration + backup + audit + operational
EV->>FS: hash document físic
EV->>I: runtime actual
EV->>EV: comparar version/runtime/journal/snapshots
EV-->>CLI: checks + failed[] + production_authorized=false
```

## 10. FINAL I — frontera de desplegament

```mermaid
sequenceDiagram
autonumber
actor O as Operador/deploy
participant Deploy as Mecanisme extern
participant Env as Runtime SIF
participant Build as ReleaseManifestBuilder
participant UC10 as UC-010

O->>Deploy: publicar release
Deploy->>Env: bytes + config + migracions
O->>Build: generar manifest amb SIF_RUNTIME_GIT_REVISION
Build-->>O: git_revision + artifact_hash
O->>UC10: registrar candidata observada
UC10->>Env: verificar runtime
Note over Deploy,UC10: UC-010 no fa FTP, checkout, rsync, restart ni rollback
```

La SHA continua sent declarada pel procés de build/deploy, però queda congelada al manifest. `RuntimeVersionInspector` exigeix `SIF_RUNTIME_GIT_REVISION = manifest.git_revision`; `ARTIFACT_HASH` continua acreditant els bytes físics.


## 11. FINAL J — dues activacions concurrents reals

```mermaid
sequenceDiagram
autonumber
participant A as Worker A / Connexió MySQL A
participant B as Worker B / Connexió MySQL B
participant SA as SifVersionService A
participant SB as SifVersionService B
participant DB as MySQL

A->>SA: activate(candidate A)
B->>SB: activate(candidate B)
SA->>DB: preflight
SB->>DB: preflight
SA->>DB: BEGIN + SELECT state FOR UPDATE
SB->>DB: BEGIN + SELECT state FOR UPDATE
Note over SA,SB: només un worker pot entrar a la secció crítica
SA->>DB: ACTIVE A + journal + COMMIT
DB-->>SB: allibera lock
SB->>DB: rellegir state/ACTIVE + re-preflight
SB->>DB: SUPERSEDED A + ACTIVE B + journal + COMMIT
Note over DB: resultat: 2 journals, 1 ACTIVE, 1 SUPERSEDED, pointer coherent
```

La prova no assumeix quin worker guanya primer: valida la cadena real segons l'ordre del journal.


## 12. FINAL K — verificació agregada de preproducció

```mermaid
sequenceDiagram
autonumber
actor O as Auditor/Operador
participant V as verify-version-governance-preproduction.php
participant P as preflight-version-governance.php
participant H as e2e-version-panel.php
participant E as verify-version-governance-evidence.php

O->>V: UUID_VERSION
V->>V: exigir env test/preproduction + UUID vàlida
V->>P: executar read-only
P-->>V: JSON preflight + production_authorized=false
V->>H: launch HMAC + runtime/list/logout read-only
H-->>V: JSON panel E2E + production_authorized=false
V->>E: executar UUID_VERSION
E-->>V: JSON evidence + production_authorized=false
V->>V: validar exits, ok, UUID i environment
V-->>O: JSON agregat + production_authorized=false
Note over V: cap INSERT/UPDATE/DELETE, cap deploy, cap activació
```


## 13. FINAL L — E2E backend controlat

```mermaid
sequenceDiagram
autonumber
actor O as Operador preproducció
participant E2E as e2e-version-governance-preproduction.php
participant S as SifVersionService
participant EV as SifVersionEvidenceVerifier
participant DB as MySQL SIF

O->>E2E: args en dry-run
E2E->>E2E: env test/preproduction + args + runtime
E2E-->>O: pla/checks, cap mutació
O->>E2E: mateix RUN_ID + --execute + MUTATION_ENABLED=1 + EXPECTED_DB
E2E->>S: registerCurrentRuntime
S->>DB: DRAFT o replay
E2E->>S: attachDeclaration
S->>DB: APPROVED o replay
E2E->>S: preflight com activador
S-->>E2E: GO
E2E->>S: activate
S->>DB: ACTIVE + journal o replay
E2E->>S: activate mateix payload
S-->>E2E: reused=true
E2E->>EV: verify(active UUID)
EV-->>E2E: evidència coherent
E2E-->>O: JSON + production_authorized=false
```

El mode mutador requereix simultàniament entorn `test/preproduction`, `--execute`, `SIF_UC010_E2E_MUTATION_ENABLED=1` i coincidència exacta `SIF_UC010_E2E_EXPECTED_DB = SELECT DATABASE()`.
