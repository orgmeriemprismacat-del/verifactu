#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
# Isolated policy regression only. Never load config, PDO or delivery workers.
for source in \
    sif/src/autoload.php \
    sif/src/Domain/StrictMoneyCents.php \
    sif/src/Exception/SifException.php \
    sif/src/Service/DebtClaimPolicy.php \
    sif/tests/Support/Assert.php \
    sif/tests/Unit/DebtClaimPolicyTest.php \
    sif/tests/run-uc012-policy-offline.php \
    sif/tests/Contract/uc012-debt-policy-context-no-db.php
do
    php -l "$source"
done
php sif/tests/run-uc012-policy-offline.php
php sif/tests/Contract/uc012-debt-policy-context-no-db.php
