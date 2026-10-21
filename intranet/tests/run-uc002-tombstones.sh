#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for name in \
  guardarDadesPagament_ConsultaInformacio.php \
  guardarEnviarDadesPagament_ConsultaInformacio.php; do
  file="$root/ajax/alumnes/$name"
  php -l "$file" >/dev/null
  for method in GET POST; do
    php -r '
      $_SERVER["REQUEST_METHOD"] = $argv[2];
      $_GET = ["idInsc" => "fake", "pagament" => "1"];
      $_POST = ["idInsc" => "fake", "pagament" => "1"];
      ob_start();
      require $argv[1];
      $output = ob_get_clean();
      $response = json_decode($output, true);
      if (http_response_code() !== 410
          || !is_array($response)
          || ($response["ok"] ?? null) !== false
          || ($response["mutation_performed"] ?? null) !== false
          || ($response["route"] ?? null) !== "/alumnes/pagaments/") {
          fwrite(STDERR, "FAIL: bad HTTP/JSON response\n");
          exit(1);
      }
    ' "$file" "$method"
    echo "PASS $name [$method]: 410 + JSON + no-mutation"
  done
done

php -l "$root/tests/uc002-modal-cutover-audit.php" >/dev/null
php -l "$root/tests/test-uc002-modal-cutover-audit.php" >/dev/null
php "$root/tests/test-uc002-modal-cutover-audit.php"

php -l "$root/tests/uc002-claim-handoff-audit.php" >/dev/null
php -l "$root/tests/test-uc002-claim-handoff-audit.php" >/dev/null
php "$root/tests/test-uc002-claim-handoff-audit.php"

# UC-002 workspace projection: the ledger timeline may contain non-CONFIRMED
# movements but only confirmed amounts count toward payable balance.
php -l "$root/SifPaymentWorkspace.php" >/dev/null
php -l "$root/tests/uc002-confirmed-projection-test.php" >/dev/null
php "$root/tests/uc002-confirmed-projection-test.php"

# UC-002 one-enrollment attribution preview: pure SIF-view projection.
# This is not the transactional PaymentEnrollmentFundAllocationService MySQL test.
php -l "$root/tests/uc002-enrollment-attribution-test.php" >/dev/null
php "$root/tests/uc002-enrollment-attribution-test.php"

# UC-002 full-only multi-enrollment allocation: 1 CHARGE + N verified shares.
# Discounts, prior receipts and special payer routes remain fail-closed.
php -l "$root/tests/uc002-multi-enrollment-full-payment-test.php" >/dev/null
php "$root/tests/uc002-multi-enrollment-full-payment-test.php"

# UC-002 fail-closed read completeness and claim precedence, no database writes.
php -l "$root/tests/uc002-sif-read-integrity-test.php" >/dev/null
php "$root/tests/uc002-sif-read-integrity-test.php"

# UC-002 staged read endpoint: all HTTP methods must fail before any session/DB.
php -l "$root/ajax/alumnes/mostrarModalInfoPag.php" >/dev/null
php -l "$root/tests/uc002-detail-read-boundary-test.php" >/dev/null
php "$root/tests/uc002-detail-read-boundary-test.php"

# Acknowledged writes survive a failed follow-up read; ambiguous commands are not retried.
php -l "$root/SifPaymentCommandResult.php" >/dev/null
php "$root/tests/uc002-command-result-test.php"

# An ACK mentioning a fiscal invoice must match the target invoice.
# Credit compensation requires that UUID; ordinary register may omit it.
php -l "$root/tests/uc002-ack-invoice-target-test.php" >/dev/null
php "$root/tests/uc002-ack-invoice-target-test.php"

# Additional invoice identity scenarios: malformed targets, replay and refresh
# are rejected or accepted only with the original typed SIF acknowledgement.
php -l "$root/tests/uc002-expected-invoice-ack-contract-test.php" >/dev/null
php "$root/tests/uc002-expected-invoice-ack-contract-test.php"

# After SIF dispatch starts, even a controller exception is not rollback proof.
# The explicit local 503 remains an independently verified pre-dispatch gate.
php -l "$root/Uc002PaymentFailureOutcome.php" >/dev/null
php -l "$root/tests/uc002-dispatch-failure-outcome-test.php" >/dev/null
php "$root/tests/uc002-dispatch-failure-outcome-test.php"

php "$root/tests/uc002-search-and-channel-test.php"

# A provisional HTTP response is never a complete SIF search or invoice read.
php -l "$root/tests/uc002-sif-read-http-status-test.php" >/dev/null
php "$root/tests/uc002-sif-read-http-status-test.php"
php "$root/tests/uc002-explicit-discount-test.php"
php "$root/tests/uc002-access-runtime-test.php"

