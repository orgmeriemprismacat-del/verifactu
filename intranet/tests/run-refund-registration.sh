#!/usr/bin/env bash
set -euo pipefail
uc028_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
uc028_php="${PHP_BIN:-php}"
uc028_node="${NODE_BIN:-node}"
for uc028_file in \
  intranet/RefundRegistrationAccess.php \
  intranet/RefundRegistrationClient.php \
  intranet/alumnes-devolucio-sif.php \
  intranet/app/ajax/alumnes/sifRefundRegistration.php \
  intranet/tests/test-refund-registration-boundary.php; do
  "$uc028_php" -l "$uc028_root/$uc028_file"
done
"$uc028_php" "$uc028_root/intranet/tests/test-refund-registration-boundary.php"
"$uc028_node" --check "$uc028_root/intranet/js/refund-registration.js"
"$uc028_node" "$uc028_root/intranet/tests/refund-registration.browser.cjs"
