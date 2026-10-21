#!/usr/bin/env bash
set -euo pipefail

# UC-023 recovery CLI safety: all cases must reject before loading any DB
# config, making HTTP calls or opening a payment transaction.
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
script="${here}/../scripts/recover-uc023-web-family.php"
php -l "${script}" >/dev/null

pass=0
check_invalid() {
  local output status
  status=0
  output="$(php "${script}" "$@" 2>&1)" || status="$?"
  if [[ "${status}" -ne 2 ]] || [[ "${output}" != *"Usage:"* ]]; then
    printf 'FAIL: expected safe CLI input rejection, got %s\n' "${status}" >&2
    exit 1
  fi
  pass=$((pass + 1))
}
check_invalid
check_invalid 0
check_invalid 123 --unapproved
check_invalid --list --after=abc
printf 'UC023 recovery CLI invalid-argument gate: %d PASS / 0 FAIL\n' "${pass}"
