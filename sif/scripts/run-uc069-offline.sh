#!/usr/bin/env bash
# UC-069 successor: preserve the stronger tests from owner #1067 and #1083.
# No GitHub Actions or live services. Non-DB checks only; no HTTP cutover.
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

echo "UC-069 $mode: unified #1067 + #1073/#1083 offline suite (no live integrations)"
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
check 'SIF typed recipient validator syntax' php -l sif/src/Service/InvoiceBeforePaymentHttpInputValidator.php
check 'SIF HTTP consent bridge syntax' php -l sif/tests/run-uc069-http-domain-consent-bridge-no-db.php
check 'old hard 503 release boundary (no flags)' php -n intranet/tests/test-uc069-hard-503-release-boundary-no-db.php
check 'cross-UC087 operator XML syntax' php -l sif/tests/run-uc087-operator-xml-pure.php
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
  check 'P06 document poller rejects stale UUID and duplicate callbacks' node intranet/tests/test-uc004-p06-browser.cjs
  check 'fiscal input Unicode/strict typing (48 cases)' php -n intranet/tests/test-uc069-v2-input-no-db.php
  check 'V1 capability downgrade guard (7 cases)' php -n intranet/tests/test-uc069-signed-client-v1-no-db.php
  check 'province-only V1 compatibility without V2 identity downgrade' php -n intranet/tests/test-uc069-recipient-v1-gate.php
  check 'V2 fiscal argument propagation (9 cases)' php -n intranet/tests/test-uc069-signed-client-v2-no-db.php
  check 'legacy session principal binding (14 cases)' php -n intranet/tests/test-uc069-session-principal-no-db.php
  check 'INTRANET hard 503 session parser contract' php -n intranet/tests/test-uc069-session-context-no-db.php
  check 'SIF and INTRANET V1 dual-boundary anti-downgrade' php -n sif/tests/run-uc069-v1-proxy-to-sif-no-db.php
  check 'SIF hard 503 HTTP central path' php -n sif/tests/run-uc069-central-http-no-db.php
  check 'province signed input and provenance' php -n sif/tests/run-uc069-province-no-db.php
  check 'UC087 proxy province signing parity' php -n intranet/tests/test-uc087-province-proxy-sif-parity-no-db.php
  check 'UC087 proxy document type contract' php -n intranet/tests/test-uc087-proxy-sif-document-contract-no-db.php
  check 'UC087 proxy fiscal UTF8 contract' php -n intranet/tests/test-uc087-proxy-utf8-no-db.php
  check 'UC087 XML fiscal actor guard' php -n sif/tests/run-uc087-operator-xml-pure.php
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
  check 'HTTP literal consent to domain, fingerprint stable' php sif/tests/run-uc069-http-domain-consent-bridge-no-db.php
  check 'fiscal confirmation validation' php sif/tests/run-uc069-confirmation-no-db.php
  check 'atomic persistence/replay (23 cases)' php sif/tests/run-uc069-persistence-no-db.php
  check 'signed SIF command chain' php sif/tests/run-uc069-signed-chain-no-db.php
  check 'authoritative preparation seam' php sif/tests/run-uc069-real-preparation-no-db.php
  check 'fiscal preparation / reacceptance / provenance seam' php sif/tests/run-uc069-preparation-no-db.php
fi

printf '\nUC-069 offline checks: %s PASS / %s FAIL (%s)\n' "$passed" "$failed" "$mode"
if (( failed > 0 )); then exit 1; fi
echo "WARNING: local PASS is not MySQL, HTTP/HMAC hosting or AEAT release approval."
