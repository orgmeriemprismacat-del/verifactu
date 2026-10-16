# UC-010 · Activitats ACTUAL / FINAL per pàgina i apartat

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-010.** El servei de versions i les rutes del panell existeixen. Registrar runtime, adjuntar declaració, comprovar evidències i activar són passos diferents; una activació en BD no prova el codi servit al hosting.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

> **Annex històric portat des de la PR #320 (11/10/2026).** El contingut descriu el seu tall d'auditoria, UML i disseny candidat: les migracions, triggers, serveis i gates de la #320 **no s'han integrat** per aquest port. No és prova que l'estat FINAL estigui desplegat ni autorització de producció.


> **Procedència auditada · 2026-10-09:** text reconciliat des de PR #212 (head `f0557e789adb3468103e8e7a9a3e2ebfea4b1f31`) sobre `main` de 2026-10-09. Els passatges **FINAL** descriuen també canvis encara en revisió, no desplegats. **ACTUAL** quan es fa servir com a baseline històric no significa producció observada. Hardening UC-010 i E2E d'entorn **PENDENTS DE VALIDACIÓ**. No autoritza producció.


## 1. Mapa de superfícies

| Superfície | ACTUAL baseline | FINAL entregable |
| --- | --- | --- |
| Intranet `sif-verifactu.php` | resum + incidències | + accés a configuració/versions |
| `js/sif-verifactu.js` | launch incidències | launch incidents/versions |
| `ajax/sif/sifPanelLaunch.php` | target incidències | allowlist incidents/versions + CSRF |
| `SifPanelLaunchToken.php` | launch compartit menys estricte | HTTPS + host/path strict + UUIDv4 |
| `/sif/versions/index.php` | no existia | panell UC-010 |
| `/sif/versions/actions.php` | no existia | API POST + sessió + CSRF + rol |
| `/sif/versions/app.js` | no existia | UX read/manage + idempotència |
| `build-release-manifest.php` | no existia | builder fail-closed |
| `preflight-version-governance.php` | no existia | gate tècnic read-only |
| `verify-version-governance-evidence.php` | no existia | evidència postactivació read-only |
| `verify-version-governance-preproduction.php` | no existia | agrega preflight + panell E2E + evidència en test/preproducció |
| `e2e-version-panel.php` | no existia | HMAC/sessió/CSRF/runtime/list/logout read-only |
| `e2e-version-governance-preproduction.php` | no existia | dry-run + backend E2E mutador amb quàdruple gate i BD exacta |
| Guards SQL UC-010 | STATUS sense exclusió física | singleton + unique guard + CHECKs + triggers |

## 2. Intranet · `sif-verifactu.php`

### ACTUAL

```mermaid
flowchart TD
A[Obrir resum VERI*FACTU] --> B[Consultar incidències]
B --> C[Obrir panell incidències]
C --> D[Fi]
```

### FINAL

```mermaid
flowchart TD
A[Obrir resum VERI*FACTU] --> B{Acció}
B -->|Incidències| C[Obrir incidències]
B -->|Configuració i versions| D[Botó sif-open-versions]
D --> E[js launchPanel versions]
```

La intranet no registra ni activa versions.

## 3. Intranet · `ajax/sif/sifPanelLaunch.php`

### ACTUAL

Target orientat al panell d'incidències.

### FINAL

```mermaid
flowchart TD
A[POST JSON] --> B{sessió intranet?}
B -->|No| C[401]
B -->|Sí| D{CSRF correcte?}
D -->|No| E[403]
D -->|Sí| F{panel incidents/versions?}
F -->|No| G[422]
F -->|Sí| H[Obtenir actor i rols]
H --> I[SifPanelLaunchToken]
I --> J[Retornar URL + fields HMAC]
```

## 4. Intranet · `SifPanelLaunchToken.php`

### ACTUAL

Infra de launch compartida sense el contracte final específic de versions.

### FINAL

