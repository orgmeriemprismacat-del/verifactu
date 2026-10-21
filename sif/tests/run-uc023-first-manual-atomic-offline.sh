#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"

FILES=(
  sif/src/Service/ManualFirstFractionAtomicPostcondition.php
  sif/src/Service/ManualFirstFractionFiscalRecordIntegrity.php
  sif/src/Service/ManualFirstFractionEvidenceAuditRecorder.php
  sif/src/Service/ManualFirstFractionAtomicHandoff.php
  sif/src/Service/ManualFirstFractionRuntimeDatabaseGuard.php
  sif/tests/run-uc023-first-manual-db-target-no-db.php
  sif/tests/run-uc023-first-manual-atomic-postcondition-no-db.php
  sif/tests/run-uc023-fiscal-record-hash-no-db.php
  sif/tests/run-uc023-first-manual-evidence-audit-no-db.php
  sif/tests/run-uc023-first-manual-atomic-handoff-no-db.php
)
for path in "${FILES[@]}"; do
  php -l "$path"
done

# Three independent contracts; NO mysql, bank request, AEAT, HTTP or SMTP.
# Every PHP test exits non-zero unless its full exact assertion count passes.
php sif/tests/run-uc023-first-manual-atomic-postcondition-no-db.php
php sif/tests/run-uc023-fiscal-record-hash-no-db.php
php sif/tests/run-uc023-first-manual-evidence-audit-no-db.php
php sif/tests/run-uc023-first-manual-atomic-handoff-no-db.php
php sif/tests/run-uc023-first-manual-db-target-no-db.php
echo 'UC023 atomic offline: expected 100 + 16 + 31 + 35 + 15 = 197 PASS; check each suite output above'
