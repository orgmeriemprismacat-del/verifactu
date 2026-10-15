#!/usr/bin/env bash
# Validate staged web/intranet code separately from reference copies in codi-drive.
# No deployments, external payments, or production database connections.
set -euo pipefail

repo_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$repo_root"

# Do not allow empty/nonexistent channel directories to produce vacuous PASS results.
for source_dir in intranet web codi-drive/pay-prisma-cat-canvis-verifactu; do
  if [[ ! -d "$source_dir" ]]; then
    echo "FAIL: required source directory missing: $source_dir" >&2
    exit 1
  fi
done
for command in php node; do
  if ! command -v "$command" >/dev/null 2>&1; then
    echo "FAIL: required tool missing: $command" >&2
    exit 1
  fi
done

# A missing runner must fail the job rather than silently skip its coverage.
runners=(
  intranet/tests/run-uc001-boundary.sh
  intranet/tests/run-uc002-tombstones.sh
  intranet/tests/run-uc007-read-boundary.sh
  intranet/tests/run-uc012-claim-batch-result.sh
  intranet/tests/run-uc012-claim-http-contract.sh
  intranet/tests/run-uc012-guard.sh
  web/tests/run_uc108_transport_checks.sh
  web/tests/run_uc108_backend_boundary_checks.sh
  codi-drive/web-actual/tests/run_uc108_checks.sh
  codi-drive/intranet-actual/tests/run_ao_checks.sh
  codi-drive/intranet-actual/tests/run_uc004_sif_checks.sh
)
for runner in "${runners[@]}"; do
  if [[ ! -f "$runner" ]]; then
    echo "FAIL: required channel runner missing: $runner" >&2
    exit 1
  fi
done

echo "== Lint of staged (non-deployable) web/intranet PHP and JS =="
# Explicitly check discovery exit status; process substitution can conceal find failures.
lint_sources() {
  local source_dir="$1" extension="$2" command="$3" list
  list="$(mktemp)"
  if ! find "$source_dir" -type f -name "*.$extension" -print0 > "$list"; then
    echo "FAIL: could not enumerate $extension sources in $source_dir" >&2
    rm -f "$list"
    return 1
  fi
  if [[ ! -s "$list" ]]; then
    echo "FAIL: no $extension sources in $source_dir" >&2
    rm -f "$list"
    return 1
  fi
  local status=0 file
  while IFS= read -r -d '' file; do
    if [[ "$command" == php ]]; then
      php -l "$file" || { status=1; break; }
    else
      node --check "$file" || { status=1; break; }
    fi
  done < "$list"
  rm -f "$list"
  return "$status"
}

for source_dir in intranet web; do
  lint_sources "$source_dir" php php
  lint_sources "$source_dir" js node
done

# The SIF checkout candidate remains in codi-drive; lint it as a separate source.
lint_sources codi-drive/pay-prisma-cat-canvis-verifactu php php

echo "== C-01 legacy group/pack payment getter regressions (no database) =="
php web/tests/pagament_grup_automatic_error_codes_test.php

echo "== P1 GRUP V1 signed evidence and SIF preview, read-only contracts =="
php sif/tests/run-group-v1-sif-preview-pure.php
node sif/tests/group-v1-sif-preview-wiring-test.cjs
php sif/tests/run-redsys-ingress-concurrency-offline-tests.php

echo "== WEB/PAY real-template routes and safe read recovery (no DB/SMTP/Redsys) =="
node web/tests/web_pay_route_recovery_runtime_test.cjs
node web/tests/web_pay_route_recovery_frontend_test.cjs

echo "== CURS candidate: intent client + private return contracts (offline only) =="
php -n web/tests/uc014_course_intent_client_contract_test.php
php -n web/tests/course_candidate_intent_return_contract_test.php
bash web/tests/run-pay-course-return.sh

echo "== Unit/contract checks for staged intranet =="
for runner in "${runners[@]:0:6}"; do
  bash "$runner"
done

echo "== Staged web UC-108 transport and backend boundaries =="
bash web/tests/run_uc108_transport_checks.sh
bash web/tests/run_uc108_backend_boundary_checks.sh

echo "== Legacy reference checks: do not confuse with staged code =="
bash codi-drive/web-actual/tests/run_uc108_checks.sh
sh codi-drive/intranet-actual/tests/run_ao_checks.sh
sh codi-drive/intranet-actual/tests/run_uc004_sif_checks.sh

echo "PASS: staged-channel and legacy-reference checks (not a deployment approval)"
