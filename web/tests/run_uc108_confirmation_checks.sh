#!/usr/bin/env bash
set -euo pipefail
WEB_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
# No MySQL/SMTP/Moodle, no deployment or runtime flags.
for path in Uc108ConfirmationToken.php ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php pagina_confirmacio_tastets_automatic.php tests/uc108_confirmation_token_test.php tests/uc108_confirmation_endpoint_test.php; do
    php -l "$WEB_DIR/$path"
done
php "$WEB_DIR/tests/uc108_confirmation_token_test.php"
php "$WEB_DIR/tests/uc108_confirmation_endpoint_test.php"
node "$WEB_DIR/tests/uc108_confirmation_recovery_test.cjs"
