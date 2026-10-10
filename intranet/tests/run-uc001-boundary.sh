#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$root"

for file in \
  intranet/LegacyInvoiceMutationAuthorization.php \
  intranet/SifAuthenticatedActor.php \
  intranet/SifInternalApiClient.php \
  intranet/SifLegacyInvoiceMutationGuard.php \
  intranet/IntranetMutationCsrf.php \
  intranet/tests/test-uc001-legacy-invoice-authorization.php \
  intranet/tests/test-uc001-sif-boundary.php \
  intranet/tests/test-uc001-intranet-mutation-csrf.php \
  intranet/tests/Uc001LegacyWriterStaticAudit.php \
  intranet/tests/test-uc001-legacy-writer-static-audit.php \
  intranet/tests/check-uc001-legacy-writer-gate.php \
  intranet/tests/Uc001LegacyConsumerCutoverGate.php \
  intranet/tests/check-uc001-consumer-cutover.php \
  intranet/tests/test-uc001-consumer-cutover-gate.php \
  intranet/tests/Uc001StagedInvoiceJsAudit.php \
  intranet/tests/check-uc001-staged-invoice-js.php \
  intranet/tests/test-uc001-staged-invoice-js.php; do
  php -l "$file"
done
php intranet/tests/test-uc001-legacy-invoice-authorization.php
php intranet/tests/test-uc001-sif-boundary.php
php intranet/tests/test-uc001-intranet-mutation-csrf.php
php intranet/tests/test-uc001-legacy-writer-static-audit.php
php intranet/tests/test-uc001-consumer-cutover-gate.php
php intranet/tests/test-uc001-staged-invoice-js.php
bash intranet/tests/run-uc001-legacy-tombstones.sh
