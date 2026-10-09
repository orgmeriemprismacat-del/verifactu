#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$root"
php -l sif/src/Domain/DebtClaimPaymentReplayInvariant.php
php -l sif/tests/Contract/uc012-payment-replay-invariant-no-db.php
php sif/tests/Contract/uc012-payment-replay-invariant-no-db.php