```mermaid
flowchart TD
A[URL + path + key + secret] --> B{HTTPS?}
B -->|No| X[Error]
B -->|Sí| C{host pay*.prisma.cat?}
C -->|No| X
C -->|Sí| D{query/fragment/credentials absents?}
D -->|No| X
D -->|Sí| E{URL path = signed path i /sif/?}
E -->|No| X
E -->|Sí| F[UUIDv4 + timestamp + roles ordenats]
F --> G[HMAC SHA-256]
```

## 5. SIF · `/sif/versions/index.php`

### ACTUAL

No existia.

### FINAL

```mermaid
flowchart TD
A[Request] --> B{POST launch?}
B -->|Sí| C[PanelLaunchAuthenticator]
C --> D[VersionPanelSession establish]
D --> E[303 GET]
B -->|No| F[VersionPanelSession actor]
E --> F
F --> G{rol read/manage?}
G -->|No| H[403]
G -->|Sí| I[Render runtime/list/detail]
I --> J{manage?}
J -->|Sí| K[Render register/declaration/preflight/activate]
J -->|No| L[Només lectura]
```

## 6. SIF · `/sif/versions/actions.php`

### ACTUAL

No existia.

### FINAL

```mermaid
flowchart TD
A[HTTP request] --> B{POST?}
B -->|No| C[405 Allow POST]
B -->|Sí| D[Sessió + TTL]
D --> E[CSRF]
E --> F[action]
F -->|runtime/list/view| G[SifVersionService read]
F -->|register_current| H[SifVersionService register]
F -->|attach_declaration| I[SifVersionService declaration]
F -->|preflight| J[SifVersionService preflight]
F -->|activate| K[SifVersionService activate]
F -->|logout| L[destroy session]
G --> M[JSON no-store]
H --> M
I --> M
J --> M
K --> M
```

Els 5xx interns es registren al servidor però no exposen el detall al navegador.

## 7. SIF · `/sif/versions/app.js`

### ACTUAL

No existia.

### FINAL · càrrega

```mermaid
flowchart TD
A[DOMContent] --> B[runtime]
B --> C[list]
C --> D[render]
D --> E[view per UUID]
```

### FINAL · mutacions

```mermaid
flowchart TD
A[Submit] --> B[operationId estable]
B --> C[request/correlation/idempotency]
C --> D[POST actions.php + CSRF]
D --> E{Resultat}
E -->|2xx| F[clear operationId + refresh]
E -->|4xx| G[clear operationId perquè l'usuari corregeixi]
E -->|network/5xx| H[conservar operationId per replay segur]
```

L'activació exigeix confirmació explícita de l'operador.

## 8. Panell · runtime, candidata, detall, declaració, preflight i activació

### ACTUAL

No hi havia flux UC-010 executable per aquests apartats.

### FINAL · runtime

```mermaid
flowchart TD
A[action runtime] --> B[rol read/manage]
B --> C[ReleaseManifestVerifier]
C --> D[RuntimeConfigFingerprint]
D --> E[MigrationRunner + guards]
E --> F[Mostrar Git/artifact/config/DB/schema]
```

### FINAL · candidata

```mermaid
flowchart TD
A[VERSION_CODE] --> B[fast replay]
B --> C{reused?}
C -->|Sí| D[resultat existent]
C -->|No| E[inspeccionar runtime]
E --> F{complete?}
F -->|No| G[503]
F -->|Sí| H[INSERT DRAFT]
H --> I[audit + operational]
```

### FINAL · declaració

```mermaid
flowchart TD
A[declaration_version + storage_key] --> B{DRAFT?}
B -->|No| C[409]
B -->|Sí| D[storage privat fora release]
D --> E{path segur i fitxer?}
E -->|No| F[404/422]
E -->|Sí| G[SHA-256 bytes]
G --> H[lock DRAFT]
H --> I[INSERT APPROVED idempotent]
I --> J[audit + operational]
```

### FINAL · preflight

