#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
php -l "$root/intranet/inc/comprovarSessio.php"
php -l "$root/intranet/tests/test-uc007-session-bootstrap.php"
php -l "$root/intranet/Usuari.php"
php "$root/intranet/tests/test-uc007-session-bootstrap.php"
