#!/usr/bin/env bash
# UC-069: reproduce offline checks without GitHub Actions or live services.
set -uo pipefail

mode=--all
if (( $# > 0 )); then mode="$1"; fi
if [[ "$mode" == --help ]]; then
  echo "Usage: bash sif/scripts/run-uc069-offline.sh [--all|--quick|--help]"
  echo "--quick: static contracts, syntax and release gates; --all: all offline PHP/Node tests"
  echo "No DB connections, invoices, external HTTP, flags or deployments are performed."
  exit 0
fi
if (( $# > 1 )) || [[ "$mode" != --all && "$mode" != --quick ]]; then
  echo "Unknown arguments (use --help)" >&2; exit 2
fi

cd "$(dirname "$0")/../.." || exit 2
for tool in php node; do
  if ! command -v "$tool" >/dev/null 2>&1; then
    echo "Missing required tool: $tool" >&2
    exit 2
  fi
done

passed=0
failed=0
log="$(mktemp)" || exit 2
trap 'rm -f "$log"' EXIT
check() {
  label="$1"; shift
  if "$@" > "$log" 2>&1; then
    passed=$((passed + 1)); printf 'PASS %s\n' "$label"
  else
    code=$?
    failed=$((failed + 1)); printf 'FAIL %s (exit %s)\n' "$label" "$code" >&2
    sed -n '1,100p' "$log" >&2
  fi
}

echo "UC-069 $mode: independent local CLI verification (no GitHub Actions)"
check '7 HTTP 503 gates and signed chain' node intranet/tests/uc069_integrated_boundary_static.cjs
check 'fiscal evidence DDL/transaction contracts' node sif/tests/uc069_atomic_sql_contract_static.cjs
check 'browser syntax' node --check intranet/js/alumnes-genera-factura-abans-pagar.js
check 'fiscal preview JS' node intranet/tests/test-uc069-preview-boundary.cjs
check 'stale preview and consent invalidation JS' node intranet/tests/test-uc069-preview-runtime.cjs
check 'SIF HTTP remains 503 for GET/POST/flag' php -n sif/tests/run-uc069-sif-http-gate-no-db.php
check 'V2 asset revision without activation' php -n intranet/tests/test-uc069-v2-asset-revision-no-db.php
check 'domain command syntax' php -l sif/src/Service/InvoiceBeforePaymentCommandService.php
check 'SIF API syntax' php -l sif/public/api/factures/before-payment.php
check 'fiscal mapper syntax' php -l sif/src/Aeat/FiscalMapper.php
check 'central invoice issuer syntax' php -l sif/src/Service/InvoiceService.php
check 'recipient NIF owner guard syntax' php -l sif/src/Service/InvoiceBeforePaymentRecipientInput.php
check 'legacy entity repository syntax' php -l sif/src/Repository/InvoiceBeforePaymentBillingPartyRepository.php
check 'entity selector requires explicit operator confirmation' php -n intranet/tests/test-uc087-entity-cif-selector-static.php
check 'explicit E1 payload builder syntax' php -l sif/src/Service/InvoiceBeforePaymentPayloadBuilder.php
check 'evidence schema preflight syntax' php -l sif/src/Service/InvoiceBeforePaymentEvidenceSchemaPreflight.php
check 'SIF V1 may not smuggle V2 fiscal identity' php -n sif/tests/run-uc069-v1-v2-declarations-no-db.php
check 'central issue rejection without acceptance' php -n sif/tests/run-uc069-central-entry-no-db.php
check 'explicit E1 never inferred' php -n sif/tests/run-uc069-explicit-e1-no-db.php

if [[ "$mode" == --all ]]; then
  check 'HMAC client without cURL' php -n intranet/tests/test-uc069-signed-context.php
  check 'fiscal input Unicode/strict typing (48 cases)' php -n intranet/tests/test-uc069-v2-input-no-db.php
  check 'V1 capability downgrade guard (7 cases)' php -n intranet/tests/test-uc069-signed-client-v1-no-db.php
  check 'V2 fiscal argument propagation (9 cases)' php -n intranet/tests/test-uc069-signed-client-v2-no-db.php
  check 'legacy session principal binding (14 cases)' php -n intranet/tests/test-uc069-session-principal-no-db.php
  check 'INTRANET input validator' php -n intranet/tests/test-uc004-issue-request-validator.php
  check 'V2 fiscal INTRANET boundary' php -n intranet/tests/test-uc069-v2-fiscal-boundary-no-db.php
  check 'old client blocked' php -n intranet/tests/test-uc069-old-client-gate.php
  check 'legacy NIF fallback fail-closed (28 cases)' php -n sif/tests/run-uc087-owner-fallback-no-db.php
  check 'legacy Date dependency' php -n intranet/tests/test-uc069-date-dependency-no-db.php
  check 'SAPI cannot bypass consent' php -n sif/tests/run-uc069-sapi-consent-no-db.php
  check 'SIF input validator' php -n sif/tests/run-uc069-http-validator-unit-no-db.php
  check 'SIF HTTP strict consent' php -n sif/tests/run-uc069-sif-http-consent-no-db.php
  check 'Unicode trace without mbstring' php -n sif/tests/run-uc069-trace-unicode-no-mbstring.php
  check 'Unicode AEAT mapper without mbstring' php -n sif/tests/run-uc069-aeat-unicode-no-mbstring.php
  check 'issuer fail-closed on missing consent' php -n sif/tests/run-uc069-issue-gate-no-db.php

  # These suites need the PDO type for their fake seam, NOT a live database.
  check 'PDO extension for isolated seams' php -r 'exit(class_exists("PDO") ? 0 : 2);'
  check 'evidence schema columns/engine/unique index (17 cases)' php sif/tests/run-uc069-evidence-schema-preflight-no-db.php
  check 'legacy missing CIF repository with PDO doubles (8 cases)' php sif/tests/run-uc087-missing-legacy-cif-no-db.php
  check 'domain consent before SQL (9 cases)' php sif/tests/run-uc069-direct-command-consent-no-db.php
  check 'fiscal confirmation validation' php sif/tests/run-uc069-confirmation-no-db.php
  check 'atomic persistence/replay (23 cases)' php sif/tests/run-uc069-persistence-no-db.php
  check 'signed SIF command chain' php sif/tests/run-uc069-signed-chain-no-db.php
  check 'authoritative preparation seam' php sif/tests/run-uc069-real-preparation-no-db.php
fi

printf '\nUC-069 offline checks: %s PASS / %s FAIL (%s)\n' "$passed" "$failed" "$mode"
if (( failed > 0 )); then exit 1; fi
echo "WARNING: local PASS is not MySQL, HTTP/HMAC hosting or AEAT release approval."