```mermaid
flowchart TD
A[UUID + backup?] --> B[activation_enabled]
B --> C[runtime complete]
C --> D[Git/artifact/config/DB matches]
D --> E[schema verified]
E --> F[ACTIVE state coherent]
F --> G[declaració física]
G --> H{maker-checker obligatori?}
H -->|Sí| I[APPROVED_BY != actor activador]
H -->|No| J[separació no exigida]
I --> K{backup obligatori?}
J --> K
K -->|Sí| L[env + status/integrity + SHA-256 + scope + RPO/RTO + finished]
K -->|No| M[acceptable]
L --> N{tots true?}
M --> N
N -->|Sí| O[GO tècnic]
N -->|No| P[NO-GO + failed]
```

### FINAL · activació

```mermaid
flowchart TD
A[Confirmar] --> B[preflight]
B --> C{GO?}
C -->|No| D[409]
C -->|Sí| E[BEGIN]
E --> F[lock singleton]
F --> G[replay autoritatiu]
G --> H{reused?}
H -->|Sí| I[retornar existent]
H -->|No| J[lock candidata + ACTIVE]
J --> K{coherent i DRAFT?}
K -->|No| L[ROLLBACK 409]
K -->|Sí| M[re-preflight sota lock]
M --> N[SUPERSEDED old]
N --> O[ACTIVE candidate]
O --> P[actualitzar singleton]
P --> Q[append journal immutable]
Q --> R[audit + operational]
R --> S[COMMIT]
```

## 9. CLI · `build-release-manifest.php`

### ACTUAL

No existia; posteriorment la primera versió podia ignorar symlinks i només prohibia destination sota `public/`.

### FINAL PR #212

```mermaid
flowchart TD
A[CLI] --> B[Llegir SIF_RUNTIME_GIT_REVISION]
B --> C[ReleaseManifestBuilder]
C --> D{SHA Git 40 hex?}
D -->|No| X[exit 1]
D -->|Sí| E{destination fora de tot sif/?}
E -->|No| X
E -->|Sí| F[roots compartits amb verifier]
F --> G{symlink?}
G -->|Sí| X
G -->|No| H[SHA-256 de cada fitxer]
H --> I[ordenar mapa path→hash]
I --> J[manifest: git_revision + artifact_hash]
J --> K[write temp]
K --> L[rename atòmic + chmod 0640]
L --> M[JSON resum]
```

## 10. CLI · `preflight-version-governance.php`

### ACTUAL

No existia.

### FINAL

```mermaid
flowchart TD
A[CLI read-only] --> B[roles configurats]
B --> C[activation flag]
C --> D[HMAC panel + TTL]
D --> E[manifest fora release]
E --> F[declaration root privat fora release]
F --> G[taules UC-010]
G --> H[RuntimeVersionInspector]
H --> I{tots true?}
I -->|Sí| J[ok=true]
I -->|No| K[ok=false + failed]
J --> L[production_authorized=false]
K --> L
```

## 11. CLI · `verify-version-governance-evidence.php`

### ACTUAL

No existia.

### FINAL

```mermaid
flowchart TD
A[UUID_VERSION] --> B{production sense override?}
B -->|Sí| C[exit 1]
B -->|No| D[SifVersionEvidenceVerifier]
D --> E[ACTIVE + singleton + count ACTIVE]
E --> F[journal ACTIVATED]
F --> G[declaració APPROVED + hash físic + snapshot]
G --> H[runtime actual = versió = journal]
H --> I[backup si requerit]
I --> J[1 audit + 1 operational]
J --> J2[actor/rol/motiu/correlació = journal]
J2 --> K{checks}
K -->|OK| L[ok=true]
K -->|KO| M[ok=false + failed]
L --> N[production_authorized=false]
M --> N
```

## 12. Persistència i guards

### ACTUAL

`STATUS` de versió no acreditava exclusivitat ni existia journal immutable d'activació.

### FINAL

