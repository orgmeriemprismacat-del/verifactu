# UC-010 · Diagrama de classes ACTUAL / FINAL

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-010.** El servei de versions i les rutes del panell existeixen. Registrar runtime, adjuntar declaració, comprovar evidències i activar són passos diferents; una activació en BD no prova el codi servit al hosting.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

> **Annex històric portat des de la PR #320 (11/10/2026).** El contingut descriu el seu tall d'auditoria, UML i disseny candidat: les migracions, triggers, serveis i gates de la #320 **no s'han integrat** per aquest port. No és prova que l'estat FINAL estigui desplegat ni autorització de producció.


> **Procedència auditada · 2026-10-09:** text reconciliat des de PR #212 (head `f0557e789adb3468103e8e7a9a3e2ebfea4b1f31`) sobre `main` de 2026-10-09. Els passatges **FINAL** descriuen també canvis encara en revisió, no desplegats. **ACTUAL** quan es fa servir com a baseline històric no significa producció observada. Hardening UC-010 i E2E d'entorn **PENDENTS DE VALIDACIÓ**. No autoritza producció.


**ACTUAL** = baseline històric anterior a la implementació executable UC-010.  
**FINAL** = arquitectura actual de `main` més el hardening del builder incorporat al PR #212.

## 1. ACTUAL — persistència sense writer executable

```mermaid
classDiagram
direction LR

class MigrationRunner {
  +migrate(PDO) array
  +inspect(PDO) array
}
class SifConfig {
  <<PHP config>>
}
class sif_version
class sif_declaration
class backup_restore_evidence
class SifVersionManager {
  <<NO EXISTIA>>
}
class VersionPanel {
  <<NO EXISTIA>>
}

MigrationRunner ..> sif_version : schema only
MigrationRunner ..> sif_declaration : schema only
MigrationRunner ..> backup_restore_evidence : schema only
SifVersionManager ..> sif_version : absent
```

El baseline tenia estructures de dades, però no un únic writer, gate de runtime, manifest físic, activació serialitzada ni panell UC-010.

## 2. FINAL — domini executable

