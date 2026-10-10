#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
php -l "$root/intranet/SifInvoiceReadContext.php"
php -l "$root/intranet/tests/test-uc007-read-context.php"
php "$root/intranet/tests/test-uc007-read-context.php"
