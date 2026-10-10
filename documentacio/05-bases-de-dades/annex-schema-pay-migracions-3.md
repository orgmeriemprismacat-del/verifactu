# Annex PAY/SIF 3/4 — Columnes declarades a les migracions

> Lectura literal del `main` (10/10/2026), grup 3. **No és un DDL consolidat i NO s'ha d'executar aquest document a phpMyAdmin**. Els `ALTER TABLE` posteriors, índexs i claus foranes consten als SQL originals.

| Migració | Taules creades | Taules alterades |
| --- | --- | --- |
| [2026_09_27_000027_reconcile_novice_root_refund_states.sql](../../sif/database/migrations/2026_09_27_000027_reconcile_novice_root_refund_states.sql) | — | `novice_promotion_root_refund_review` |
| [2026_09_29_000009_add_internal_api_replay_guard.sql](../../sif/database/migrations/2026_09_29_000009_add_internal_api_replay_guard.sql) | `internal_api_request` | — |
| [2026_09_29_000009_guard_uc004_inscription_coverage.sql](../../sif/database/migrations/2026_09_29_000009_guard_uc004_inscription_coverage.sql) | `invoice_before_payment_coverage` | — |
| [2026_09_29_000010_add_aeat_queue_claim_token.sql](../../sif/database/migrations/2026_09_29_000010_add_aeat_queue_claim_token.sql) | — | `fiscal_queue` |
| [2026_09_29_000010_add_incident_lifecycle.sql](../../sif/database/migrations/2026_09_29_000010_add_incident_lifecycle.sql) | — | `errors_verifactu`, `sif_incident_action` |
| [2026_09_29_000028_close_derived_application_into_child_balance.sql](../../sif/database/migrations/2026_09_29_000028_close_derived_application_into_child_balance.sql) | — | `novice_promotion_derived_application` |
| [2026_09_30_000029_add_usoc_financing_case.sql](../../sif/database/migrations/2026_09_30_000029_add_usoc_financing_case.sql) | `usoc_financing_case` | — |
| [2026_09_30_000030_add_enrollment_fund_movement.sql](../../sif/database/migrations/2026_09_30_000030_add_enrollment_fund_movement.sql) | `enrollment_fund_movement` | — |
| [2026_09_30_000031_add_usoc_validation_decision.sql](../../sif/database/migrations/2026_09_30_000031_add_usoc_validation_decision.sql) | `usoc_validation_decision` | — |
| [2026_09_30_000031_harden_novice_evidence_storage.sql](../../sif/database/migrations/2026_09_30_000031_harden_novice_evidence_storage.sql) | — | `discount_evidence` |
| [2026_10_02_000032_add_usoc_lifecycle_execution.sql](../../sif/database/migrations/2026_10_02_000032_add_usoc_lifecycle_execution.sql) | `usoc_lifecycle_execution` | — |
| [2026_10_03_000001_add_uc010_version_governance.sql](../../sif/database/migrations/2026_10_03_000001_add_uc010_version_governance.sql) | `sif_version_state`, `sif_version_activation` | `sif_version`, `sif_declaration` |
| [2026_10_03_000033_add_credit_balance_idempotency.sql](../../sif/database/migrations/2026_10_03_000033_add_credit_balance_idempotency.sql) | — | `credit_balance` |
| [2026_10_04_000001_harden_uc010_version_governance.sql](../../sif/database/migrations/2026_10_04_000001_harden_uc010_version_governance.sql) | — | `sif_version`, `sif_version_activation` |
| [2026_10_04_000002_harden_uc010_singleton_state.sql](../../sif/database/migrations/2026_10_04_000002_harden_uc010_singleton_state.sql) | — | `sif_version_state` |

## Camps definits als CREATE TABLE

### `internal_api_request`
Origen: [`2026_09_29_000009_add_internal_api_replay_guard.sql`](../../sif/database/migrations/2026_09_29_000009_add_internal_api_replay_guard.sql)

