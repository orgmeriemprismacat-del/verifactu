#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
php -l "$root/intranet/LegacyInvoiceReadAuthorization.php"
php -l "$root/intranet/tests/test-uc007-invoice-read-authorization.php"
php -l "$root/intranet/tests/test-uc007-unique-read-policy.php"
php "$root/intranet/tests/test-uc007-invoice-read-authorization.php"
php "$root/intranet/tests/test-uc007-unique-read-policy.php"