# Read the ACL policy completely before any current-role grant.
php -l "$root/Uc002PaymentAccess.php" >/dev/null
php -l "$root/tests/uc002-access-query-fail-closed-test.php" >/dev/null
php "$root/tests/uc002-access-query-fail-closed-test.php"

# UC-002 no unknown browser operation may be reinterpreted as an ordinary CHARGE.
php -l "$root/tests/uc002-operation-contract-test.php" >/dev/null
php "$root/tests/uc002-operation-contract-test.php"

# Explicit command actions must never become a generic CHARGE by fallback.
php -l "$root/Uc002PaymentActionPolicy.php" >/dev/null
php -l "$root/tests/uc002-action-policy-test.php" >/dev/null
php "$root/tests/uc002-action-policy-test.php"

# Receipt metadata must stay typed, bounded and valid UTF-8 before dispatch.
php -l "$root/Uc002PaymentInputFields.php" >/dev/null
php -l "$root/tests/uc002-input-fields-test.php" >/dev/null
php "$root/tests/uc002-input-fields-test.php"

# Credit compensation is UC-006-owned; the UC-002 adapter must never coerce
# forged enrollment ids or receipt metadata before SIF dispatch.
php -l "$root/Uc002CreditApplicationInput.php" >/dev/null
php -l "$root/tests/uc002-credit-input-contract-test.php" >/dev/null
php "$root/tests/uc002-credit-input-contract-test.php"

# Typed SIF invoice snapshots must remain consistent when searches overlap.
php -l "$root/tests/uc002-search-duplicate-consistency-test.php" >/dev/null
php "$root/tests/uc002-search-duplicate-consistency-test.php"

# An issued invoice with initial payment needs BOTH fiscal and payment UUIDs.
php -l "$root/tests/uc002-invoice-payment-ack-test.php" >/dev/null
php "$root/tests/uc002-invoice-payment-ack-test.php"

# No ambiguous CHARGE result may silently re-enable the payment form.
node --check "$root/js/alumnes-pagaments.js"
node "$root/tests/uc002-ambiguous-payment-ui.test.cjs"

# An HTTP 200 alone is not a confirmed monetary ACK.
node "$root/tests/uc002-confirmed-browser-ack.test.cjs"

# An ambiguous/in-flight CHARGE cannot get a new command via UI rerender.
node "$root/tests/uc002-inflight-reopen.test.cjs"

# Search results with has_more=true/malformed count are informational only.
node --check "$root/tests/uc002-search-incomplete-ui.test.cjs"
node "$root/tests/uc002-search-incomplete-ui.test.cjs"

# SIF amounts in the browser must never be rounded or coerced from JSON arrays.
node --check "$root/js/alumnes-pagaments.js"
node --check "$root/tests/uc002-money-view-exact.test.cjs"
node "$root/tests/uc002-money-view-exact.test.cjs"

# Use the SIF business calendar day, not the operator's device timezone.
node --check "$root/js/alumnes-pagaments.js"
node --check "$root/tests/uc002-business-date-zone.test.cjs"
node "$root/tests/uc002-business-date-zone.test.cjs"

# A locally missing CSRF token must not reserve a CHARGE as UNKNOWN.
node --check "$root/tests/uc002-missing-csrf-preflight.test.cjs"
node "$root/tests/uc002-missing-csrf-preflight.test.cjs"

# Workspaces never authorize writes from incomplete reads, missing ACL,
# or special fiscal families; the legacy modal stays read-only.
for script in uc002-read-integrity-ui.test.cjs uc002-special-family-ui.test.cjs uc002-legacy-modal-ui.test.cjs; do
  node --check "$root/tests/$script"
  node "$root/tests/$script"
done

# WEB result buffering must never turn a failed SQL read into a false empty result.
php -l "$root/Uc002PaymentWebLookup.php" >/dev/null
php -l "$root/tests/uc002-web-buffer-guard-test.php" >/dev/null
php "$root/tests/uc002-web-buffer-guard-test.php"

# A failed mysqli parameter/result bind cannot produce a credible WEB search.
php -l "$root/tests/uc002-web-binding-guard-test.php" >/dev/null
php "$root/tests/uc002-web-binding-guard-test.php"

# mysqli fetch false must never be accepted as normal EOF, even after all rows.
php -l "$root/tests/uc002-web-fetch-termination-test.php" >/dev/null
php "$root/tests/uc002-web-fetch-termination-test.php"