```text
ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY
REQUEST_ID CHAR(36) NOT NULL
KEY_ID VARCHAR(80) NOT NULL
ACTOR_ID VARCHAR(120) NOT NULL
ACTOR_ROLES VARCHAR(500) NOT NULL
HTTP_METHOD VARCHAR(12) NOT NULL
REQUEST_PATH VARCHAR(255) NOT NULL
BODY_HASH CHAR(64) NOT NULL
REQUESTED_AT DATETIME NOT NULL
RECORDED_AT TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
```

### `invoice_before_payment_coverage`
Origen: [`2026_09_29_000009_guard_uc004_inscription_coverage.sql`](../../sif/database/migrations/2026_09_29_000009_guard_uc004_inscription_coverage.sql)

```text
ID BIGINT AUTO_INCREMENT PRIMARY KEY
SOURCE_TYPE VARCHAR(30) NOT NULL
SOURCE_ID BIGINT NOT NULL
UUID_FACTURA CHAR(36) NOT NULL
IDEMPOTENCY_KEY VARCHAR(100) NOT NULL
CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
```

### `usoc_financing_case`
Origen: [`2026_09_30_000029_add_usoc_financing_case.sql`](../../sif/database/migrations/2026_09_30_000029_add_usoc_financing_case.sql)

```text
ID BIGINT AUTO_INCREMENT PRIMARY KEY
UUID_CASE CHAR(36) NOT NULL UNIQUE
ID_INSC BIGINT NOT NULL
IDPAG BIGINT NOT NULL
UUID_STUDENT_INVOICE CHAR(36) NOT NULL
UUID_ENTITY_INVOICE CHAR(36) NULL
STUDENT_AMOUNT DECIMAL(12,2) NOT NULL
ENTITY_AMOUNT DECIMAL(12,2) NOT NULL
STUDENT_PAYMENT_STATUS VARCHAR(30) NOT NULL DEFAULT 'PAID'
ENTITY_PAYMENT_STATUS VARCHAR(30) NOT NULL DEFAULT 'PENDING'
STATUS VARCHAR(40) NOT NULL DEFAULT 'PENDING_ENTITY_INVOICE'
CORRELATION_ID VARCHAR(120) NOT NULL
CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)
```

### `enrollment_fund_movement`
Origen: [`2026_09_30_000030_add_enrollment_fund_movement.sql`](../../sif/database/migrations/2026_09_30_000030_add_enrollment_fund_movement.sql)

```text
ID BIGINT AUTO_INCREMENT PRIMARY KEY
UUID_MOVEMENT CHAR(36) NOT NULL UNIQUE
IDEMPOTENCY_KEY VARCHAR(160) NOT NULL UNIQUE
MOVEMENT_TYPE VARCHAR(40) NOT NULL
ORDRE INT NOT NULL
UUID_PAYMENT CHAR(36) NULL
UUID_FACTURA CHAR(36) NULL
ID_FACTURA_LINIA BIGINT NULL
ID_INSC_ORIGEN BIGINT NULL
ID_INSC_DESTI BIGINT NULL
IMPORT DECIMAL(12,2) NOT NULL
CURRENCY CHAR(3) NOT NULL DEFAULT 'EUR'
UUID_OPERATION CHAR(36) NULL
CORRELATION_ID VARCHAR(120) NOT NULL
REVERSES_UUID_MOVEMENT CHAR(36) NULL
NOTES VARCHAR(255) NULL
CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
```

### `usoc_validation_decision`
Origen: [`2026_09_30_000031_add_usoc_validation_decision.sql`](../../sif/database/migrations/2026_09_30_000031_add_usoc_validation_decision.sql)

