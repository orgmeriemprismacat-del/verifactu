#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
php -l "$root/intranet/Usuari.php"
php -l "$root/intranet/SifAuthenticatedActor.php"
php -l "$root/intranet/tests/test-uc007-role-revocation.php"
php "$root/intranet/tests/test-uc007-role-revocation.php"
