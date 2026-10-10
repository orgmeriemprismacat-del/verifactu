# Annex PAY/SIF 2/4 — Columnes declarades a les migracions

> Lectura literal del `main` (10/10/2026), grup 2. **No és un DDL consolidat i NO s'ha d'executar aquest document a phpMyAdmin**. Els `ALTER TABLE` posteriors, índexs i claus foranes consten als SQL originals.

| Migració | Taules creades | Taules alterades |
| --- | --- | --- |
| [2026_09_25_000013_add_novice_promotion_lineage.sql](../../../../sif/database/migrations/2026_09_25_000013_add_novice_promotion_lineage.sql) | `novice_promotion_derived_balance`, `novice_promotion_derived_application`, `novice_promotion_application_transfer` | `novice_promotion_derived_balance` |
| [2026_09_25_000014_add_novice_promotion_transfer_review_evidence.sql](../../../../sif/database/migrations/2026_09_25_000014_add_novice_promotion_transfer_review_evidence.sql) | — | `novice_promotion_application_transfer` |
| [2026_09_25_000015_reject_pending_novice_derived_review.sql](../../../../sif/database/migrations/2026_09_25_000015_reject_pending_novice_derived_review.sql) | — | `novice_promotion_derived_balance` |
| [2026_09_25_000016_confirm_novice_promotion_course_transfer.sql](../../../../sif/database/migrations/2026_09_25_000016_confirm_novice_promotion_course_transfer.sql) | — | `novice_promotion_application_transfer` |
| [2026_09_26_000017_harden_novice_derived_application_redemption.sql](../../../../sif/database/migrations/2026_09_26_000017_harden_novice_derived_application_redemption.sql) | — | `novice_promotion_derived_application` |
| [2026_09_26_000018_allow_derived_balance_from_confirmed_transfer.sql](../../../../sif/database/migrations/2026_09_26_000018_allow_derived_balance_from_confirmed_transfer.sql) | — | `novice_promotion_derived_balance` |
| [2026_09_26_000019_close_confirmed_transfer_into_derived_balance.sql](../../../../sif/database/migrations/2026_09_26_000019_close_confirmed_transfer_into_derived_balance.sql) | — | `novice_promotion_application_transfer` |
| [2026_09_27_000020_harden_successive_novice_transfer_sources.sql](../../../../sif/database/migrations/2026_09_27_000020_harden_successive_novice_transfer_sources.sql) | — | `novice_promotion_derived_application` |
| [2026_09_27_000021_add_novice_root_refund_review.sql](../../../../sif/database/migrations/2026_09_27_000021_add_novice_root_refund_review.sql) | `novice_promotion_root_refund_review` | — |
| [2026_09_27_000022_add_novice_root_refund_recovery_items.sql](../../../../sif/database/migrations/2026_09_27_000022_add_novice_root_refund_recovery_items.sql) | `novice_promotion_root_refund_recovery` | `novice_promotion_root_refund_review` |
| [2026_09_27_000023_add_novice_recovery_resolution_evidence.sql](../../../../sif/database/migrations/2026_09_27_000023_add_novice_recovery_resolution_evidence.sql) | — | `novice_promotion_root_refund_recovery` |
| [2026_09_27_000024_add_novice_origin_refund_evidence.sql](../../../../sif/database/migrations/2026_09_27_000024_add_novice_origin_refund_evidence.sql) | — | `novice_promotion_root_refund_review` |
| [2026_09_27_000025_add_root_refund_approved_waiting_state.sql](../../../../sif/database/migrations/2026_09_27_000025_add_root_refund_approved_waiting_state.sql) | — | `novice_promotion_root_refund_review` |
| [2026_09_27_000025_close_novice_root_refund_recovery_workflow.sql](../../../../sif/database/migrations/2026_09_27_000025_close_novice_root_refund_recovery_workflow.sql) | — | `novice_promotion_root_refund_review` |
| [2026_09_27_000026_keep_origin_refund_evidence_after_recovery_closure.sql](../../../../sif/database/migrations/2026_09_27_000026_keep_origin_refund_evidence_after_recovery_closure.sql) | — | `novice_promotion_root_refund_review` |

## Camps definits als CREATE TABLE

### `novice_promotion_derived_balance`
Origen: [`2026_09_25_000013_add_novice_promotion_lineage.sql`](../../../../sif/database/migrations/2026_09_25_000013_add_novice_promotion_lineage.sql)

```text
UUID_DERIVED_BALANCE CHAR(36) NOT NULL PRIMARY KEY
ROOT_UUID_ENTITLEMENT CHAR(36) NOT NULL
PARENT_UUID_DERIVED_BALANCE CHAR(36) NULL
SOURCE_UUID_APPLICATION CHAR(36) NULL
SOURCE_UUID_DERIVED_APPLICATION CHAR(36) NULL
UUID_DESTINATION_OPERATION CHAR(36) NOT NULL
UUID_RECTIFICATIVE_FACTURA CHAR(36) NOT NULL
HOLDER_PARTY_KEY VARCHAR(100) NOT NULL
PROMOTIONAL_ORIGIN_AMOUNT DECIMAL(12,2) NOT NULL
AVAILABLE_PROMOTIONAL_AMOUNT DECIMAL(12,2) NOT NULL
STATUS VARCHAR(30) NOT NULL DEFAULT 'PENDING_FISCAL_REVIEW'
ISSUED_AT DATETIME NULL
EXPIRES_AT DATETIME NULL
CANCELLED_AT DATETIME NULL
CANCELLATION_REASON VARCHAR(80) NULL
POLICY_SNAPSHOT_JSON JSON NOT NULL
IDEMPOTENCY_KEY VARCHAR(140) NOT NULL UNIQUE
CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
```

