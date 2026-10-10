# Annex PAY/SIF 4/4 — Columnes declarades a les migracions

> Lectura literal del `main` (10/10/2026), grup 4. **No és un DDL consolidat i NO s'ha d'executar aquest document a phpMyAdmin**. Els `ALTER TABLE` posteriors, índexs i claus foranes consten als SQL originals.

| Migració | Taules creades | Taules alterades |
| --- | --- | --- |
| [2026_10_04_000033_add_aeat_attempt_evidence_id.sql](../../sif/database/migrations/2026_10_04_000033_add_aeat_attempt_evidence_id.sql) | — | `aeat_submission_attempt` |
| [2026_10_04_000033_add_payment_external_receipt_claim.sql](../../sif/database/migrations/2026_10_04_000033_add_payment_external_receipt_claim.sql) | `payment_external_receipt_claim` | — |
| [2026_10_04_000034_anchor_aeat_evidence_response.sql](../../sif/database/migrations/2026_10_04_000034_anchor_aeat_evidence_response.sql) | — | `aeat_submission_attempt` |
| [2026_10_04_000034_extend_enrollment_fund_exits.sql](../../sif/database/migrations/2026_10_04_000034_extend_enrollment_fund_exits.sql) | — | `enrollment_fund_movement` |
| [2026_10_04_000035_add_course_change_orchestration.sql](../../sif/database/migrations/2026_10_04_000035_add_course_change_orchestration.sql) | `course_change_enrollment_lock`, `course_change_event`, `course_change_economic_movement`, `course_change_phase_event`, `course_change_fiscal_effect` | — |
| [2026_10_04_000035_add_enrollment_cancellation_case.sql](../../sif/database/migrations/2026_10_04_000035_add_enrollment_cancellation_case.sql) | `enrollment_cancellation_case` | — |
| [2026_10_04_000035_add_tpv_reconciliation_ledger.sql](../../sif/database/migrations/2026_10_04_000035_add_tpv_reconciliation_ledger.sql) | `reconciliation_run`, `reconciliation_item` | — |
| [2026_10_04_000035_harden_rectification_visibility.sql](../../sif/database/migrations/2026_10_04_000035_harden_rectification_visibility.sql) | — | — |
| [2026_10_04_000036_extend_enrollment_fund_non_return.sql](../../sif/database/migrations/2026_10_04_000036_extend_enrollment_fund_non_return.sql) | — | `enrollment_fund_movement` |
| [2026_10_04_000037_add_cancellation_decision_revision.sql](../../sif/database/migrations/2026_10_04_000037_add_cancellation_decision_revision.sql) | `enrollment_cancellation_case_revision` | — |
| [2026_10_05_000001_add_payment_bank_name.sql](../../sif/database/migrations/2026_10_05_000001_add_payment_bank_name.sql) | — | `payment_transaction` |

## Camps definits als CREATE TABLE

### `payment_external_receipt_claim`
Origen: [`2026_10_04_000033_add_payment_external_receipt_claim.sql`](../../sif/database/migrations/2026_10_04_000033_add_payment_external_receipt_claim.sql)

```text
RECEIPT_KEY VARCHAR(180) PRIMARY KEY
RECEIPT_TYPE VARCHAR(30) NOT NULL
RECEIPT_VALUE VARCHAR(120) NOT NULL
UUID_PAYMENT CHAR(36) NOT NULL
CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
```

### `course_change_enrollment_lock`
Origen: [`2026_10_04_000035_add_course_change_orchestration.sql`](../../sif/database/migrations/2026_10_04_000035_add_course_change_orchestration.sql)

```text
SOURCE_ENROLLMENT_ID BIGINT NOT NULL PRIMARY KEY
UPDATED_AT TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
```

### `course_change_event`
Origen: [`2026_10_04_000035_add_course_change_orchestration.sql`](../../sif/database/migrations/2026_10_04_000035_add_course_change_orchestration.sql)

```text
UUID_EVENT CHAR(36) NOT NULL PRIMARY KEY
IDEMPOTENCY_KEY VARCHAR(160) NOT NULL UNIQUE
SOURCE_ENROLLMENT_ID BIGINT NOT NULL
TARGET_ENROLLMENT_ID BIGINT NULL
PARENT_UUID_EVENT CHAR(36) NULL
SOURCE_COURSE VARCHAR(180) NOT NULL
TARGET_COURSE VARCHAR(180) NOT NULL
PREVIEW_FINGERPRINT CHAR(64) NOT NULL
PREVIEW_JSON JSON NOT NULL
DECISION_JSON JSON NOT NULL
ECONOMIC_ACTION VARCHAR(60) NOT NULL
FISCAL_ACTION VARCHAR(60) NOT NULL
STATUS VARCHAR(40) NOT NULL
ACTOR_ID VARCHAR(100) NOT NULL
ACTOR_ROLE VARCHAR(100) NULL
CORRELATION_ID VARCHAR(120) NOT NULL
REASON VARCHAR(500) NOT NULL
CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
CONFIRMED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
ACADEMIC_COMPLETED_AT DATETIME(6) NULL
COMPLETED_AT DATETIME(6) NULL
```

### `course_change_economic_movement`
Origen: [`2026_10_04_000035_add_course_change_orchestration.sql`](../../sif/database/migrations/2026_10_04_000035_add_course_change_orchestration.sql)

```text
UUID_MOVEMENT CHAR(36) NOT NULL PRIMARY KEY
UUID_EVENT CHAR(36) NOT NULL
IDEMPOTENCY_KEY VARCHAR(180) NOT NULL UNIQUE
MOVEMENT_TYPE VARCHAR(50) NOT NULL
AMOUNT DECIMAL(12,2) NOT NULL
CURRENCY CHAR(3) NOT NULL DEFAULT 'EUR'
STATUS VARCHAR(30) NOT NULL DEFAULT 'COMMITTED'
DETAILS_JSON JSON NOT NULL
CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
```

