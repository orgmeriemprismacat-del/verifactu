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
  sif/tests/run-uc078-scope-projection-types-no-db.php \
  sif/tests/run-uc078-download-scope-no-db.php \
  sif/tests/run-uc078-download-composed-no-db.php \
  sif/tests/run-uc080-document-access-no-db.php \
  sif/tests/run-uc080-pdf-signature-no-db.php \
  sif/tests/run-uc080-sif-audit-writer-no-db.php \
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
  echo 'Owner 18-runner PHP gate and native Node: NO EXECUTAT (--php-only partial checkout)'
  exit 0
fi
if [[ $# -gt 0 && "${1:-}" != '--full' ]]; then
  echo 'Usage: bash sif/tests/run-uc078-uc080-composition-gate.sh [--php-only|--full]' >&2
  exit 2
fi

# FULL CHECKOUT ONLY: run every one of the 18 no-DB PHP scripts owned by
# PR #1288. Never run migrations, SQL fixtures, --apply, FTP or production
# processes. The strict ID + custody test is also repeated with php -n.
php -n sif/tests/run-uc078-download-composed-no-db.php
for test in \
  sif/tests/run-uc007-private-store-symlink-no-db.php \
  sif/tests/run-uc055-document-metadata-no-db.php \
  sif/tests/run-uc055-document-queue-no-db.php \
  sif/tests/run-uc055-invoice-queue-no-db.php \
  sif/tests/run-uc036-document-id-pure.php \
  sif/tests/run-uc036-signed-download-boundary-no-db.php \
  sif/tests/run-uc036-download-body-http-no-db.php \
  sif/tests/run-uc078-private-custody-pure.php \
  sif/tests/run-uc078-worker-root-boundary-pure.php \
  sif/tests/run-uc078-pdf-recovery-envelope-no-db.php \
  sif/tests/run-uc078-download-scope-no-db.php \
  sif/tests/run-uc078-internal-role-download-no-db.php \
  sif/tests/run-uc078-pdf-backfill-lock-no-db.php \
  sif/tests/run-uc078-renderer-pure.php \
  sif/tests/run-uc078-render-custody-no-db.php \
  sif/tests/run-uc087-pdf-identity-no-db.php \
  sif/tests/run-uc087-pdf-postal-xml-no-db.php
do
  php -l "$test" >/dev/null
  php "$test"
done

# Exact, unmodified owner QA scripts from PR #1288, in native Node 22.
node --check sif/tests/uc078-composed-runtime-preflight.test.cjs
node --check sif/tests/uc078-composed-preflight-mutations.test.cjs
node --check sif/tests/uc036-manifest-coverage.test.cjs
node --check sif/tests/uc078-uc080-gate-coverage.test.cjs
node sif/tests/uc078-composed-runtime-preflight.test.cjs
node sif/tests/uc078-composed-preflight-mutations.test.cjs
node sif/tests/uc036-manifest-coverage.test.cjs
node sif/tests/uc078-uc080-gate-coverage.test.cjs

# New QA-only cross-layer check; never edit the owner #1363 JS/proxy here.
node --check intranet/js/alumnes-factura.js
node --check intranet/tests/uc080-pdf-download-ui.test.cjs
node --check sif/tests/uc078-uc080-recipient-pdf-contract.test.cjs
node intranet/tests/uc080-pdf-download-ui.test.cjs
node sif/tests/uc078-uc080-recipient-pdf-contract.test.cjs