### `novice_promotion_derived_application`
Origen: [`2026_09_25_000013_add_novice_promotion_lineage.sql`](../../../../sif/database/migrations/2026_09_25_000013_add_novice_promotion_lineage.sql)

```text
UUID_DERIVED_APPLICATION CHAR(36) NOT NULL PRIMARY KEY
UUID_DERIVED_BALANCE CHAR(36) NOT NULL
ROOT_UUID_ENTITLEMENT CHAR(36) NOT NULL
UUID_DESTINATION_OPERATION CHAR(36) NOT NULL
UUID_DESTINATION_FACTURA CHAR(36) NULL
AMOUNT DECIMAL(12,2) NOT NULL
STATUS VARCHAR(30) NOT NULL
RESERVED_AT DATETIME NOT NULL
APPLIED_AT DATETIME NULL
CLOSED_AT DATETIME NULL
IDEMPOTENCY_KEY VARCHAR(140) NOT NULL UNIQUE
```

### `novice_promotion_application_transfer`
Origen: [`2026_09_25_000013_add_novice_promotion_lineage.sql`](../../../../sif/database/migrations/2026_09_25_000013_add_novice_promotion_lineage.sql)

```text
UUID_TRANSFER CHAR(36) NOT NULL PRIMARY KEY
ROOT_UUID_ENTITLEMENT CHAR(36) NOT NULL
UUID_ORIGINAL_APPLICATION CHAR(36) NULL
UUID_DERIVED_APPLICATION CHAR(36) NULL
PREVIOUS_UUID_TRANSFER CHAR(36) NULL
FROM_UUID_OPERATION CHAR(36) NOT NULL
TO_UUID_OPERATION CHAR(36) NOT NULL
UUID_RECTIFICATIVE_FACTURA CHAR(36) NOT NULL
AMOUNT DECIMAL(12,2) NOT NULL
STATUS VARCHAR(30) NOT NULL DEFAULT 'PENDING_FISCAL_REVIEW'
IDEMPOTENCY_KEY VARCHAR(140) NOT NULL UNIQUE
CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
CONFIRMED_AT DATETIME NULL
```

### `novice_promotion_root_refund_review`
Origen: [`2026_09_27_000021_add_novice_root_refund_review.sql`](../../../../sif/database/migrations/2026_09_27_000021_add_novice_root_refund_review.sql)

```text
UUID_REVIEW CHAR(36) NOT NULL PRIMARY KEY
ROOT_UUID_ENTITLEMENT CHAR(36) NOT NULL
HOLDER_PARTY_KEY VARCHAR(100) NOT NULL
ORIGIN_UUID_OPERATION CHAR(36) NOT NULL
PLAN_HASH CHAR(64) NOT NULL
PLAN_JSON JSON NOT NULL
STATUS VARCHAR(30) NOT NULL
REQUESTED_BY VARCHAR(100) NOT NULL
REQUEST_EVIDENCE_REF VARCHAR(140) NOT NULL
REQUESTED_AT DATETIME NOT NULL
DECIDED_BY VARCHAR(100) NULL
DECISION_REASON VARCHAR(80) NULL
DECIDED_AT DATETIME NULL
EXECUTED_AT DATETIME NULL
IDEMPOTENCY_KEY VARCHAR(140) NOT NULL
CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
```

### `novice_promotion_root_refund_recovery`
Origen: [`2026_09_27_000022_add_novice_root_refund_recovery_items.sql`](../../../../sif/database/migrations/2026_09_27_000022_add_novice_root_refund_recovery_items.sql)

```text
UUID_RECOVERY CHAR(36) NOT NULL PRIMARY KEY
UUID_REVIEW CHAR(36) NOT NULL
ROOT_UUID_ENTITLEMENT CHAR(36) NOT NULL
LOGICAL_APPLICATION_ID VARCHAR(120) NOT NULL
SOURCE_KIND VARCHAR(30) NOT NULL
SOURCE_UUID CHAR(36) NOT NULL
UUID_DESTINATION_OPERATION CHAR(36) NOT NULL
AMOUNT DECIMAL(12,2) NOT NULL
STATUS VARCHAR(30) NOT NULL DEFAULT 'PENDING_RECOVERY'
CREATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
RESOLVED_AT DATETIME NULL
RESOLUTION_CODE VARCHAR(80) NULL
```

> Per a restriccions completes i modificacions posteriors, consultar SQL origen; no reconstruir taules a partir d'aquest annex.