```mermaid
classDiagram
direction LR

class SifVersionService {
  +runtime(actor) array
  +list(actor,limit) array
  +view(actor,uuid) array
  +registerCurrentRuntime(actor,input) array
  +attachDeclaration(actor,uuid,input) array
  +preflight(actor,uuid,backupUuid) array
  +activate(actor,uuid,input) array
}
class RuntimeVersionInspector {
  +inspect(PDO,config) array
}
class ReleaseManifestBuilder {
  +build(baseDir,destination,gitRevision) array
}
class ReleaseManifestVerifier {
  +governedRoots() array
  +verify(baseDir,manifestPath) array
}
class RuntimeConfigFingerprint {
  +hash(config) string
}
class SifVersionEvidenceVerifier {
  +verify(PDO,uuidVersion) array
}
class MigrationRunner {
  +inspect(PDO) array
}
class PayloadIdempotencyValidator {
  +calculateHash(payload) string
  +assertMatches(payload,storedHash)
}
class SifVersionRepository {
  +registerCandidate(PDO,input) array
  +findByUuid(PDO,uuid,forUpdate) array
  +state(PDO) array
  +lockState(PDO) array
  +activeRows(PDO) array
  +activeRowsForUpdate(PDO) array
  +activate(PDO,uuid)
}
class SifDeclarationRepository {
  +appendApproved(PDO,input) array
  +findLatestApprovedByVersion(PDO,uuid) array
}
class BackupRestoreEvidenceRepository {
  +findByUuid(PDO,uuid) array
  +isAcceptable(evidence,env) bool
}
class SifVersionActivationRepository {
  +append(PDO,input) array
  +findByIdempotencyKey(PDO,key) array
  +listByVersion(PDO,uuid) array
}
class SifAuditEventRepository {
  +append(PDO,event) string
}
class OperationalEventRepository {
  +append(PDO,event) string
}
class InternalApiRequestRepository {
  +claim(PDO,requestId,keyId,actorId,roles,method,path,bodyHash,requestedAt)
}
class VersionPanelSession {
  +start()
  +establish(actor)
  +actor() array
  +csrfToken() string
  +assertCsrf(token)
  +destroy()
}
class PanelLaunchAuthenticator {
  +authenticate(input,path) actor
}
class SifPanelLaunchToken {
  +create(actorId,roles) array
}
class VersionActions {
  <<HTTP POST>>
}
class VersionAppJS {
  <<Browser>>
}

class sif_version
class sif_declaration
class sif_version_state
class sif_version_activation
class backup_restore_evidence
class sif_audit_event
class operational_event
class internal_api_request

ReleaseManifestBuilder ..> ReleaseManifestVerifier : governedRoots
SifVersionService --> RuntimeVersionInspector
RuntimeVersionInspector --> ReleaseManifestVerifier
RuntimeVersionInspector --> RuntimeConfigFingerprint
RuntimeVersionInspector --> MigrationRunner
SifVersionService --> SifVersionRepository
SifVersionService --> SifDeclarationRepository
SifVersionService --> BackupRestoreEvidenceRepository
SifVersionService --> SifVersionActivationRepository
SifVersionService --> SifAuditEventRepository
SifVersionService --> OperationalEventRepository
SifVersionRepository --> PayloadIdempotencyValidator
SifDeclarationRepository --> PayloadIdempotencyValidator
SifVersionActivationRepository --> PayloadIdempotencyValidator

SifVersionRepository --> sif_version
SifVersionRepository --> sif_version_state
SifDeclarationRepository --> sif_declaration
BackupRestoreEvidenceRepository --> backup_restore_evidence
SifVersionActivationRepository --> sif_version_activation
SifAuditEventRepository --> sif_audit_event
OperationalEventRepository --> operational_event
InternalApiRequestRepository --> internal_api_request

SifPanelLaunchToken --> PanelLaunchAuthenticator : HMAC contract
PanelLaunchAuthenticator --> InternalApiRequestRepository : anti-replay
PanelLaunchAuthenticator --> VersionPanelSession
VersionAppJS --> VersionActions : JSON + CSRF
VersionActions --> VersionPanelSession
VersionActions --> SifVersionService

SifVersionEvidenceVerifier --> RuntimeVersionInspector
SifVersionEvidenceVerifier --> backup_restore_evidence
SifVersionEvidenceVerifier --> sif_version
SifVersionEvidenceVerifier --> sif_declaration
SifVersionEvidenceVerifier --> sif_version_state
SifVersionEvidenceVerifier --> sif_version_activation
SifVersionEvidenceVerifier --> sif_audit_event
SifVersionEvidenceVerifier --> operational_event
```

## 3. Responsabilitats i invariants

| Component | Responsabilitat | Invariant principal |
| --- | --- | --- |
| `ReleaseManifestBuilder` | generar manifest determinista amb `git_revision` | SHA vàlida, fora del release i sense symlinks |
| `ReleaseManifestVerifier` | verificar bytes/exhaustivitat | drift o fitxer extra → NO-GO |
| `RuntimeVersionInspector` | observar runtime | no activa ni desplega |
| `RuntimeConfigFingerprint` | fingerprint funcional | secrets reduïts a `SET/EMPTY` |
| `SifVersionRepository` | candidata + singleton/ACTIVE | una sola ACTIVE |
| `SifDeclarationRepository` | aprovació/hash | només DRAFT via servei |
| `SifVersionActivationRepository` | journal | append-only |
| `SifVersionService` | orquestrar gate | únic writer canònic |
| `VersionPanelSession` | sessió/CSRF/TTL | fail-closed |
| `SifPanelLaunchToken` + authenticator | launch HMAC | host/path/replay estrictes |
| `SifVersionEvidenceVerifier` | evidència postactivació | read-only, no autoritza producció |

## 4. Persistència FINAL

