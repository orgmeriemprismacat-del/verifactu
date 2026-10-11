# UC-010 · Gestionar configuració i versió del SIF

> **Annex històric portat des de la PR #320 (11/10/2026).** El contingut descriu el seu tall d'auditoria, UML i disseny candidat: les migracions, triggers, serveis i gates de la #320 **no s'han integrat** per aquest port. No és prova que l'estat FINAL estigui desplegat ni autorització de producció.


> **Procedència auditada · 2026-10-09:** text reconciliat des de PR #212 (head `f0557e789adb3468103e8e7a9a3e2ebfea4b1f31`) sobre `main` de 2026-10-09. Els passatges **FINAL** descriuen també canvis encara en revisió, no desplegats. **ACTUAL** quan es fa servir com a baseline històric no significa producció observada. Hardening UC-010 i E2E d'entorn **PENDENTS DE VALIDACIÓ**. No autoritza producció.


**Estat:** `IMPLEMENTAT_A_MAIN · HARDENING_PR212_PENDENT_CI · ENTORN_PENDENT`  
**Auditoria vigent:** 2026-10-08 · PR #212  
**Antecedents:** PR #139 i PR #165 fusionats a `main` el 2026-10-04. El head final del PR #165 va passar el gate UC-010 amb **29 proves / 0 fallades**.

## 1. Objectiu

UC-010 governa la correspondència entre:

- release observat;
- commit declarat de runtime;
- bytes físics del release;
- configuració funcional efectiva;
- esquema de BD;
- declaració responsable;
- evidència de recuperació quan és obligatòria;
- estat actiu registrat.

L'activació **no desplega**: només registra com a activa una candidata que ja coincideix amb el runtime verificat.

## 2. Inventari documental

| Artefacte | Enllaç |
| --- | --- |
| Fitxa funcional | [UC-010](uc-010-fitxa-funcional.md) |
| Auditoria vigent | [Auditoria 2026-10-08](uc-010-auditoria-detallada-2026-10-08.md) |
| Auditoria històrica | [Auditoria 2026-10-04](../../../documentacio-pendent-validacio/07-uml-integrat/uc-010-auditoria-detallada-2026-10-04.md) |
| Classes ACTUAL/FINAL | [Classes](uc-010-classes-actual-final.md) |
| Seqüències ACTUAL/FINAL | [Seqüències](uc-010-sequencies-actual-final.md) |
| Activitats per pàgina/apartat | [Activitats](uc-010-activitats-pagines-actual-final.md) |
| Configuració | [sif/config/README.md](../../../sif/config/README.md) |
| Migracions UC-010 | `2026_10_03_000001`, `2026_10_04_000001`, `2026_10_04_000002` |

## 3. Casos d'ús interns

```plantuml
@startuml
left to right direction
actor "Responsable tècnica" as T
actor "Auditor" as A
actor "Aprovador autoritzat" as D
actor "Operador deploy" as O

rectangle "UC-010 · Governança versió" {
  usecase "Generar manifest del release" as Build
  usecase "Consultar runtime observat" as Runtime
  usecase "Registrar candidata" as Candidate
  usecase "Vincular declaració física" as Declaration
  usecase "Executar preflight" as Preflight
  usecase "Registrar activació serialitzada" as Activate
  usecase "Consultar historial" as History
  usecase "Verificar evidència postactivació" as Evidence
}

O --> Build
A --> Runtime
A --> History
A --> Evidence
T --> Runtime
T --> Candidate
T --> Preflight
T --> Activate
D --> Declaration
Candidate ..> Runtime : <<include>>
Preflight ..> Runtime : <<include>>
Preflight ..> Declaration : <<include>>
Activate ..> Preflight : <<include>>
Activate ..> History : <<include>>
Evidence ..> Runtime : <<include>>
@enduml
```

## 4. Arquitectura FINAL

