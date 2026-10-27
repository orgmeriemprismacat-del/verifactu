#!/usr/bin/env bash
set -euo pipefail
# Read-only, synthetic fixture contract gate for the test-only composed branch.
# --php-only runs the exact PHP scope, storage, audit and claim tests when the
# full repository is not locally materialized. Does not certify Node preflight.
cd "$(dirname "$0")/../.."
for test in \
  sif/tests/run-uc078-recipient-pdf-only-no-db.php \
  sif/tests/run-uc078-document-invoice-binding-no-db.php \
  sif/tests/run-uc078-invoice-scope-aliases-no-db.php \
  sif/tests/run-uc078-download-scope-no-db.php \
  sif/tests/run-uc078-download-composed-no-db.php \
  sif/tests/run-uc080-document-access-no-db.php \
  sif/tests/run-uc080-hmac-claim-no-db.php \
  sif/tests/run-uc080-real-hmac-no-db.php \
  sif/tests/run-uc080-signed-denial-http-no-db.php \
  sif/tests/run-uc080-http-errors-no-db.php \
  sif/tests/run-uc080-unresolved-attempt-http-no-db.php \
  sif/tests/run-uc078-uc080-real-hmac-http-no-db.php \
  sif/tests/run-uc078-uc080-compose-smoke-no-db.php
do
  php -l "$test" >/dev/null
  php "$test"
done
if [[ "${1:-}" == '--php-only' ]]; then
  echo 'Node source preflight: NO EXECUTAT (--php-only partial checkout)'
  exit 0
fi
# These are the owner QA scripts, unchanged from PR #1288.
node sif/tests/uc078-composed-runtime-preflight.test.cjs
node sif/tests/uc078-composed-preflight-mutations.test.cjs
node sif/tests/uc036-manifest-coverage.test.cjs
