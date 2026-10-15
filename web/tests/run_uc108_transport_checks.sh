#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
node --check "$ROOT/js1619773569/mostrarInscripcionsTastets.min.js"
node --check "$ROOT/js1619773569/mostrarConfirmacioInscripcioTastetAutomatic.min.js"
node --check "$ROOT/tests/uc108_frontend_contract_test.js"
node "$ROOT/tests/uc108_frontend_contract_test.js"
node --check "$ROOT/tests/uc108_submission_failure_recovery_test.cjs"
node "$ROOT/tests/uc108_submission_failure_recovery_test.cjs"
php -l "$ROOT/Uc108Validation.php"
php -l "$ROOT/tests/uc108_validation_test.php"
php "$ROOT/tests/uc108_validation_test.php"
