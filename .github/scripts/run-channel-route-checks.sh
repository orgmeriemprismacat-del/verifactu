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
# Check both discovery and lint. A failing find must not be hidden by a successful xargs.
for source_dir in intranet web; do
  php_files="$(find "$source_dir" -type f -name '*.php' -print -quit)"
  js_files="$(find "$source_dir" -type f -name '*.js' -print -quit)"
  if [[ -z "$php_files" || -z "$js_files" ]]; then
    echo "FAIL: expected PHP and JavaScript sources in $source_dir" >&2
    exit 1
  fi
  while IFS= read -r -d '' file; do php -l "$file"; done < <(find "$source_dir" -type f -name '*.php' -print0)
  while IFS= read -r -d '' file; do node --check "$file"; done < <(find "$source_dir" -type f -name '*.js' -print0)
done

# The SIF checkout candidate remains in codi-drive; lint it as a separate source.
pay_sources_dir="codi-drive/pay-prisma-cat-canvis-verifactu"
if [[ -z "$(find "$pay_sources_dir" -type f -name '*.php' -print -quit)" ]]; then
  echo "FAIL: expected PHP checkout sources in $pay_sources_dir" >&2
  exit 1
fi
while IFS= read -r -d '' file; do php -l "$file"; done < <(find "$pay_sources_dir" -type f -name '*.php' -print0)

echo "== Unit/contract checks for staged intranet =="
for runner in "${runners[@]:0:6}"; do
  bash "$runner"
done

echo "== Staged web UC-108 transport =="
bash web/tests/run_uc108_transport_checks.sh

echo "== Legacy reference checks: do not confuse with staged code =="
bash codi-drive/web-actual/tests/run_uc108_checks.sh
sh codi-drive/intranet-actual/tests/run_ao_checks.sh
sh codi-drive/intranet-actual/tests/run_uc004_sif_checks.sh

echo "PASS: staged-channel and legacy-reference checks (not a deployment approval)"
