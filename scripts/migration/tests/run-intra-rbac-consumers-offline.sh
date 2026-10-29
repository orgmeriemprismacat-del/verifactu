#!/usr/bin/env bash
# Offline regression for actual INTRA consumers; not a migration executor.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)"
cd "$ROOT"

# No DSNs, no writes to DB, no credentials or MySQL server required.
python3 -m unittest -v \
  scripts.migration.tests.test_prepare_intra_rbac_backfill \
  scripts.migration.tests.test_intra_rbac_parity_readonly \
  scripts.migration.tests.test_intra_rbac_lab_schema \
  scripts.migration.tests.test_intra_rbac_physical_ddl
php -l intranet/Usuari.php
php -l intranet/NotificationAudienceResolver.php
php -l scripts/migration/tests/test_intra_rbac_legacy_php_semantics.php
php -l scripts/migration/tests/test_intra_rbac_notification_revocation_fake_mysqli.php
php scripts/migration/tests/test_intra_rbac_legacy_php_semantics.php
php -n scripts/migration/tests/test_intra_rbac_notification_revocation_fake_mysqli.php
printf '%s\n' 'INTRA_CONSUMER_OFFLINE_TESTS_PASS; no database or grants used'