```text
ID BIGINT AUTO_INCREMENT PRIMARY KEY
UUID_DECISION CHAR(36) NOT NULL UNIQUE
REQUEST_ID VARCHAR(120) NOT NULL UNIQUE
CORRELATION_ID VARCHAR(120) NOT NULL
ID_INSC BIGINT NOT NULL
DESIRED_VALID_DESC TINYINT NOT NULL
STATE VARCHAR(30) NOT NULL
ACTOR_ID VARCHAR(120) NOT NULL
ACTOR_ROLES VARCHAR(255) NULL
LEGACY_BEFORE_VALID_DESC TINYINT NOT NULL
LEGACY_AFTER_VALID_DESC TINYINT NULL
LEGACY_STATE_HASH CHAR(64) NULL
REQUESTED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
COMMITTED_AT DATETIME(6) NULL
LAST_RECONCILED_AT DATETIME(6) NULL
REVIEW_REASON VARCHAR(255) NULL
```

### `usoc_lifecycle_execution`
Origen: [`2026_10_02_000032_add_usoc_lifecycle_execution.sql`](../../sif/database/migrations/2026_10_02_000032_add_usoc_lifecycle_execution.sql)

```text
ID BIGINT AUTO_INCREMENT PRIMARY KEY
UUID_EXECUTION CHAR(36) NOT NULL UNIQUE
REQUEST_ID VARCHAR(120) NOT NULL UNIQUE
CORRELATION_ID VARCHAR(120) NOT NULL
ID_INSC BIGINT NOT NULL
IDPAG BIGINT NOT NULL
OPERATION VARCHAR(30) NOT NULL
STATE VARCHAR(30) NOT NULL
ACTOR_ID VARCHAR(120) NOT NULL
ACTOR_ROLES VARCHAR(255) NULL
REQUEST_HASH CHAR(64) NOT NULL
REQUEST_JSON JSON NOT NULL
PLAN_HASH CHAR(64) NOT NULL
PLAN_JSON JSON NOT NULL
RESULT_JSON JSON NULL
REVIEW_REASON VARCHAR(255) NULL
CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
COMPLETED_AT DATETIME(6) NULL
```

### `sif_version_state`
Origen: [`2026_10_03_000001_add_uc010_version_governance.sql`](../../sif/database/migrations/2026_10_03_000001_add_uc010_version_governance.sql)

```text
ID TINYINT NOT NULL PRIMARY KEY
ACTIVE_UUID_VERSION CHAR(36) NULL
LOCK_VERSION BIGINT NOT NULL DEFAULT 0
UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
```

### `sif_version_activation`
Origen: [`2026_10_03_000001_add_uc010_version_governance.sql`](../../sif/database/migrations/2026_10_03_000001_add_uc010_version_governance.sql)

```text
ID BIGINT AUTO_INCREMENT PRIMARY KEY
UUID_ACTIVATION CHAR(36) NOT NULL UNIQUE
IDEMPOTENCY_KEY VARCHAR(140) NOT NULL UNIQUE
IDEMPOTENCY_PAYLOAD_HASH CHAR(64) NOT NULL
UUID_VERSION CHAR(36) NOT NULL
PREVIOUS_UUID_VERSION CHAR(36) NULL
UUID_DECLARATION CHAR(36) NOT NULL
UUID_BACKUP_EVIDENCE CHAR(36) NULL
ACTOR_ID VARCHAR(120) NOT NULL
ACTOR_ROLE VARCHAR(80) NOT NULL
REASON_CODE VARCHAR(80) NOT NULL
CORRELATION_ID VARCHAR(120) NOT NULL
ENVIRONMENT VARCHAR(30) NOT NULL
RUNTIME_GIT_REVISION CHAR(40) NOT NULL
RUNTIME_ARTIFACT_HASH CHAR(64) NOT NULL
RUNTIME_CONFIG_HASH CHAR(64) NOT NULL
RUNTIME_DATABASE_VERSION VARCHAR(80) NOT NULL
RUNTIME_EVIDENCE_JSON JSON NOT NULL
STATUS VARCHAR(30) NOT NULL DEFAULT 'ACTIVATED'
CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
```

> Per a restriccions completes i modificacions posteriors, consultar SQL origen; no reconstruir taules a partir d'aquest annex.