```mermaid
flowchart LR
I[Intranet PrisMa] --> T[SifPanelLaunchToken]
T -->|POST HMAC| P[/sif/versions/]
P --> PS[VersionPanelSession]
P --> A[actions.php]
A --> S[SifVersionService]

B[build-release-manifest.php] --> RB[ReleaseManifestBuilder]
RB --> MF[(manifest privat)]

S --> R[RuntimeVersionInspector]
R --> MV[ReleaseManifestVerifier]
MV --> MF
R --> C[RuntimeConfigFingerprint]
R --> MR[MigrationRunner]

S --> IV[PayloadIdempotencyValidator]
S --> V[(sif_version)]
S --> D[(sif_declaration)]
S --> ST[(sif_version_state)]
S --> AJ[(sif_version_activation)]
S --> BK[(backup_restore_evidence)]
S --> AU[(sif_audit_event)]
S --> OP[(operational_event)]

ECLI[verify-version-governance-evidence.php] --> EV[SifVersionEvidenceVerifier]
EV --> R
EV --> V
EV --> D
EV --> ST
EV --> AJ
EV --> BK
EV --> AU
EV --> OP
```

## 5. Contracte de candidata

La UI només aporta `VERSION_CODE` i metadades d'operació. El backend registra:

- `GIT_REVISION`: SHA declarada de runtime i obligatòriament coincident amb `git_revision` congelada al manifest;
- `ARTIFACT_HASH`: hash canònic del mapa path→SHA-256 verificat contra bytes físics;
- `CONFIG_HASH`: fingerprint funcional de la configuració, amb secrets reduïts a `SET/EMPTY`;
- `DATABASE_VERSION`: última migració esperada després de validar el ledger/esquema.

Si el manifest o l'esquema no són íntegres, no es crea candidata.

## 6. Contracte del manifest

`ReleaseManifestBuilder` i `ReleaseManifestVerifier` comparteixen els roots governats:

- `src`;
- `public`;
- `config`;
- `scripts`;
- `database/migrations`.

El manifest:

- s'ha de guardar fora de tot l'arbre del release SIF;
- falla davant symlinks als roots governats;
- és exhaustiu: fitxer nou/absent/modificat provoca NO-GO;
- incorpora `git_revision` vàlida i `artifact_hash` autoconsistent;
- el runtime falla tancat si `SIF_RUNTIME_GIT_REVISION` i `manifest.git_revision` difereixen.

## 7. Contracte de declaració

La declaració:

- ha d'existir a storage privat fora del release;
- no pot sortir del root per traversal;
- es hasheja des dels bytes;
- queda `APPROVED` explícitament i la BD només admet aquest estat; files històriques `ACTIVE` es normalitzen durant la migració de tancament;
- només es pot vincular a una candidata `DRAFT`;
- és append-only a nivell SQL (`NO UPDATE` / `NO DELETE`);
- es torna a verificar en preflight i en l'evidència postactivació.

La fila SQL no substitueix el document.

## 8. Contracte d'activació

```mermaid
stateDiagram-v2
[*] --> DRAFT
DRAFT --> ACTIVE: preflight GO + lock singleton + journal
ACTIVE --> SUPERSEDED: una nova candidata és activada
SUPERSEDED --> [*]

note right of ACTIVE
ACTIVE només és coherent quan
sif_version_state apunta
a la mateixa UUID
i existeix exactament una ACTIVE
end note
```

La BD reforça el contracte amb unique guard d'ACTIVE, unicitat d'activació per versió, CHECKs (inclòs `sif_declaration.STATUS='APPROVED'`), coherència física del pointer singleton, state machine `DRAFT→ACTIVE→SUPERSEDED`, identitat/evidència immutable de `sif_version`, no-delete de versions i triggers d'immutabilitat del journal/declaració. La serialització es prova també amb dues activacions simultànies sobre dues connexions MySQL reals.

## 9. Matriu de comprovacions