```mermaid
flowchart TD
A[sif_version_state ID=1] --> B[lock serialitza activacions]
A --> B2[trigger pointer -> ACTIVE o NULL sense ACTIVE]
C[sif_version ACTIVE_UNIQUE_GUARD] --> D[unique index]
C --> D2[INSERT només DRAFT]
C --> D3[identitat immutable + state machine]
C --> D4[trigger no DELETE]
E[sif_version_activation] --> F[CHECK ACTIVATED]
E --> F2[INSERT valida ACTIVE/runtime/singleton/declaration/previous/backup-env]
E --> G[trigger no UPDATE]
E --> H[trigger no DELETE]
E --> H2[UNIQUE UUID_VERSION]
A --> I[CHECK ID=1]
A --> J[trigger no DELETE]
K[sif_declaration APPROVED] --> K1[INSERT només sobre DRAFT + evidència vàlida]
K --> K2[CHECK STATUS=APPROVED]
K --> L[trigger no UPDATE]
K --> M[trigger no DELETE]
```


## 13. Errors i recuperació

| Apartat | Error | Resposta |
| --- | --- | --- |
| Launch | target no allowlisted | 422 |
| Launch | replay/signatura/caducitat | 401/409 |
| Sessió | expirada/no autenticada | 401 |
| Mutació | CSRF | 403 |
| Lectura/manage | rol no configurat/no permès | 403 |
| Builder | destination dins release | exit 1 |
| Builder/verifier | symlink de fitxer o root governat | exit 1 / NO-GO |
| Candidata | runtime incomplet | 503 |
| Declaració | no DRAFT | 409 |
| Declaració | traversal / storage insegur | 422 |
| Declaració | fitxer absent | 404 |
| Preflight | drift/runtime/schema/backup | NO-GO |
| Activació | payload idempotent diferent | 409 |
| Activació | múltiples ACTIVE/pointer incoherent | 409 |
| Activació | canvi d'evidència sota lock | rollback / 409 |
| Evidence CLI | incoherència postactivació | ok=false + failed[] |


## 14. CLI · `verify-version-governance-preproduction.php`

### ACTUAL

No existia un únic artefacte read-only que agregués el GO tècnic i la verificació postactivació.

### FINAL PR #212

```mermaid
flowchart TD
A[UUID_VERSION] --> B{env test/preproduction?}
B -->|No| X[exit 1]
B -->|Sí| C{UUID vàlida?}
C -->|No| X
C -->|Sí| D[executar preflight-version-governance.php]
D --> E[executar e2e-version-panel.php read-only]
E --> F[executar verify-version-governance-evidence.php UUID]
F --> G[validar exits/ok/UUID/environment]
G --> H{tots els checks true?}
H -->|No| I[ok=false + failed]
H -->|Sí| J[ok=true]
I --> K[production_authorized=false]
J --> K
```

És estrictament read-only: no crea candidata, no vincula declaració i no activa cap versió.


## 15. CLI · `e2e-version-governance-preproduction.php`

```mermaid
flowchart TD
A[Args] --> B{env test/preproduction?}
B -->|No| X[exit 1]
B -->|Sí| C[validar version/declaration/storage/run/backup/rol]
C --> D[inspeccionar runtime read-only]
D --> E{--execute?}
E -->|No| F[dry-run: JSON sense mutacions]
E -->|Sí| G{SIF_UC010_E2E_MUTATION_ENABLED=1?}
G -->|No| X
G -->|Sí| H{EXPECTED_DB = SELECT DATABASE()?}
H -->|No| X
H -->|Sí| I[register candidate idempotent]
I --> J[attach declaration idempotent]
J --> K{candidate DRAFT?}
K -->|Sí| L[preflight activator]
K -->|ACTIVE replay| M[replay path]
L --> N[activate]
M --> N
N --> O[repetir activate mateix key]
O --> P{reused=true?}
P -->|No| X
P -->|Sí| Q[SifVersionEvidenceVerifier]
Q --> R[JSON production_authorized=false]
```
