#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
php -l "$root/intranet/SifLegacyInvoiceMutationGuard.php"
php -l "$root/intranet/SifAuthenticatedActor.php"
php -l "$root/intranet/tests/test-uc007-legacy-relation-mysqli.php"
php "$root/intranet/tests/test-uc007-legacy-relation-mysqli.php"
