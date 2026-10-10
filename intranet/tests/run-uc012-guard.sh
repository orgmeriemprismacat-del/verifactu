#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$root"
php -l intranet/ClaimLegacyMutationGuard.php
php -l intranet/tests/test-uc012-claim-mutation-guard.php
php intranet/tests/test-uc012-claim-mutation-guard.php
