#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$root"
bash sif/tests/run-uc012-replay-invariant-no-db.sh
php -l sif/src/Service/DebtClaimLifecycleService.php
php -l sif/src/Repository/DebtClaimCaseRepository.php
php -l sif/tests/Integration/DebtClaimLifecycleServiceTest.php
php -l sif/tests/Contract/uc012-payment-replay-no-db.php
php sif/tests/Contract/uc012-payment-replay-no-db.php