| Check | Font |
| --- | --- |
| Activation gate | `SIF_VERSION_ACTIVATION_ENABLED` |
| Git declarat | `SIF_RUNTIME_GIT_REVISION` = `manifest.git_revision` = candidata |
| Bytes | manifest vs filesystem |
| Artifact | mapa path→SHA256 |
| Config | `RuntimeConfigFingerprint` |
| DB | `MigrationRunner::inspect()` + guards UC-010 |
| Declaració | fila APPROVED + hash físic |
| Backup | UC-85, si obligatori: env + status/integrity + SHA-256 + scope + RPO/RTO + finished |
| Coherència ACTIVE | singleton + files ACTIVE |
| Concurrència | `sif_version_state FOR UPDATE` |
| Replay | idempotency keys + payload hashes |
| Maker-checker opcional | `SIF_VERSION_REQUIRE_MAKER_CHECKER` + `APPROVED_BY` ≠ activator |

## 10. Pàgines i CLI

### Intranet

`codi-drive/intranet-actual/sif-verifactu.php` només llança el panell. No escriu versions.

### SIF

`sif/public/sif/versions/index.php` mostra runtime, candidates, detall, declaració, historial, preflight i activació.  
`actions.php` és POST-only, valida sessió/CSRF/rol i delega a `SifVersionService`.

### CLI

- `build-release-manifest.php`: genera evidència física del release;
- `preflight-version-governance.php`: gate tècnic read-only;
- `verify-version-governance-evidence.php`: verifica l'activació ja registrada i sempre retorna `production_authorized=false`;
- `e2e-version-panel.php`: prova HTTP read-only del launch HMAC, sessió, CSRF i API de lectura en `test`/preproducció;
- `e2e-version-governance-preproduction.php`: dry-run per defecte; el mode mutador requereix entorn `test/preproduction`, `--execute`, `SIF_UC010_E2E_MUTATION_ENABLED=1` i `SIF_UC010_E2E_EXPECTED_DB` coincident amb `SELECT DATABASE()`; executa de forma idempotent candidata/declaració/preflight/activació/replay/evidència;
- `verify-version-governance-preproduction.php UUID_VERSION`: agrega preflight + E2E HTTP + evidència postactivació, només en `test`/`preproduction` i sense mutacions.

## 11. Límits deliberats

UC-010 no:

- puja el release;
- reinicia PHP/worker;
- modifica DNS/FTP;
- restaura BD;
- signa automàticament una declaració;
- canvia factures/pagaments/registres fiscals;
- converteix una CI verda en autorització productiva.

### Rellotge autoritatiu

UC-010 usa el rellotge de MySQL (`NOW(6)`) per als timestamps que defineixen la seva història. El verifier exigeix `version.CREATED_AT ≤ declaration.APPROVED_AT ≤ version.ACTIVATED_AT ≤ activation.CREATED_AT` i que els events d'auditoria/operació no siguin anteriors al journal.

## 12. Relació amb UC-38 / UC-46 / UC-60 / UC-83 / UC-85

- **UC-38:** aporta configuració/certificat/secrets; la seva fitxa continua no tancada.
- **UC-46:** ha de consumir el gate UC-010, no crear un segon writer.
- **UC-60:** consumeix estat read-only.
- **UC-83:** ha de reutilitzar `SifVersionService`.
- **UC-85:** produeix l'evidència de backup/restauració; UC-010 valida una estructura mínima i congela `BACKUP_HASH`, però la recuperabilitat real continua depenent d'UC-85.
- **Segregació:** UC-010 ja suporta maker-checker configurable; resta decidir si s'activa a cada entorn.

## 13. Estat

### DOCUMENTAT

Reconciliat al PR #212 amb l'estat real de `main`.

### IMPLEMENTAT

Sí a `main`. PR #212 endureix el builder i actualitza el dossier.

### VERIFICAT

Head final PR #165: **29/0** en el gate UC-010.  
PR #212: CI pròpia pendent en aquest tall.  
Preproducció/E2E: pendent.

### PENDENT D'ENTORN

Variables reals, storage privat, manifest real post-deploy, declaració real, evidència UC-85 si obligatòria, activació de prova i JSON final d'evidència.

**Cap GO tècnic implica `production_authorized=true`.**