### `course_change_phase_event`
Origen: [`2026_10_04_000035_add_course_change_orchestration.sql`](../../sif/database/migrations/2026_10_04_000035_add_course_change_orchestration.sql)

```text
ID BIGINT AUTO_INCREMENT PRIMARY KEY
UUID_PHASE_EVENT CHAR(36) NOT NULL UNIQUE
UUID_EVENT CHAR(36) NOT NULL
PHASE VARCHAR(30) NOT NULL
RESULT VARCHAR(30) NOT NULL
DETAILS_JSON JSON NULL
ACTOR_ID VARCHAR(100) NULL
OCCURRED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
```

### `course_change_fiscal_effect`
Origen: [`2026_10_04_000035_add_course_change_orchestration.sql`](../../sif/database/migrations/2026_10_04_000035_add_course_change_orchestration.sql)

```text
UUID_EVENT CHAR(36) NOT NULL PRIMARY KEY
CLASSIFICATION_EVENT_UUID CHAR(36) NOT NULL
UUID_FACTURA_ORIGINAL CHAR(36) NOT NULL
UUID_FACTURA_RECTIFICATIVA CHAR(36) NOT NULL
UUID_FACTURA_REEMESA CHAR(36) NULL
STATUS VARCHAR(30) NOT NULL DEFAULT 'VERIFIED'
VERIFIED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
```

### `enrollment_cancellation_case`
Origen: [`2026_10_04_000035_add_enrollment_cancellation_case.sql`](../../sif/database/migrations/2026_10_04_000035_add_enrollment_cancellation_case.sql)

```text
ID BIGINT AUTO_INCREMENT PRIMARY KEY
UUID_CASE CHAR(36) NOT NULL UNIQUE
REQUEST_ID VARCHAR(120) NOT NULL UNIQUE
CORRELATION_ID VARCHAR(120) NOT NULL
ENROLLMENT_ID BIGINT NOT NULL
STATE VARCHAR(40) NOT NULL
REASON_CODE VARCHAR(80) NOT NULL
ACTOR_ID VARCHAR(120) NOT NULL
ACTOR_ROLES VARCHAR(255) NULL
REQUEST_HASH CHAR(64) NOT NULL
REQUEST_JSON JSON NOT NULL
SNAPSHOT_HASH CHAR(64) NULL
SNAPSHOT_JSON JSON NULL
DECISION_HASH CHAR(64) NULL
DECISION_JSON JSON NULL
RESULT_JSON JSON NULL
REVIEW_REASON VARCHAR(255) NULL
CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
UPDATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
COMPLETED_AT DATETIME(6) NULL
```

### `reconciliation_run`
Origen: [`2026_10_04_000035_add_tpv_reconciliation_ledger.sql`](../../sif/database/migrations/2026_10_04_000035_add_tpv_reconciliation_ledger.sql)

```text
ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT
UUID_RUN CHAR(36) NOT NULL
RECONCILIATION_TYPE VARCHAR(40) NOT NULL
SOURCE_SYSTEM VARCHAR(40) NOT NULL
INPUT_HASH CHAR(64) NOT NULL
IDEMPOTENCY_KEY VARCHAR(191) NOT NULL
STATUS VARCHAR(30) NOT NULL
STARTED_BY VARCHAR(191) NOT NULL
CORRELATION_ID VARCHAR(191) NOT NULL
SUMMARY_JSON JSON NULL
STARTED_AT DATETIME(6) NOT NULL
FINISHED_AT DATETIME(6) NULL
```

### `reconciliation_item`
Origen: [`2026_10_04_000035_add_tpv_reconciliation_ledger.sql`](../../sif/database/migrations/2026_10_04_000035_add_tpv_reconciliation_ledger.sql)

```text
ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT
UUID_ITEM CHAR(36) NOT NULL
UUID_RUN CHAR(36) NOT NULL
ITEM_TYPE VARCHAR(40) NOT NULL
SOURCE_REFERENCE VARCHAR(191) NULL
UUID_FACTURA CHAR(36) NULL
UUID_PAYMENT CHAR(36) NULL
RESULT VARCHAR(30) NOT NULL
DIFFERENCE_CODE VARCHAR(80) NULL
DIFFERENCE_JSON JSON NULL
RESOLUTION_STATUS VARCHAR(30) NOT NULL DEFAULT 'PENDING'
RESOLUTION_ACTION VARCHAR(80) NULL
CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
```

### `enrollment_cancellation_case_revision`
Origen: [`2026_10_04_000037_add_cancellation_decision_revision.sql`](../../sif/database/migrations/2026_10_04_000037_add_cancellation_decision_revision.sql)

```text
ID BIGINT AUTO_INCREMENT PRIMARY KEY
UUID_REVISION CHAR(36) NOT NULL UNIQUE
REQUEST_ID VARCHAR(120) NOT NULL
REVISION_NO INT NOT NULL
DECISION_HASH CHAR(64) NOT NULL
DECISION_JSON JSON NOT NULL
RESULT_JSON JSON NOT NULL
REVIEW_REQUIRED TINYINT(1) NOT NULL DEFAULT 0
REVIEW_REASON VARCHAR(255) NULL
ACTOR_ID VARCHAR(120) NOT NULL
CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
```

> Per a restriccions completes i modificacions posteriors, consultar SQL origen; no reconstruir taules a partir d'aquest annex.