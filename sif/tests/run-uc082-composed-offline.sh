#!/usr/bin/env bash
# Offline UC-082 composed contract suite: NO SQL/migrations/FTP/flags.
# Run from a complete working checkout, not the hosting DocumentRoot.
set -euo pipefail
cd "$(dirname "$0")/../.."
php -l sif/tools/uc082/RunIdentity.php
php -l sif/src/Service/LegacyReconciliationSnapshotCapture.php
php -l sif/src/Service/LegacyReconciliationBatchPlan.php
php -l sif/src/Service/LegacyReconciliationBatchService.php
php -l sif/src/Repository/LegacyReconciliationRunRepository.php
php -l sif/src/Repository/LegacyReconciliationEconomicEvidenceRepository.php
php -l sif/src/Service/LegacyReconciliationEconomicRunService.php
php -l sif/src/Service/LegacyReconciliationEconomicCoverageGate.php
php -l sif/src/Service/LegacyDivergenceSnapshotInspector.php
php sif/tests/Unit/Uc082RunIdentityTest.php
php sif/tests/run-uc082-batch-no-db.php
php sif/tests/run-uc082-query-no-dependencies.php
php sif/tests/run-uc082-recheck-event-pure.php
php sif/tests/run-uc082-economic-scope-coverage-no-db.php
php sif/tests/run-uc082-economic-link-no-db.php
php sif/tests/run-uc082-economic-evidence-pdo-doubles.php
php sif/tests/run-uc053-uc082-compatibility-no-db.php
echo 'UC082_COMPOSED_OFFLINE: all selected offline runners returned success'