```mermaid
erDiagram
  sif_version ||--o{ sif_declaration : has
  sif_version ||--o{ sif_version_activation : activates
  sif_version ||--o| sif_version_state : active_pointer
  sif_declaration ||--o{ sif_version_activation : proves
  backup_restore_evidence ||--o{ sif_version_activation : gates

  sif_version {
    bigint ID PK
    char UUID_VERSION UK
    varchar VERSION_CODE UK
    char GIT_REVISION
    char ARTIFACT_HASH
    char CONFIG_HASH
    varchar DATABASE_VERSION
    varchar STATUS
    varchar IDEMPOTENCY_KEY UK
    char IDEMPOTENCY_PAYLOAD_HASH
    tinyint ACTIVE_UNIQUE_GUARD UK
    datetime ACTIVATED_AT
  }
  sif_version_state {
    tinyint ID PK
    char ACTIVE_UUID_VERSION FK
    bigint LOCK_VERSION
  }
  sif_declaration {
    bigint ID PK
    char UUID_DECLARATION UK
    char UUID_VERSION FK
    char DOCUMENT_HASH
    varchar STORAGE_KEY
    varchar APPROVED_BY
    varchar STATUS
    varchar IDEMPOTENCY_KEY UK
    char IDEMPOTENCY_PAYLOAD_HASH
  }
  sif_version_activation {
    bigint ID PK
    char UUID_ACTIVATION UK
    varchar IDEMPOTENCY_KEY UK
    char IDEMPOTENCY_PAYLOAD_HASH
    char UUID_VERSION FK UK
    char PREVIOUS_UUID_VERSION FK
    char UUID_DECLARATION FK
    char UUID_BACKUP_EVIDENCE FK
    char RUNTIME_GIT_REVISION
    char RUNTIME_ARTIFACT_HASH
    char RUNTIME_CONFIG_HASH
    varchar RUNTIME_DATABASE_VERSION
    json RUNTIME_EVIDENCE_JSON
    varchar STATUS
  }
```

## 5. Guards físics de BD

- `uq_sif_version_single_active`: com a màxim una `ACTIVE`;
- `uq_sif_version_activation_once`: com a màxim un journal d'activació per `UUID_VERSION`;
- `chk_sif_version_status_uc010`;
- `chk_sif_version_activation_status_uc010`;
- `chk_sif_declaration_status_uc010`: només `APPROVED`;
- `chk_sif_version_state_singleton_uc010`;
- `trg_sif_version_activation_validate_insert`: exigeix ACTIVE/runtime/singleton/declaració/previous/backup-env coherents;
- `trg_sif_version_activation_validate_chain`: primera activació sense previous; següents enllacen amb la `SUPERSEDED` més recent segons `LOCK_VERSION`;
- `trg_sif_version_activation_no_update`;
- `trg_sif_version_activation_no_delete`;
- `trg_sif_version_state_no_delete`;
- `trg_sif_version_state_validate_pointer`: pointer NULL només sense ACTIVE, pointer no NULL només cap a una ACTIVE, canvi de pointer obligatori i `LOCK_VERSION = OLD + 1`;
- `trg_sif_version_validate_insert`: una versió nova només pot néixer `DRAFT`;
- `trg_sif_version_validate_update`: identitat/evidència immutable + transicions `DRAFT→ACTIVE→SUPERSEDED`;
- `trg_sif_version_no_delete`;
- `trg_sif_declaration_validate_insert`: només sobre versió DRAFT + evidència/idempotència vàlida;
- `trg_sif_declaration_no_update`;
- `trg_sif_declaration_no_delete`.

Les declaracions aprovades i els journals d'activació són append-only a nivell físic.


### Ledger de seeds executables

`MigrationRunner` manté `sif_seed_migration(SEED_FILE, SHA256, APPLIED_AT)`. `RuntimeVersionInspector` incorpora els checks `seed:*` i `seed_ledger_no_unknown_files` dins de `schema_verified`; un seed aplicat no es pot modificar silenciosament.


### Definició, no només nom

`RuntimeVersionInspector` no considera suficient trobar un objecte amb el nom esperat. Valida les columnes exactes dels índexs únics, l'expressió de `ACTIVE_UNIQUE_GUARD`, les clàusules dels `CHECK` i tokens funcionals dels `ACTION_STATEMENT` dels triggers. Un objecte homònim però buit o sobre una columna diferent deixa `schema_verified=false`.
