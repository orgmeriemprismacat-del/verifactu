#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$root"

# Isolated, read-only regression. No MySQL, SMTP, HTTP or migrations.
php -l sif/src/Service/ClaimPaymentPayloadBuilder.php
php -l sif/src/Service/ClaimPaymentReceiptResolver.php
php -l sif/src/Repository/ClaimPaymentExternalReceiptRepository.php
php -l sif/tests/Contract/uc024-exact-money-no-db.php
php sif/tests/Contract/uc024-exact-money-no-db.php
