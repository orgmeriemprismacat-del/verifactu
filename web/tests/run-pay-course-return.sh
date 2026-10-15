#!/usr/bin/env bash
# Offline/loopback only. No real DB, bank, SMTP, credentials or deployment.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/../.."
php -n web/tests/pay_course_return_test.php
php -n web/tests/uc014_course_intent_client_contract_test.php
php -n web/tests/course_candidate_intent_return_contract_test.php
node web/tests/pay_course_return_frontend_test.cjs
node web/tests/pay_course_return_http_test.cjs
